<?php

namespace Alphasky\Base\Supports\WebsiteDesign;

use Alphasky\Sitemap\Services\IndexNowService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

/** Native settings storage for deliberate, write-only credential rotation from the tenant owner. */
final class PrivateConnectionValues
{
    public static function validate(string $group, array $values): void
    {
        $rules = [];
        foreach ($values as $name => $value) {
            $rules[$name] = ['required','string','max:255'];
            if ($name === 'indexnow_api_key') {
                $rules[$name][] = 'uuid';
            }
            if (is_string($value) && preg_match('/[\x00-\x1f\x7f]/', $value)) {
                throw new RuntimeException('invalid_private_setting');
            }
        }
        Validator::make($values, $rules)->validate();
        if ($group === 'email' && (isset($values['email_username']) || isset($values['email_password']))) {
            $host = strtolower((string) setting('email_host', config('mail.mailers.smtp.host')));
            if (strtolower((string)setting('email_credentials_host', $host)) !== $host
                && (!isset($values['email_password']) || !isset($values['email_username']))) {
                throw new RuntimeException('smtp_credentials_pair_required');
            }
        }
    }

    public static function store(string $group, array $values): array
    {
        try {
            // The registered service is a singleton. Snapshot before and after the native write.
            $previousIndex = isset($values['indexnow_api_key']) ? new IndexNowService() : null;
            foreach ($values as $name => $value) {
                setting()->set($name, $value, true);
            }
            if ($group === 'email' && (isset($values['email_username']) || isset($values['email_password']))) {
                setting()->set('email_credentials_host', strtolower((string) setting('email_host', config('mail.mailers.smtp.host'))), true);
            }
            setting()->save();
            setting()->load(true);
            foreach ($values as $name => $value) {
                if (!hash_equals($value, (string) setting($name))) {
                    throw new RuntimeException('settings_verification_failed');
                }
            }
            if ($previousIndex !== null) {
                $newIndex = new IndexNowService();
                $existingFile = $newIndex->keyFileExists();
                if (!$newIndex->createKeyFile($values['indexnow_api_key']) || !$newIndex->validateKeyFile()) {
                    throw new RuntimeException('indexnow_key_file_failed');
                }
                if (!$existingFile) {
                    // A committed savepoint does not transfer its rollback callbacks to its parent.
                    foreach (app('db.transactions')->getPendingTransactions() as $transaction) {
                        if ($transaction->connection === DB::connection()->getName()) {
                            $transaction->addCallbackForRollback(fn () => $newIndex->removeOldKeyFile());
                        }
                    }
                }
                DB::afterCommit(static function () use ($previousIndex, $newIndex): void {
                    if ($previousIndex->getApiKey() !== $newIndex->getApiKey()) {
                        $previousIndex->removeOldKeyFile();
                    }
                    app()->forgetInstance(IndexNowService::class);
                });
            }
        } catch (\Throwable) {
            // A database exception can include bindings. Keep it out of responses and error logs.
            throw new RuntimeException('private_settings_save_failed');
        }

        return ['verified'=>true,'action'=>'save_private_setting_group','group'=>$group,'fields'=>array_keys($values)];
    }
}
