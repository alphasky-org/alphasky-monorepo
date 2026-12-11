<?php
namespace Alphasky\Base\Supports\WebsiteDesign;

use Alphasky\ACL\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Alphasky\Theme\Facades\ThemeOption;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

/** Tenant-only settings API, used by the authenticated owner broker and central JSON workflow. */
final class DesignSettings
{
    public function registry(): array
    {
        $groups = [
            'general' => ['request'=>'GeneralSettingRequest','fields'=>['admin_email','time_zone','cms_only_backend_mode','locale','locale_direction','redirect_404_to_homepage','enable_send_error_reporting_via_email']],
            'admin-appearance' => ['request'=>'AdminAppearanceRequest','fields'=>['login_screen_backgrounds','admin_logo','admin_logo_max_height','admin_favicon','admin_favicon_type','admin_title','rich_editor','enable_page_visual_builder','admin_appearance_layout','show_admin_bar','show_theme_guideline_link','admin_appearance_show_menu_item_icon','admin_appearance_show_get_started','admin_appearance_container_width','admin_primary_font','admin_primary_color','admin_secondary_color','admin_heading_color','admin_text_color','admin_link_color','admin_link_hover_color']],
            'cache' => ['request'=>'CacheSettingRequest','fields'=>['cache_admin_menu_enable','enable_cache_site_map','cache_front_menu_enabled','cache_user_avatar_enabled','shortcode_cache_enabled','widget_cache_enabled','plugin_cache_enabled','cache_time_site_map','shortcode_cache_ttl','widget_cache_ttl']],
            'datatables' => ['request'=>'DataTableSettingRequest','fields'=>['datatables_default_show_column_visibility','datatables_default_show_export_button','datatables_default_enable_responsive','datatables_pagination_type']],
            'phone-number' => ['request'=>'PhoneNumberSettingRequest','fields'=>['phone_number_enable_country_code','phone_number_available_countries','phone_number_min_length','phone_number_max_length']],
            'media' => ['request'=>'MediaSettingRequest','fields'=>['media_folders_can_add_watermark','media_image_processing_library','media_turn_off_automatic_url_translation_into_latin','media_use_original_name_for_file_path','media_keep_original_file_size_and_quality','media_image_quality','media_default_placeholder_image','max_upload_filesize','media_chunk_enabled','media_chunk_size','media_max_file_size','media_watermark_enabled','media_watermark_source','media_watermark_size','media_watermark_opacity','media_watermark_position','media_watermark_position_x','media_watermark_position_y','media_thumbnail_crop_position','media_convert_image_to_webp','media_enable_thumbnail_sizes','media_reduce_large_image_size','media_image_max_width','media_image_max_height','media_convert_file_name_to_uuid']],
            'email' => ['request'=>'EmailSettingRequest','fields'=>['email_from_name','email_from_address','email_default_locale']],
        ];
        foreach (['media', 'email'] as $id) {
            $groups[$id]['fields'] = [...$groups[$id]['fields'], ...SiteConnectionSettings::publicFields($id)];
        }
        foreach (array_keys(\Alphasky\Media\Facades\RvMedia::getSizes()) as $size) {
            $groups['media']['fields'][] = "media_sizes_{$size}_width";
            $groups['media']['fields'][] = "media_sizes_{$size}_height";
        }
        if (class_exists(ThemeOption::class) && \Illuminate\Support\Facades\Route::has('theme.options')) {
            $groups['theme-appearance'] = ThemeSettingsGroup::definition();
        }
        // Reviewed plugins may register additional settings; never accept registry definitions from AI JSON.
        return SettingsFieldCatalog::pages(apply_filters('website_design_settings_registry', $groups + DesignSettingsExtensions::groups()));
    }

    private function rules(array $group, array $values = []): array
    {
        if(isset($group['rules']))return $group['rules'];
        $class = $group['request'];
        if (!str_contains($class, '\\')) $class = 'Alphasky\\Setting\\Http\\Requests\\'.$class;
        $request = new $class(); $request->replace($values);
        return SiteConnectionSettings::rules($group['id'], apply_filters('core_request_rules', $request->rules(), $request));
    }

