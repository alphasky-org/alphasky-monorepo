<?php

namespace Alphasky\Base\Providers;

use Alphasky\Base\Facades\BaseHelper;
use Alphasky\Base\Hooks\EmailSettingHooks;
use Alphasky\Base\Supports\ServiceProvider;
use Alphasky\Setting\Supports\SettingStore;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Bridge\Sendgrid\Transport\SendgridTransportFactory;
use Symfony\Component\Mailer\Transport\Dsn;

class MailConfigServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->app->booted(function (): void {
            add_filter(
                BASE_FILTER_AFTER_SETTING_EMAIL_CONTENT,
                [EmailSettingHooks::class, 'addEmailTemplateSettings'],
                99
            );

            $config = $this->app->make('config');

            if (! $config->get('core.base.general.enable_email_configuration_from_admin_panel', true)) {
                return;
            }

            $this->app->resolving(MailManager::class, function () use ($config): void {
                static $configured = false;

                if ($configured) {
                    return;
                }

                if (\Alphasky\Base\Supports\ManagedMail::enabled()) {
                    $config->set('mail.default', 'managed');
                    $config->set('mail.mailers.managed', ['transport' => 'managed']);
                    $configured = true;
                    return;
                }

                $configured = true;

                $setting = $this->app->make(SettingStore::class);

                $defaultMailDriver = function_exists('proc_open') ? 'sendmail' : 'smtp';

                $mailDriver = $setting->get('email_driver', BaseHelper::hasDemoModeEnabled() ? $config->get('mail.default') : $defaultMailDriver);

                $config->set([
                    'mail' => array_merge($config->get('mail'), [
                        'default' => $mailDriver,
                        'from' => [
                            'address' => $setting->get('email_from_address', $config->get('mail.from.address')),
                            'name' => $setting->get('email_from_name', $config->get('mail.from.name')),
                        ],
                    ]),
                ]);

                switch ($mailDriver) {
                    case 'smtp':
                        $smtpHost = $setting->get('email_host', $config->get('mail.mailers.smtp.host'));
                        $boundHost = $setting->get('email_credentials_host');
                        $credentialsMatch = $boundHost === null || strcasecmp((string)$boundHost, (string)$smtpHost) === 0;
                        $encryption = strtolower((string) $setting->get('email_encryption'));
                        $scheme = match ($encryption) {
                            'ssl' => 'smtps',
                            'tls' => 'smtp',
                            default => null,
                        };

                        $config->set([
                            'mail.mailers.smtp' => array_merge($config->get('mail.mailers.smtp'), [
                                'transport' => $boundHost !== null ? 'public-smtp' : 'smtp',
                                'scheme' => $scheme,
                                'host' => $smtpHost,
                                'port' => (int) $setting->get('email_port', $config->get('mail.mailers.smtp.port')),
                                'username' => $credentialsMatch ? $setting->get('email_username', $boundHost === null ? $config->get('mail.mailers.smtp.username') : null) : null,
                                'password' => $credentialsMatch ? $setting->get('email_password', $boundHost === null ? $config->get('mail.mailers.smtp.password') : null) : null,
                                'local_domain' => $setting->get('email_local_domain') ?: null,
                                'auth_mode' => null,
                                'verify_peer' => $boundHost !== null || (bool) $config->get('mail.mailers.smtp.verify_peer', false),
                                'require_tls' => $boundHost !== null || (bool) $config->get('mail.mailers.smtp.require_tls', false),
                            ]),
                        ]);

                        break;
                    case 'mailgun':
                        $config->set([
                            'services.mailgun' => [
                                'domain' => $setting->get('email_mail_gun_domain'),
                                'secret' => $setting->get('email_mail_gun_secret'),
                                'endpoint' => $setting->get('email_mail_gun_endpoint', 'api.mailgun.net'),
                                'scheme' => 'https',
                            ],
                        ]);

                        break;
                    case 'sendmail':
                        $config->set([
                            'mail.mailers.sendmail.path' => $setting->get(
                                'email_sendmail_path',
                                $config->get('mail.mailers.sendmail.path')
                            ),
                        ]);

                        break;
                    case 'postmark':
                        $config->set([
                            'services.postmark' => [
                                'token' => $setting->get('email_postmark_token', $config->get('services.postmark.token')),
                            ],
                        ]);

                        break;
                    case 'ses':
                        $config->set([
                            'services.ses' => [
                                'key' => $setting->get('email_ses_key', $config->get('services.ses.key')),
                                'secret' => $setting->get('email_ses_secret', $config->get('services.ses.secret')),
                                'region' => $setting->get('email_ses_region', $config->get('services.ses.region')),
                            ],
                        ]);

                        break;
                    case 'log':
                        $config->set([
                            'mail.mailers.log.channel' => $setting->get(
                                'email_log_channel',
                                $config->get('mail.mailers.log.channel')
                            ),
                        ]);

                        break;
                    case 'resend':
                        $config->set([
                            'services.resend' => [
                                'key' => $setting->get('email_resend_key', $config->get('services.resend.key')),
                            ],
                        ]);

                        break;
                    case 'sendgrid':
                        $config->set([
                            'mail.mailers.sendgrid' => [
                                'transport' => 'sendgrid',
                            ],
                            'services.sendgrid' => [
                                'key' => $setting->get('email_sendgrid_key'),
                            ],
                        ]);

                        break;

                    default:
                        do_action('core_email_setup_mailer', $mailDriver);

                        break;
                }
            });

            Mail::extend('public-smtp', function (array $config) {
                $name = $config['host'];
                $address = \Alphasky\Base\Supports\WebsiteDesign\SiteConnectionSettings::publicSmtpAddress($name);
                $transport = $this->app->make(MailManager::class)->createSymfonyTransport([
                    ...$config, 'transport'=>'smtp', 'host'=>str_contains($address, ':') ? '['.$address.']' : $address,
                    'require_tls'=>true, 'verify_peer'=>true,
                ]);
                $stream = $transport->getStream();
                $options = $stream->getStreamOptions();
                $options['ssl']['peer_name'] = $name;
                $options['ssl']['verify_peer_name'] = true;
                $options['ssl']['verify_peer'] = true;
                $stream->setStreamOptions($options);

                return $transport;
            });

            Mail::extend('managed', function () {
                \Alphasky\Base\Supports\ManagedMail::configure();
                return $this->app->make(MailManager::class)->createSymfonyTransport(config('mail.mailers.smtp'));
            });

            Mail::extend('sendgrid', function (array $config = []) {
                return (new SendgridTransportFactory())->create(
                    new Dsn(
                        'sendgrid+api',
                        'default',
                        $config['key'] ?? config('services.sendgrid.key')
                    )
                );
            });
        });
    }
}
