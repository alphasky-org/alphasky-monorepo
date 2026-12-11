<?php

namespace Alphasky\Base\Supports\WebsiteDesign;

use Alphasky\Media\Facades\RvMedia;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Connection controls exposed by the owner bridge. Provider selection for storage belongs to hosting. */
final class SiteConnectionSettings
{
    private const STORAGE = [
        's3' => ['aws_default_region','aws_bucket','aws_url','s3_path','aws_endpoint','aws_use_path_style_endpoint'],
        'r2' => ['r2_bucket','r2_endpoint','r2_url','r2_use_path_style_endpoint'],
        'wasabi' => ['wasabi_default_region','wasabi_bucket','wasabi_root','wasabi_cdn_enabled','wasabi_cdn_custom_domain'],
        'do_spaces' => ['do_spaces_default_region','do_spaces_bucket','do_spaces_endpoint','do_spaces_cdn_enabled','do_spaces_cdn_custom_domain','do_spaces_use_path_style_endpoint'],
        'bunnycdn' => ['bunnycdn_hostname','bunnycdn_zone','bunnycdn_region'],
        'backblaze' => ['backblaze_bucket','backblaze_default_region','backblaze_endpoint','backblaze_url','backblaze_use_path_style_endpoint','backblaze_cdn_enabled','backblaze_cdn_custom_domain'],
    ];

    private const STORAGE_CREDENTIALS = [
        's3' => ['aws_access_key_id','aws_secret_key'], 'r2' => ['r2_access_key_id','r2_secret_key'],
        'wasabi' => ['wasabi_access_key_id','wasabi_secret_key'], 'do_spaces' => ['do_spaces_access_key_id','do_spaces_secret_key'],
        'bunnycdn' => ['bunnycdn_key'], 'backblaze' => ['backblaze_access_key_id','backblaze_secret_key'],
    ];

    public const SENDMAIL = ['/usr/sbin/sendmail -bs -i', '/usr/sbin/sendmail -t -i'];

    public static function publicFields(string $group): array
    {
        if ($group === 'media') {
            return ['user_can_only_view_own_media', 'media_customize_upload_path', 'media_upload_path', ...self::storageFields(self::STORAGE)];
        }
        if ($group !== 'email' || !config('core.base.general.enable_email_configuration_from_admin_panel', true)) {
            return [];
        }

        return ['email_driver','email_port','email_host','email_local_domain','email_encryption','email_mail_gun_domain',
            'email_mail_gun_endpoint','email_ses_region','email_log_channel', ...(function_exists('proc_open') ? ['email_sendmail_path'] : []),
            ...(config('core.base.general.managed_mail_url') ? ['email_transport_source'] : [])];
    }

    public static function privateFields(string $group): array
    {
        return match ($group) {
            'media' => self::storageFields(self::STORAGE_CREDENTIALS),
            'email' => config('core.base.general.enable_email_configuration_from_admin_panel', true)
                ? ['email_username','email_password','email_mail_gun_secret','email_ses_key','email_ses_secret','email_postmark_token','email_resend_key','email_sendgrid_key'] : [],
            'api' => ['api_key'],
            'sitemap' => ['indexnow_api_key'],
            default => [],
        };
    }

    public static function describePrivateFields(string $id, array $group): array
    {
        $result = [];
        if (!$group['installed']) {
            return $result;
        }
        foreach (SiteConnectionSettings::privateFields($id) as $name) {
            $labelKey = match ($id) {
                'media','email' => 'core/setting::setting.'.$id.'.'.substr($name, strlen($id) + 1),
                'sitemap' => 'packages/sitemap::sitemap.settings.indexnow_api_key',
                'api' => 'packages/api::api.api_key',
            };
            $label = trans()->has($labelKey) ? trans($labelKey) : str($name)->headline()->toString();
            $result[$name] = ['label'=>$label,'type'=>'password','mode'=>'write_only','writable'=>true,'readable'=>false];
        }

        return $result;
    }