    private function current(array $group, string $key, mixed $rules): mixed
    {
        $value = setting($group['storage'] === 'theme_options' ? ThemeOption::getCurrentOptionKey($key) : $key);
        if ($key === 'email_sendmail_path' && !in_array($value, SiteConnectionSettings::SENDMAIL, true)) {
            // Existing custom commands can contain arguments that do not belong in the remote catalog.
            return null;
        }
        $rules = Arr::wrap($rules);
        if (in_array('array', $rules, true) && is_string($value)) return json_decode($value, true) ?: [];
        return $value;
    }

    public function inventory(): array
    {
        $out = [];
        $choiceSets = [];
        foreach ($this->registry() as $id=>$group) {
            $rules = $this->rules($group);
            $controls = SettingsFieldCatalog::controls($group, $rules);
            $fields = [];
            $manual = [];
            foreach ($group['manual_fields'] ?? [] as $key => $field) {
                $manual[$key] = SettingsFieldCatalog::manual($key, $field);
            }
            foreach ($rules as $key => $validation) {
                if (str_contains($key, '.') || str_contains($key, '*') || SiteConnectionSettings::omitted($id, $key)
                    || in_array($key, SiteConnectionSettings::privateFields($id), true)) {
                    continue;
                }
                if (!in_array($key, $group['fields'], true) || (!($id === 'email-templates' && isset($group['descriptions'][$key]) && preg_match('/_(subject|status)$/D', $key)) && SettingsFieldCatalog::sensitive($key) && $key !== 'email_sendmail_path')) {
                    $manual[$key] = SettingsFieldCatalog::manual($key, $controls[$key] ?? []);
                    continue;
                }
                $description = $group['descriptions'][$key] ?? $controls[$key] ?? [];
                if ($id === 'tracking' && $key === 'google_tag_manager_type') {
                    $description['options'] = array_intersect_key($description['options'] ?? [], array_flip(['gtm','id']));
                }
                if ($key === 'email_log_channel') {
                    $description['options'] = array_intersect_key($description['options'] ?? [], array_flip(['single','daily']));
                }
                if ($key === 'email_sendmail_path') {
                    $description['options'] = array_combine(SiteConnectionSettings::SENDMAIL, SiteConnectionSettings::SENDMAIL);
                    unset($description['hint']);
                    if (!in_array($description['display_value'] ?? null, SiteConnectionSettings::SENDMAIL, true)) {
                        $description['display_value'] = null;
                    }
                }
                $fields[$key] = SettingsFieldCatalog::field($key, Arr::wrap($validation), $description);
                if (in_array('in:', $fields[$key]['rules'], true)) {
                    // The installed form has no available choices (for example, no site locales).
                    $manual[$key] = SettingsFieldCatalog::manual($key, $fields[$key]);
                    unset($fields[$key]);
                    continue;
                }
                if ($fields[$key]['type'] === 'font' && empty($fields[$key]['choices'])) {
                    $fields[$key]['choices_ref'] = 'fonts';
                    $choiceSets['fonts'] ??= array_map(static fn ($font) => ['value' => $font, 'label' => $font], \Alphasky\Base\Facades\BaseHelper::getFonts());
                }
                $fields[$key]['value'] = $this->current($group, $key, $validation);
                $display = $fields[$key]['value'] ?? $description['display_value'] ?? null;
                if (in_array($fields[$key]['type'], ['repeater','multiselect','list'], true) && is_string($display)) {
                    $decoded = json_decode($display, true);
                    if (is_array($decoded)) {
                        $display = $decoded;
                    }
                }
                $fields[$key]['display_value'] = $display;
                if (in_array($key, ['phone_number_available_countries', 'media_folders_can_add_watermark'], true)) {
                    $fields[$key]['select_all'] = ['control' => $key.'_all', 'value' => []];
                }
            }
            $out[$id] = Arr::only($group, ['title','route','url','permission','read_permission','storage','installed']) + [
                'fields' => $fields,
                'manual_fields' => $manual,
                'private_fields' => SiteConnectionSettings::describePrivateFields($id, $group),
                'native_actions' => NativeSettingsActions::forGroup($id, $group['url']),
                'requires_confirmation' => $group['confirmation'] ?? in_array($id, ['general','email'], true),
                'dependencies' => $group['dependencies'] ?? [],
            ];
        }
        $actions = [
            'settings.read' => ['read_only' => true],
            'settings.operation' => ['operations_from' => 'groups.native_actions'],
            'site.inspect' => ['subjects' => SiteInspection::subjects(), 'read_only' => true],
            'backup.create' => ['requires' => ['backup'], 'scope' => 'Database and uploaded media, not server configuration or source code.'],
        ];
        if (\Illuminate\Support\Facades\Route::has('pages.store') && \Illuminate\Support\Facades\Route::has('pages.edit')) {
            $actions['page.create_draft'] = ['requires_confirmation' => true];
        }
        $modules = (new ModuleInspection())->catalog();
        if ($modules) {
            $actions['module.describe'] = ['read_only' => true, 'modules' => $modules];
        }
        return ['version'=>1,'groups'=>$out,'choice_sets'=>$choiceSets,'actions'=>$actions,
            'installed_plugins'=>array_values(get_active_plugins()),'protected_settings'=>DesignSettingsExtensions::protectedSettings(),
            'unavailable'=>'Credentials, executable custom code, destructive maintenance and unregistered settings require a reviewed adapter; never guess or bypass them.'];
    }

