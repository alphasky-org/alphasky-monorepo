<?php

namespace Alphasky\Base\Supports\WebsiteDesign;

use Alphasky\ACL\Models\User;
use Alphasky\Api\Http\Controllers\ApiController;
use Alphasky\Api\Http\Requests\SendNotificationRequest;
use Alphasky\Api\Services\PushNotificationService;
use Alphasky\Base\Http\Responses\BaseHttpResponse;
use Alphasky\Sitemap\Http\Controllers\SitemapSettingController;
use Alphasky\Sitemap\Services\IndexNowService;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use RuntimeException;

final class SiteUtilityOperation
{
    public static function indexNow(string $name): array
    {
        $controller = app(SitemapSettingController::class);
        $service = app(IndexNowService::class);
        if ($service->getApiKey() !== null && $service->getApiKey() !== '' && ! Str::isUuid($service->getApiKey())) {
            throw new RuntimeException('invalid_indexnow_key');
        }
        $response = match ($name) {
            'sitemap.settings.generate-key' => $controller->generateKey($service),
            'sitemap.settings.create-key-file' => $controller->createKeyFile($service),
            'sitemap.settings.submit-sitemap' => $controller->submitSitemap($service),
        };
        $data = $response->getData(true);
        if (! ($data['success'] ?? false) || (array_key_exists('key_file_valid', $data) && ! $data['key_file_valid'])) {
            throw new RuntimeException('indexnow_operation_failed');
        }

        return Arr::only($data, ['success', 'key_file_exists', 'key_file_valid']) + [
            'services' => array_map(static fn ($result) => $result['status'] ?? 'unknown', $data['results'] ?? []),
        ];
    }

    public static function api(string $name, array $parameters, User $actor, string $requestId): array
    {
        if ($name === 'api.sanctum-token.store') {
            Validator::make($parameters, ['name' => 'required|string|max:255'])->validate();

            return DB::transaction(function () use ($actor, $parameters, $requestId) {
                $issued = $actor->createToken($parameters['name']);
                IssuedSettingsToken::store($requestId, $actor, $issued->plainTextToken);

                return ['token_id' => $issued->accessToken->getKey(), 'claim_id' => $requestId,
                    'claim_url' => route('api.sanctum-token.claim', ['claim' => $requestId], false)];
            });
        }
        if ($name === 'api.sanctum-token.destroy') {
            $token = $actor->tokens()->findOrFail($parameters['sanctum_token']);
            $token->delete();

            return ['token_id' => $token->getKey(), 'revoked' => true];
        }
        if ($name === 'api.device-tokens-stats') {
            return app(PushNotificationService::class)->getDeviceTokensCount();
        }
        $request = SendNotificationRequest::create('/', 'POST', $parameters);
        $request->setContainer(app())->setRedirector(app('redirect'))->setUserResolver(fn () => $actor);
        $request->validateResolved();
        $response = app(ApiController::class)->sendNotification($request, BaseHttpResponse::make());
        if ($response->isError()) {
            throw new RuntimeException('notification_delivery_failed');
        }

        return Arr::only($response->toArray()['data'], ['sent_count', 'failed_count', 'removed_invalid_tokens']);
    }
}