    private static function storageFields(array $map): array
    {
        return array_map(static fn (string $suffix) => 'media_'.$suffix, $map[RvMedia::getMediaDriver()] ?? []);
    }

    public static function omitted(string $group, string $key): bool
    {
        return match ($group) {
            'admin-appearance' => in_array($key, ['admin_appearance_locale', 'admin_appearance_locale_direction'], true) || str_starts_with($key, 'admin_appearance_custom_'),
            'email-branding' => $key === 'email_template_custom_css',
            'tracking' => in_array($key, ['google_tag_manager_code','custom_tracking_header_js','custom_tracking_body_html'], true),
            'api' => $key === 'fcm_service_account_path',
            'media' => $key === 'media_driver' || (preg_match('/^media_(aws|s3|r2|do_spaces|backblaze|wasabi|bunnycdn)_/', $key)
                && !in_array($key, [...self::publicFields('media'), ...self::privateFields('media')], true)),
            default => false,
        };
    }

    public static function rules(string $group, array $rules): array
    {
        if ($group === 'email') {
            // Symfony executes the sendmail command. Expose only known server binaries with fixed arguments.
            if (isset($rules['email_sendmail_path'])) {
                $rules['email_sendmail_path'] = ['nullable', Rule::in(self::SENDMAIL)];
            }
            $rules['email_log_channel'] = ['nullable', Rule::in(array_intersect(['single','daily'], array_keys(config('logging.channels', []))))];
            $rules['email_mail_gun_endpoint'] = ['nullable', Rule::in(['api.mailgun.net','api.eu.mailgun.net'])];
            $rules['email_port'] = [...$rules['email_port'], 'integer','between:1,65535'];
        }
        if ($group === 'media') {
            $rules['media_bunnycdn_region'] = ['nullable', 'in:de,ny,la,sg,syd,uk'];
            $rules['media_do_spaces_default_region'] = ['nullable', 'in:nyc1,nyc2,nyc3,sfo1,sfo2,sfo3,tor1,lon1,ams2,ams3,fra1,sgp1,blr1,syd1,NYC1,NYC2,NYC3,SFO1,SFO2,SFO3,TOR1,LON1,AMS2,AMS3,FRA1,SGP1,BLR1,SYD1'];
        }
        if ($group === 'tracking') {
            $rules['google_tag_manager_type'] = ['required','in:gtm,id'];
        }
        return $rules;
    }

    public static function validate(string $group, array $values, array $current): void
    {
        if ($group === 'email') {
            foreach (['email_host','email_local_domain','email_mail_gun_domain'] as $key) {
                if (isset($values[$key]) && $values[$key] !== '') {
                    self::hostname($key, (string)$values[$key], $key === 'email_host');
                }
            }
            if (!empty($values['email_ses_region'])) {
                Validator::make($values, ['email_ses_region' => ['string','regex:/^[a-z]{2}(?:-[a-z]+){1,3}-[1-9][0-9]?$/D']])->validate();
            }
        }
        if ($group !== 'media') {
            return;
        }

        $data = array_replace($current, $values);
        if (array_key_exists('media_upload_path', $values) || !empty($values['media_customize_upload_path'])) {
            self::uploadPath((string)($data['media_upload_path'] ?? ''));
        }
        foreach ($values as $key => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            if (str_ends_with($key, '_endpoint') && !str_ends_with($key, '_style_endpoint')) {
                $endpointPattern = match ($key) {
                    'media_aws_endpoint' => '/^s3(?:-fips)?(?:[.-](?:dualstack\.)?[a-z0-9-]+)?\.amazonaws\.com(?:\.cn)?$/D',
                    'media_r2_endpoint' => '/^[a-f0-9]{32}(?:\.(?:eu|fedramp))?\.r2\.cloudflarestorage\.com$/D',
                    'media_do_spaces_endpoint' => '/^[a-z]{3}[0-9]\.digitaloceanspaces\.com$/D',
                    'media_backblaze_endpoint' => '/^s3\.[a-z0-9-]+\.backblazeb2\.com$/D',
                    default => throw new \LogicException('Unregistered media connection endpoint'),
                };
                self::httpsUrl($key, (string)$value, $endpointPattern);
            } elseif (str_ends_with($key, '_url') || str_ends_with($key, '_custom_domain')) {
                self::httpsUrl($key, (string)$value);
            } elseif ($key === 'media_bunnycdn_hostname') {
                self::hostname($key, (string)$value, true);
            } elseif (str_ends_with($key, '_bucket') || $key === 'media_bunnycdn_zone') {
                Validator::make([$key=>$value], [$key=>['string','max:63','regex:/^[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?$/iD']])->validate();
            } elseif (in_array($key, ['media_s3_path','media_wasabi_root'], true)) {
                $path = trim((string)$value, '/');
                if ($path !== '' && !preg_match('~^[\pL\pN_-]+(?:/[\pL\pN_-]+)*$~uD', $path)) {
                    self::invalid($key);
                }
            }
        }
    }