    public static function validateEnvelope(array $plan): void
    {
        if (($plan['version'] ?? null) !== 1) {
            throw new RuntimeException('invalid_settings_plan');
        }
        $keys = match ($plan['action'] ?? '') {
            'settings.read' => ['group', 'fields'],
            'settings.operation' => ['operation','parameters','confirmed'],
            'site.inspect' => ['subject'],
            'module.describe' => ['module', 'resource'],
            'page.create_draft' => ['title', 'content', 'confirmed'],
            'settings.update' => ['group', 'values', 'expected', 'confirmed'],
            'backup.create' => ['name', 'include_media', 'confirmed'],
            default => throw new RuntimeException('unsupported_settings_action'),
        };
        if (array_diff(array_keys($plan), ['action', 'version', ...$keys])) {
            throw new RuntimeException('invalid_settings_plan');
        }
        if ($plan['action'] === 'settings.operation') {
            NativeSettingsActions::validate($plan);
        }
        if ($plan['action'] === 'settings.read') {
            $fields = $plan['fields'] ?? null;
            if (!is_string($plan['group'] ?? null) || !is_array($fields) || !array_is_list($fields)
                || !$fields || count($fields) > 60 || count(array_filter($fields, 'is_string')) !== count($fields)
                || count(array_unique($fields)) !== count($fields)) {
                throw new RuntimeException('invalid_settings_fields');
            }
        }
        if ($plan['action'] === 'site.inspect' && !in_array($plan['subject'] ?? null, SiteInspection::subjects(), true)) {
            throw new RuntimeException('unsupported_inspection_subject');
        }
        if ($plan['action'] === 'module.describe') {
            foreach (['module','resource'] as $key) {
                if (!is_string($plan[$key] ?? null) || !preg_match('/^[a-z][a-z0-9_]{0,100}$/D', $plan[$key])) {
                    throw new RuntimeException('invalid_module_resource');
                }
            }
        }
        if ($plan['action'] === 'page.create_draft' && (!is_string($plan['title'] ?? null)
            || trim($plan['title']) === '' || mb_strlen($plan['title']) > 120 || !is_string($plan['content'] ?? '')
            || mb_strlen($plan['content'] ?? '') > 10000 || preg_match('/[<>\[\]\x00]/u', $plan['title'].($plan['content'] ?? '')))) {
            throw new RuntimeException('invalid_draft_page');
        }
        if ($plan['action'] === 'settings.update' && (!is_string($plan['group'] ?? null)
            || !is_array($plan['values'] ?? null) || !$plan['values'] || count($plan['values']) > 60
            || !is_array($plan['expected'] ?? null))) {
            throw new RuntimeException('invalid_settings_values');
        }
        if ($plan['action'] === 'backup.create' && (!is_bool($plan['include_media'] ?? null)
            || !is_string($plan['name'] ?? null) || trim($plan['name']) === '' || mb_strlen($plan['name']) > 120)) {
            throw new RuntimeException('invalid_backup_plan');
        }
        if (strlen(json_encode($plan,JSON_THROW_ON_ERROR))>30000) throw new RuntimeException('settings_plan_too_large');
    }

