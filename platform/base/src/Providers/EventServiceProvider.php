<?php

namespace Alphasky\Base\Providers;

use Alphasky\ACL\Events\RoleAssignmentEvent;
use Alphasky\ACL\Events\RoleUpdateEvent;
use Alphasky\Base\Events\AdminNotificationEvent;
use Alphasky\Base\Events\BeforeEditContentEvent;
use Alphasky\Base\Events\CreatedContentEvent;
use Alphasky\Base\Events\DeletedContentEvent;
use Alphasky\Base\Events\PanelSectionsRendering;
use Alphasky\Base\Events\SendMailEvent;
use Alphasky\Base\Events\UpdatedContentEvent;
use Alphasky\Base\Events\UpdatedEvent;
use Alphasky\Base\Facades\AdminHelper;
use Alphasky\Base\Facades\BaseHelper;
use Alphasky\Base\Facades\MetaBox;
use Alphasky\Base\Http\Middleware\AdminLocaleMiddleware;
use Alphasky\Base\Http\Middleware\CoreMiddleware;
use Alphasky\Base\Http\Middleware\DisableInDemoModeMiddleware;
use Alphasky\Base\Http\Middleware\HttpSecurityHeaders;
use Alphasky\Base\Http\Middleware\HttpsProtocolMiddleware;
use Alphasky\Base\Http\Middleware\LocaleMiddleware;
use Alphasky\Base\Listeners\AdminNotificationListener;
use Alphasky\Base\Listeners\BeforeEditContentListener;
use Alphasky\Base\Listeners\ClearDashboardMenuCaches;
use Alphasky\Base\Listeners\ClearDashboardMenuCachesForLoggedUser;
use Alphasky\Base\Listeners\CreatedContentListener;
use Alphasky\Base\Listeners\DeletedContentListener;
use Alphasky\Base\Listeners\PushDashboardMenuToSystemPanel;
use Alphasky\Base\Listeners\SendMailListener;
use Alphasky\Base\Listeners\UpdatedContentListener;
use Alphasky\Base\Models\AdminNotification;
use Alphasky\Dashboard\Events\RenderingDashboardWidgets;
use Alphasky\Support\Http\Middleware\BaseMiddleware;
use Illuminate\Auth\Events\Login;
use Illuminate\Config\Repository;
use Illuminate\Database\Events\MigrationsStarted;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Throwable;

class EventServiceProvider extends ServiceProvider
{
    protected $listen = [
        SendMailEvent::class => [
            SendMailListener::class,
        ],
        CreatedContentEvent::class => [
            CreatedContentListener::class,
        ],
        UpdatedContentEvent::class => [
            UpdatedContentListener::class,
        ],
        DeletedContentEvent::class => [
            DeletedContentListener::class,
        ],
        BeforeEditContentEvent::class => [
            BeforeEditContentListener::class,
        ],
        AdminNotificationEvent::class => [
            AdminNotificationListener::class,
        ],
        UpdatedEvent::class => [
            ClearDashboardMenuCaches::class,
        ],
        Login::class => [
            ClearDashboardMenuCachesForLoggedUser::class,
        ],
        RoleAssignmentEvent::class => [
            ClearDashboardMenuCaches::class,
        ],
        RoleUpdateEvent::class => [
            ClearDashboardMenuCaches::class,
        ],
    ];

    public function boot(): void
    {
        $events = $this->app['events'];

        $events->listen(RouteMatched::class, function (): void {
            /**
             * @var Router $router
             */
            $router = $this->app['router'];

            $router->pushMiddlewareToGroup('web', LocaleMiddleware::class);
            $router->pushMiddlewareToGroup('web', AdminLocaleMiddleware::class);
            $router->pushMiddlewareToGroup('web', HttpsProtocolMiddleware::class);
            $router->pushMiddlewareToGroup('web', HttpSecurityHeaders::class);
            $router->aliasMiddleware('guest.message', \Alphasky\Base\Http\Middleware\GuestMessageCaptcha::class);
            $router->pushMiddlewareToGroup('web', \Alphasky\Base\Http\Middleware\GuestMessageCaptcha::class);
            $router->pushMiddlewareToGroup('api', \Alphasky\Base\Http\Middleware\GuestMessageCaptcha::class);
            $router->aliasMiddleware('preventDemo', DisableInDemoModeMiddleware::class);
            $router->middlewareGroup('core', [CoreMiddleware::class]);

            $this->app->extend('core.middleware', function ($middleware) {
                return array_merge($middleware, [
                ]);
            });

            add_filter(BASE_FILTER_TOP_HEADER_LAYOUT, function ($options) {
                if (! Auth::guard()->check()) {
                    return $options;
                }

                try {
                    $countNotificationUnread = cache()->remember(
                        'admin-notifications-count-' . Auth::guard()->id(),
                        86400,
                        function () {
                            return AdminNotification::countUnread();
                        }
                    );
                } catch (Throwable) {
                    $countNotificationUnread = 0;
                }

                return $options . view('core/base::notification.nav-item', compact('countNotificationUnread'));
            }, 99);

            add_filter(BASE_FILTER_FOOTER_LAYOUT_TEMPLATE, function ($html) {
                if (! Auth::guard()->check()) {
                    return $html;
                }

                return $html . view('core/base::notification.notification');
            }, 99);

            add_action(BASE_ACTION_META_BOXES, [MetaBox::class, 'doMetaBoxes'], 8, 2);

            $this->disableCsrfProtection();
        });

        $events->listen(MigrationsStarted::class, function (): void {
            rescue(function (): void {
                if (DB::getDefaultConnection() === 'mysql') {
                    DB::statement('SET SESSION sql_require_primary_key=0');
                }
            }, report: false);
        });

        $events->listen(['cache:cleared'], function (): void {
            $files = $this->app['files'];

            $files->delete(storage_path('cache_keys.json'));

            $files->deleteDirectory(storage_path('app/chunks'));
            $files->deleteDirectory(storage_path('app/marketplace'));
        });

        $events->listen(PanelSectionsRendering::class, PushDashboardMenuToSystemPanel::class);

        if ($this->app->isLocal()) {
            DB::listen(function (QueryExecuted $queryExecuted): void {
                if ($queryExecuted->time < 500) {
                    return;
                }

                Log::warning(sprintf('DB query exceeded %s ms. SQL: %s', $queryExecuted->time, $queryExecuted->sql));
            });
        }

        $this->app['events']->listen(RenderingDashboardWidgets::class, function (): void {
            add_filter(DASHBOARD_FILTER_ADMIN_NOTIFICATIONS, function (?string $html) {

                $size = File::size(storage_path('framework/cache'));

                if ($size < 1024 * 1024 * 100) {
                    return $html;
                }

                $size = BaseHelper::humanFilesize($size);

                return $html . view('core/base::system.partials.cache-too-large-alert', compact('size'))->render();
            }, 5);
        });
    }

    protected function disableCsrfProtection(): void
    {
        /**
         * @var Repository $config
         */
        $config = $this->app['config'];

        if (
            BaseHelper::hasDemoModeEnabled()
            || $config->get('core.base.general.disable_verify_csrf_token', false)
            || ($this->app->environment('production') && AdminHelper::isInAdmin())
        ) {
            $this->app->instance(ValidateCsrfToken::class, new BaseMiddleware());
        }
    }
}
