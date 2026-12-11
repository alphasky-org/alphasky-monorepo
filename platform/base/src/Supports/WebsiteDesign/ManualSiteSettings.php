<?php

namespace Alphasky\Base\Supports\WebsiteDesign;

use RuntimeException;

/** Private hosting bridge. Site ownership is checked before entering this tenant. */
final class ManualSiteSettings
{
    public function __construct(private readonly DesignSettings $settings = new DesignSettings())
    {
    }

    public function catalog(): array
    {
        $catalog = $this->settings->asSiteOwner(fn () => $this->settings->inventory());
        $catalog['form_version'] = 1;
        foreach ($catalog['groups'] as &$group) {
            $group['revision'] = $this->revision($group);
        }
        unset($group);

        return $catalog;
    }

    public function operation(array $input): array
    {
        return $this->settings->apply((string)($input['request_id'] ?? ''), [
            'version'=>1, 'action'=>'settings.operation', 'operation'=>$input['operation'] ?? '',
            'parameters'=>$input['parameters'] ?? [], 'confirmed'=>$input['confirmed'] ?? false,
        ]);
    }

    public function revealToken(array $input): array
    {
        return $this->settings->asSiteOwner(fn ($actor) => ['token'=>IssuedSettingsToken::reveal((string)($input['claim_id'] ?? ''), $actor)]);
    }

    public function save(array $input): array
    {
        $groupId = $input['group'] ?? null;
        $revision = $input['version'] ?? null;
        $values = $input['values'] ?? null;
        $confirmed = ($input['confirmed'] ?? false) === true;
        if (!is_string($groupId) || !is_string($revision) || !is_array($values) || !$values || array_is_list($values)) {
            throw new RuntimeException('unsupported_settings_fields');
        }
        $fingerprint = hash('sha256', json_encode([$groupId, $revision, $this->ordered($values), $confirmed], JSON_THROW_ON_ERROR));

        return $this->settings->applyManualSettings((string) ($input['request_id'] ?? ''), $fingerprint, function () use ($groupId, $revision, $values, $confirmed) {
            $group = $this->settings->inventory()['groups'][$groupId] ?? null;
            if (!$group || array_diff_key($values, $group['fields'])) {
                throw new RuntimeException('unsupported_settings_fields');
            }
            if (!hash_equals($this->revision($group), $revision)) {
                throw new RuntimeException('settings_changed');
            }
            $expected = [];
            foreach (array_keys($values) as $name) {
                $expected[$name] = $group['fields'][$name]['value'];
            }

            return ['version'=>1, 'action'=>'settings.update', 'group'=>$groupId, 'values'=>$values,
                'expected'=>$expected, 'confirmed'=>$confirmed];
        });
    }

    /** Only the owner-authenticated application bridge may supply private values. */
    public function savePrivate(array $input): array
    {
        $id = $input['group'] ?? null;
        $values = $input['values'] ?? null;
        $revision = $input['version'] ?? null;
        if (($input['confirmed'] ?? null) !== true) {
            throw new RuntimeException('settings_confirmation_required');
        }
        if (!is_string($id) || !is_string($revision) || !is_array($values) || !$values || array_is_list($values)) {
            throw new RuntimeException('unsupported_settings_fields');
        }
        $hash = $this->digest([$id, $revision, $this->ordered($values)]);
        return $this->settings->applyPrivateSettings((string) ($input['request_id'] ?? ''), $hash, function () use ($id, $values, $revision) {
            $group = $this->settings->inventory()['groups'][$id] ?? null;
            if (!$group || !($group['installed'] ?? false)) {
                throw new RuntimeException('unsupported_settings_group');
            }
            if (array_diff_key($values, $group['private_fields'])) {
                throw new RuntimeException('unsupported_settings_fields');
            }
            if (!hash_equals($this->revision($group), $revision)) {
                throw new RuntimeException('settings_changed');
            }
            PrivateConnectionValues::validate($id, $values);
            return ['group' => $id, 'fields' => array_keys($values)];
        }, static fn () => PrivateConnectionValues::store($id, $values));
    }

    private function digest(array $data): string
    {
        $key = (string) config('app.key');
        if ($key === '') {
            throw new RuntimeException('settings_storage_unavailable');
        }

        return hash_hmac('sha256', json_encode($data, JSON_THROW_ON_ERROR), $key);
    }

    private function ordered(array $values): array
    {
        if (!array_is_list($values)) {
            ksort($values, SORT_STRING);
        }
        foreach ($values as $key => $value) {
            if (is_array($value)) {
                $values[$key] = $this->ordered($value);
            }
        }

        return $values;
    }

    private function revision(array $group): string
    {
        $values = array_map(static fn (array $field) => $field['value'], $group['fields']);
        ksort($values);

        $privateKeys = array_keys($group['private_fields'] ?? []);
        if ($privateKeys) {
            $private = [];
            foreach ($privateKeys as $key) {
                $private[$key] = setting($key);
            }
            return $this->digest([$values, $private]);
        }

        return hash('sha256', json_encode($values, JSON_THROW_ON_ERROR));
    }
}