    public function authorizeForAdmin(User $actor, array $plan): void
    {
        self::validateEnvelope($plan);
        $group = isset($plan['group']) ? ($this->registry()[$plan['group']] ?? null) : null;
        if (isset($plan['group']) && !$group) {
            throw new RuntimeException('unsupported_settings_group');
        }
        if ($plan['action'] === 'settings.operation') {
            NativeSettingsActions::authorize($actor, $plan['operation']);
            return;
        }
        $permissions = match ($plan['action']) {
            'settings.read' => [$group['read_permission'] ?? $group['permission'] ?? 'superuser'],
            'settings.update' => [$group['permission'] ?? 'superuser'],
            'backup.create' => ['backups.create'],
            'page.create_draft' => ['pages.create'],
            'module.describe' => [],
            'site.inspect' => SiteInspection::permissions($plan['subject']),
        };
        if ($plan['action'] === 'settings.update' || $plan['action'] === 'backup.create') {
            $plugins = $group['dependencies'] ?? [];
            if ($plan['action'] === 'backup.create') {
                $plugins[] = 'backup';
            }
            foreach ($plugins as $plugin) {
                if (!is_plugin_active($plugin)) {
                    $permissions[] = 'plugins.marketplace';
                    break;
                }
            }
        }
        if ($plan['action'] === 'module.describe'
            && !isset((new ModuleInspection())->catalog($actor)[$plan['module']][$plan['resource']])) {
            throw new AuthorizationException();
        }
        foreach ($permissions as $permission) {
            if ($permission === 'superuser' ? !$actor->isSuperUser() : !$actor->hasPermission($permission)) {
                throw new AuthorizationException();
            }
        }
    }

    public function applyForAdmin(User $actor, string $operation, array $plan): array
    {
        $this->authorizeForAdmin($actor, $plan);

        return $this->execute($operation, $plan, $actor);
    }

    private function readFields(array $plan): array
    {
        $group = $this->inventory()['groups'][$plan['group']] ?? null;
        if (!$group || array_diff($plan['fields'], array_keys($group['fields']))) {
            throw new RuntimeException('unsupported_settings_fields');
        }
        foreach ($group['dependencies'] ?? [] as $plugin) {
            if (!is_plugin_active($plugin)) {
                throw new RuntimeException('settings_dependency_missing');
            }
        }
        $values = [];
        foreach ($plan['fields'] as $key) {
            $values[$key] = $group['fields'][$key]['display_value'] ?? $group['fields'][$key]['value'];
        }

        return ['group' => $plan['group'], 'values' => $values, 'measured_at' => now()->toIso8601String()];
    }

    public function apply(string $operation, array $plan): array
    {
        return $this->execute($operation, $plan, null);
    }

