<?php

use Alphasky\Base\Facades\AdminHelper;
use Alphasky\Base\Http\Controllers\AudioUploadController;
use Alphasky\Base\Http\Controllers\SignatureUploadController;
use Alphasky\Base\Http\Controllers\CacheManagementController;
use Alphasky\Base\Http\Controllers\CoreIconController;
use Alphasky\Base\Http\Controllers\NotificationController;
use Alphasky\Base\Http\Controllers\SearchController;
use Alphasky\Base\Http\Controllers\SystemInformationController;
use Alphasky\Base\Http\Controllers\ToggleAdminLocaleController;
use Alphasky\Base\Http\Controllers\ToggleThemeModeController;
use Alphasky\Base\Http\Middleware\RequiresJsonRequestMiddleware;

use Illuminate\Support\Facades\Route;

Route::get('guest-message/question', [\Alphasky\Base\Http\Controllers\GuestQuestionController::class, 'issue'])
    ->middleware('web')->name('guest.message.question');
Route::get('api/v1/guest-message/question', [\Alphasky\Base\Http\Controllers\GuestQuestionController::class, 'issue'])
    ->middleware('api')->name('guest.message.api');
Route::get('guest-message/image/{id}', [\Alphasky\Base\Http\Controllers\GuestQuestionController::class, 'image'])
    ->where('id', '[0-9a-f]{48}')->middleware('web')->name('guest.message.image');
Route::get('api/v1/guest-message/image/{id}', [\Alphasky\Base\Http\Controllers\GuestQuestionController::class, 'image'])
    ->where('id', '[0-9a-f]{48}')->middleware('api')->name('guest.message.api-image');
Route::get('guest-message/client', [\Alphasky\Base\Http\Controllers\GuestQuestionController::class, 'client']);
Route::get('guest-message/style', [\Alphasky\Base\Http\Controllers\GuestQuestionController::class, 'style']);