    private static function uploadPath(string $path): void
    {
        if (!preg_match('~^[\pL\pN_-]+(?:/[\pL\pN_-]+)*$~uD', $path)) {
            self::invalid('media_upload_path');
        }
        $parts = explode('/', $path);
        if (in_array(strtolower($parts[0]), ['vendor','build','themes','plugins','js','css','assets','fonts','images'], true)) {
            self::invalid('media_upload_path');
        }
        $root = public_path();
        foreach ($parts as $part) {
            $root .= '/'.$part;
            if ((is_link($root) && !($root === public_path('storage') && realpath($root) !== false && realpath($root) === realpath(storage_path('app/public'))))
                || (file_exists($root) && !is_dir($root))) {
                self::invalid('media_upload_path');
            }
        }
    }

    private static function httpsUrl(string $key, string $url, ?string $endpointPattern = null): void
    {
        $parts = parse_url($url);
        if (!$parts || ($parts['scheme'] ?? '') !== 'https' || !isset($parts['host'])
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
            || ($parts['port'] ?? 443) !== 443 || str_contains($url, '\\') || preg_match('/[\x00-\x20]/', $url)) {
            self::invalid($key);
        }
        $host = strtolower($parts['host']);
        if ($endpointPattern && (!preg_match($endpointPattern, $host) || trim($parts['path'] ?? '', '/') !== '')) {
            self::invalid($key);
        }
        self::hostname($key, $host, true);
    }

    /** Resolve once immediately before connecting and use the validated address as the socket destination. */
    public static function publicSmtpAddress(string $host): string
    {
        return self::hostname('email_host', $host, true);
    }

    private static function hostname(string $key, string $host, bool $mustResolve = false): string
    {
        if (!filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) || !str_contains($host, '.')
            || filter_var($host, FILTER_VALIDATE_IP) || !preg_match('/\.[a-z]{2,63}$/iD', $host)
            || preg_match('/\.(localhost|local|test|invalid|internal|lan)$/iD', $host)) {
            self::invalid($key);
        }
        if ($mustResolve) {
            $records = @dns_get_record($host, DNS_A | DNS_AAAA);
            $addresses = array_merge(array_column($records ?: [], 'ip'), array_column($records ?: [], 'ipv6'));
            if (!$addresses) {
                self::invalid($key);
            }
            foreach ($addresses as $address) {
                $binary = inet_pton($address);
                if (!filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) || $binary === false
                    || (strlen($binary) === 4 ? ord($binary[0]) >= 224 : ord($binary[0]) === 255)) {
                    self::invalid($key);
                }
            }
            return $addresses[0];
        }

        return $host;
    }

    private static function invalid(string $key): never
    {
        throw ValidationException::withMessages([$key => trans('validation.in', ['attribute'=>$key])]);
    }
}