    private function execute(string $operation, array $plan, ?User $actor): array
    {
        self::validateEnvelope($plan);
        $this->validateOperationId($operation);
        if ($plan['action'] === 'settings.operation') {
            return $this->asDashboardUser($actor, function (User $user) use ($operation, $plan) {
                NativeSettingsActions::authorize($user, $plan['operation']);
                if (NativeSettingsActions::definition($plan['operation'])['read_only']) {
                    return NativeSettingsActions::run($user, $operation, $plan);
                }
                if (($plan['confirmed'] ?? false) !== true) throw new RuntimeException('settings_confirmation_required');
                $parameters = $plan['parameters'];
                ksort($parameters);
                $hash = hash('sha256', json_encode(['native-operation-v1', $user->getKey(), $plan['operation'], $parameters], JSON_THROW_ON_ERROR));
                return $this->writeOnce($operation, $hash, fn () => $plan, $user);
            });
        }
        if (in_array($plan['action'], ['module.describe', 'site.inspect', 'settings.read'], true)) {
            $observation = match ($plan['action']) {
                'module.describe' => $this->asDashboardUser($actor, fn (User $user) => (new ModuleInspection())->describe($plan['module'], $plan['resource'], $user)),
                'site.inspect' => (new SiteInspection())->measure($plan['subject'], $actor),
                'settings.read' => $this->readFields($plan),
            };

            return ['verified' => true, 'action' => $plan['action'], 'observation' => $observation];
        }
        if ($plan['action'] === 'page.create_draft' && ($plan['confirmed'] ?? false) !== true) {
            throw new RuntimeException('settings_confirmation_required');
        }
        $hash = hash('sha256', json_encode($plan, JSON_THROW_ON_ERROR));
        return $this->writeOnce($operation, $hash, fn () => $plan, $actor);
    }

    /** A manual save is identified by its original client request, independently of current database values. */
    public function applyManualSettings(string $operation, string $fingerprint, \Closure $prepare): array
    {
        $this->validateOperationId($operation);

        return $this->writeOnce($operation, 'manual-v1:'.$fingerprint, static function () use ($prepare) {
            $plan = $prepare();
            if (($plan['action'] ?? null) !== 'settings.update') throw new RuntimeException('invalid_settings_plan');
            return $plan;
        }, null);
    }

    /** A private receipt contains only names and a keyed fingerprint, never submitted values. */
    public function applyPrivateSettings(string $operation, string $fingerprint, \Closure $prepare, \Closure $store): array
    {
        $this->validateOperationId($operation);
        return $this->writeOnce($operation, 'private-v1:'.$fingerprint, $prepare, null, $store);
    }

    private function validateOperationId(string $operation): void
    {
        if (!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D', $operation)) {
            throw new RuntimeException('invalid_settings_operation');
        }
    }