Route::group(['namespace' => 'Alphasky\Base\Http\Controllers'], function (): void {
    AdminHelper::registerRoutes(function (): void {
        Route::group(['prefix' => 'system'], function (): void {
            Route::get('', [
                'as'         => 'system.index',
                'uses'       => 'SystemController@getIndex',
                'permission' => 'core.system',
            ]);
        });

        Route::group(['permission' => 'superuser'], function (): void {
            Route::prefix('system/info')->group(function (): void {
                Route::match(['GET', 'POST'], '/', [SystemInformationController::class, 'index'])
                    ->name('system.info');
                Route::get('get-addition-data', [SystemInformationController::class, 'getAdditionData'])
                    ->middleware(RequiresJsonRequestMiddleware::class)
                    ->name('system.info.get-addition-data');
            });

            Route::prefix('system/cache')->group(function (): void {
                Route::get('', [CacheManagementController::class, 'index'])->name('system.cache');
                Route::post('clear', [CacheManagementController::class, 'destroy'])
                    ->name('system.cache.clear')
                    ->middleware('preventDemo');
            });
        });

        Route::get('system/cleanup', [
            'as'         => 'system.cleanup',
            'uses'       => 'SystemController@getCleanup',
            'permission' => 'superuser',
        ]);

        Route::post('system/alphasky', [            
            'as'         => 'system.alphasky',
            'uses'       => 'SystemController@getAlphasky',
            'permission' => 'superuser',
        ]);

        Route::post('system/alphasky-conversations', [
            'as'         => 'system.alphasky-conversations',
            'uses'       => 'SystemController@getAlphaskyConversations',
            'permission' => 'superuser',
        ]);

        Route::post('system/alphasky-conversation', [
            'as'         => 'system.alphasky-conversation',
            'uses'       => 'SystemController@getAlphaskyConversation',
            'permission' => 'superuser',
        ]);

        Route::post('system/alphasky-conversation-message', [
            'as'         => 'system.alphasky-conversation-message',
            'uses'       => 'SystemController@postAlphaskyConversationMessage',
            'permission' => 'superuser',
        ]);

        Route::post('system/alphasky-site-settings', [
            'as' => 'system.alphasky-site-settings',
            'uses' => 'SystemController@applySiteSettings',
            'permission' => 'superuser',
        ])->middleware('preventDemo');

        Route::post('system/alphasky-answer', [
            'as'         => 'system.alphasky-answer',
            'uses'       => 'SystemController@postAlphaskyAnswer',
            'permission' => 'superuser',
        ]);

        Route::post('system/alphasky-balance', [
            'as' => 'system.alphasky-balance',
            'uses' => 'SystemController@postAlphaskyBalance',
            'permission' => 'superuser',
        ]);

        Route::post('system/alphasky-library', ['as'=>'system.alphasky-library', 'uses'=>'SystemController@postAlphaskyLibrary', 'permission'=>'superuser']);

        Route::post('system/alphasky-install-plugin', [
            'as'         => 'system.alphasky-install-plugin',
            'uses'       => 'SystemController@postAlphaskyInstallPlugin',
            'permission' => 'superuser',
        ]);

        Route::post('system/alphasky-apply-plugin', [
            'as'         => 'system.alphasky-apply-plugin',
            'uses'       => 'SystemController@postAlphaskyApplyPlugin',
            'permission' => 'superuser',
        ]);

        Route::post('system/alphasky-plugin-command', [
            'as'         => 'system.alphasky-plugin-command',
            'uses'       => 'SystemController@postAlphaskyPluginCommand',
            'permission' => 'superuser',
        ]);

        Route::post('system/alphasky-plugin-asset', [
            'as'         => 'system.alphasky-plugin-asset',
            'uses'       => 'SystemController@postAlphaskyPluginAsset',
            'permission' => 'superuser',
        ]);

        Route::post('system/alphasky-plugin-ai-tool', [
            'as'         => 'system.alphasky-plugin-ai-tool',
            'uses'       => 'SystemController@postAlphaskyPluginAiTool',
            'permission' => 'superuser',
        ]);

        Route::post('system/cleanup', [
            'as'         => 'system.cleanup.process',
            'uses'       => 'SystemController@getCleanup',
            'permission' => 'superuser',
            'middleware' => 'preventDemo',
        ]);

        Route::post('system/debug-mode/turn-off', [
            'as'         => 'system.debug-mode.turn-off',
            'uses'       => 'DebugModeController@postTurnOff',
            'permission' => 'superuser',
            'middleware' => 'preventDemo',
        ]);

        Route::get('system/cronjob', [
            'as'   => 'system.cronjob',
            'uses' => 'CronjobSettingController@index',
        ]);

        Route::get('system/security', [
            'as'   => 'system.security',
            'uses' => 'SecuritySettingController@index',
        ]);

        Route::group(['permission' => false], function (): void {
            Route::post('membership/authorize', [
                'as'   => 'membership.authorize',
                'uses' => 'SystemController@postAuthorize',
            ]);

            Route::get('menu-items-count', [
                'as'   => 'menu-items-count',
                'uses' => 'SystemController@getMenuItemsCount',
            ]);

            Route::group(
                ['prefix' => 'notifications', 'as' => 'notifications.', 'controller' => NotificationController::class],
                function (): void {
                    Route::get('/', [
                        'as'   => 'index',
                        'uses' => 'index',
                    ]);

                    Route::delete('{id}', [
                        'as'   => 'destroy',
                        'uses' => 'destroy',
                    ])->wherePrimaryKey();

                    Route::get('read-notification/{id}', [
                        'as'   => 'read-notification',
                        'uses' => 'read',
                    ])->wherePrimaryKey();

                    Route::put('read-all-notification', [
                        'as'   => 'read-all-notification',
                        'uses' => 'readAll',
                    ]);

                    Route::delete('destroy-all-notification', [
                        'as'   => 'destroy-all-notification',
                        'uses' => 'deleteAll',
                    ]);

                    Route::get('count-unread', [
                        'as'   => 'count-unread',
                        'uses' => 'countUnread',
                    ]);
                }
            );

            Route::get('toggle-theme-mode', [ToggleThemeModeController::class, '__invoke'])->name('toggle-theme-mode');
            Route::get('toggle-admin-locale', [ToggleAdminLocaleController::class, '__invoke'])->name('toggle-admin-locale');

            Route::get('search', [SearchController::class, '__invoke'])->name('core.global-search');

            Route::get('core-icons', [CoreIconController::class, 'index'])
                ->name('core-icons')
                ->middleware(RequiresJsonRequestMiddleware::class);
                
            // Audio upload routes
            Route::prefix('audio')->name('audio.')->group(function (): void {
                Route::post('upload', [AudioUploadController::class, 'upload'])->name('upload');
                Route::delete('delete', [AudioUploadController::class, 'delete'])->name('delete');
                Route::get('info', [AudioUploadController::class, 'info'])->name('info');
            });
            
            // Signature upload routes
            Route::prefix('signature')->name('signature.')->group(function (): void {
                Route::post('upload', [SignatureUploadController::class, 'upload'])->name('upload');
                Route::delete('delete', [SignatureUploadController::class, 'delete'])->name('delete');
                Route::get('info', [SignatureUploadController::class, 'info'])->name('info');
            });
        });
    });
});