    private function writeOnce(string $operation, string $hash, \Closure $prepare, ?User $actor, ?\Closure $privateWrite = null): array
    {
        $root = storage_path('app/private/design-settings');
        if (!is_dir($root) && !@mkdir($root, 0700, true) && !is_dir($root)) {
            throw new RuntimeException('settings_storage_unavailable');
        }
        if (is_link($root)) throw new RuntimeException('unsafe_settings_path');
        $lock = fopen($root.'/operation.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX)) throw new RuntimeException('settings_locked');
        try {
            $file = $root.'/'.$operation.'.json';
            if (is_file($file)) {
                $old = json_decode(file_get_contents($file), true);
                if (!is_array($old)) throw new RuntimeException('settings_requires_reconciliation');
                if (($old['hash'] ?? '') !== $hash) throw new RuntimeException('settings_operation_conflict');
                if (($old['status'] ?? '') !== 'completed') throw new RuntimeException('settings_requires_reconciliation');

                return $old['result'];
            }

            setting()->load(true);
            $plan = $prepare();
            if ($privateWrite !== null) {
                $this->writeReceipt($file, ['hash'=>$hash,'status'=>'applying','fields'=>$plan['fields']]);
                $result = DB::transaction($privateWrite);
                $this->writeReceipt($file, ['hash'=>$hash,'status'=>'completed','result'=>$result]);
                return $result;
            }
            self::validateEnvelope($plan);
            if ($plan['action'] === 'settings.update') {
                $this->validateUpdate($plan);
            }
            // Receipts identify native operations without recording messages or editable template text.
            $audit = $plan['action'] === 'settings.operation' ? Arr::only($plan,['version','action','operation']) : $plan;
            $this->writeReceipt($file, ['hash'=>$hash, 'status'=>'applying', 'plan'=>$audit]);
            $result = match ($plan['action']) {
                'settings.operation' => $this->asDashboardUser($actor, fn (User $user) => NativeSettingsActions::run($user, $operation, $plan)),
                'backup.create' => $this->createBackup($plan),
                'settings.update' => DB::transaction(fn () => $this->update($plan)),
                'page.create_draft' => ['verified'=>true, 'action'=>'page.create_draft', 'observation'=>$this->asDashboardUser($actor, fn (User $user) => (new DraftPage())->create($plan, $user))],
            };
            $this->writeReceipt($file, ['hash'=>$hash, 'status'=>'completed', 'result'=>$result]);

            return $result;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function writeReceipt(string $path, array $data): void
    {
        $json = json_encode($data, JSON_THROW_ON_ERROR);
        $temporary = tempnam(dirname($path), '.receipt-');
        if ($temporary === false) throw new RuntimeException('settings_storage_unavailable');
        try {
            if (!chmod($temporary, 0600) || file_put_contents($temporary, $json) !== strlen($json) || !rename($temporary, $path)) {
                throw new RuntimeException('settings_storage_unavailable');
            }
        } finally {
            if (is_file($temporary)) unlink($temporary);
        }
    }

    /** Native tables and content hooks consult the current web user, including in a signed tenant worker. */
    public function asSiteOwner(callable $callback): mixed
    {
        return $this->asDashboardUser(null, $callback);
    }

    public function asDashboardUser(?User $actor, callable $callback): mixed
    {
        $actor ??= User::query()->where('super_user', true)
            ->whereHas('activations', fn ($query) => $query->where('completed', true))->orderBy('id')->firstOrFail();
        $guard = auth()->guard('web');
        $previous = $guard->user();
        if ($previous && $actor->is($previous)) {
            return $callback($actor);
        }
        $request = request();
        $resolver = $request->getUserResolver();
        $guard->setUser($actor);
        $request->setUserResolver(fn () => $actor);
        try {
            return $callback($actor);
        } finally {
            $request->setUserResolver($resolver);
            $previous ? $guard->setUser($previous) : $guard->forgetUser();
        }
    }

    private function validateUpdate(array $plan): void
    {
        $group=$this->registry()[$plan['group']]??null;
        if(array_diff(array_keys($plan['values']),array_keys($this->inventory()['groups'][$plan['group']]['fields']??[])))throw new RuntimeException('unsupported_settings_fields');
        if(!$group || array_diff(array_keys($plan['values']),$group['fields']))throw new RuntimeException('unsupported_settings_fields');
        if(($group['confirmation']??in_array($plan['group'],['general','email'],true))&&($plan['confirmed']??false)!==true)throw new RuntimeException('settings_confirmation_required');
        foreach($group['dependencies']??[] as$plugin)if(!is_plugin_active($plugin))throw new RuntimeException('settings_dependency_missing');
        $baseRules=$this->rules($group);$current=[];foreach($group['fields']as$key)if(isset($baseRules[$key]))$current[$key]=$this->current($group,$key,$baseRules[$key]);
        $rules=$this->rules($group,array_replace($current,$plan['values']));$selected=[];$data=[];
        foreach($group['fields']as$key)if(isset($rules[$key]))$data[$key]=$this->current($group,$key,$rules[$key]);
        foreach($plan['values'] as $key=>$value) {
            if(!array_key_exists($key,$plan['expected'])||$data[$key]!==$plan['expected'][$key])throw new RuntimeException('settings_changed');
            $selected[$key]=$rules[$key];
            foreach($rules as $name=>$rule)if(str_starts_with($name,$key.'.'))$selected[$name]=$rule;
        }
        if ($plan['group'] === 'media') {
            $data['media_driver'] = \Alphasky\Media\Facades\RvMedia::getMediaDriver();
        }
        Validator::make(array_replace($data,$plan['values']),$selected)->validate();
        if ($group['storage'] === 'theme_options') {
            ThemeSettingsGroup::validateRepeaters($plan['values']);
        }
        SiteConnectionSettings::validate($plan['group'], $plan['values'], $data);
        DesignSettingsExtensions::validate($plan['group'],$plan['values'],$data);
        array_walk_recursive($plan['values'],static function($value){if(is_string($value)&&preg_match('/[\x00<>]/u',$value))throw new RuntimeException('invalid_settings_text');});
    }

    private function update(array $plan): array
    {
        $values=$plan['values'];
        if ($plan['group'] === 'permalinks') {
            $key = \Alphasky\Slug\Facades\SlugHelper::getSettingKey('public_single_ending_url');
            if (isset($values[$key])) {
                $values[$key] = ltrim((string)$values[$key], '.');
            }
        }
        if ($plan['group'] === 'theme-appearance') {
            foreach ($values as $key => $value) {
                ThemeOption::setOption($key, is_array($value) ? json_encode($value, JSON_THROW_ON_ERROR) : (string)$value);
            }
            ThemeOption::saveOptions();
            foreach ($values as $key => $value) {
                $stored = setting(ThemeOption::getCurrentOptionKey($key));
                $matches = is_array($value) ? json_decode((string)$stored, true) === $value : (string)$stored === (string)$value;
                if (!$matches) {
                    throw new RuntimeException('settings_verification_failed');
                }
            }
            return ['verified' => true, 'action' => 'settings.update', 'group' => $plan['group'], 'fields' => array_keys($values)];
        }
        if ($plan['group'] === 'email' && array_key_exists('email_host', $values) && setting('email_credentials_host') === null) {
            // Keep current credentials bound to their original host until a new pair is entered privately.
            setting()->set('email_credentials_host', (string) setting('email_host', config('mail.mailers.smtp.host')));
        }
        do_action('core_before_update_settings',$values,'');
        foreach($values as$key=>$value)setting()->set($key,is_array($value)?json_encode($value,JSON_THROW_ON_ERROR):(string)$value,true);
        setting()->save();
        DesignSettingsExtensions::after($plan['group'],$values);
        \Alphasky\Base\Facades\DashboardMenu::clearCaches();
        do_action('core_after_update_settings',$values,'');
        cache()->forget('core.base.boot_settings');
        foreach($values as$key=>$value){$expected=is_array($value)?json_encode($value,JSON_THROW_ON_ERROR):(string)$value;if((string)setting($key)!==$expected)throw new RuntimeException('settings_verification_failed');}
        return ['verified'=>true,'action'=>'settings.update','group'=>$plan['group'],'fields'=>array_keys($values)];
    }

    public function createBackup(array $plan): array
    {
        if(!is_plugin_active('backup')||!class_exists(\Alphasky\Backup\Supports\Backup::class))throw new RuntimeException('backup_dependency_missing');
        Validator::make($plan,['name'=>'required|string|max:120','include_media'=>'required|boolean'])->validate();
        $backup=app(\Alphasky\Backup\Supports\Backup::class);
        $data=$backup->createBackupFolder($plan['name'],'Created through the site administration assistant.');$key=$data['key'];
        if(!$backup->backupDb($key))throw new RuntimeException('backup_database_failed');
        if($plan['include_media'])$backup->backupFolder(\Alphasky\Media\Facades\RvMedia::getUploadPath(),$key);
        $archives = [$backup->getBackupDatabasePath($key)];
        if ($plan['include_media']) {
            $archives[] = $backup->getBackupStoragePath($key);
        }
        foreach ($archives as $index => $path) {
            if (!is_file($path) || is_link($path) || !chmod($path, 0600)) {
                throw new RuntimeException('backup_verification_failed');
            }
            $zip = new \ZipArchive();
            if ($zip->open($path, \ZipArchive::RDONLY | \ZipArchive::CHECKCONS) !== true) {
                throw new RuntimeException('backup_verification_failed');
            }
            try {
                if ($index === 0 && ($zip->numFiles !== 1 || ($zip->statIndex(0)['size'] ?? 0) < 1)) {
                    throw new RuntimeException('backup_verification_failed');
                }
            } finally {
                $zip->close();
            }
        }
        return ['verified'=>true,'action'=>'backup.create','backup_id'=>$key,'scope'=>$plan['include_media']?'database_and_uploads':'database'];
    }
}
