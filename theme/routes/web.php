<?php

use Alphasky\Base\Facades\AdminHelper;
use Illuminate\Support\Facades\Route;

Route::group(['namespace' => 'Alphasky\Theme\Http\Controllers'], function (): void {
    Route::get('studio-review/{id}', 'DesignStudioController@review')
        ->whereUuid('id')->name('studio.review')->middleware('signed');

    AdminHelper::registerRoutes(function (): void {
        Route::get('theme/studio', [
            'as'=>'theme.studio.index', 'uses'=>'DesignStudioController@index', 'permission'=>'theme.options',
        ]);
        Route::post('theme/studio', [
            'as'=>'theme.studio.edit', 'uses'=>'DesignStudioController@edit',
            'permission'=>'theme.options', 'middleware'=>['preventDemo','throttle:120,1'],
        ]);
        if (config('packages.theme.general.display_theme_manager_in_admin_panel', true)) {
            Route::group(['prefix' => 'theme'], function (): void {
                Route::get('all', [
                    'as' => 'theme.index',
                    'uses' => 'ThemeController@index',
                ]);

                Route::post('active', [
                    'as' => 'theme.active',
                    'uses' => 'ThemeController@postActivateTheme',
                    'middleware' => 'preventDemo',
                    'permission' => 'theme.index',
                ]);

                Route::post('remove', [
                    'as' => 'theme.remove',
                    'uses' => 'ThemeController@postRemoveTheme',
                    'middleware' => 'preventDemo',
                    'permission' => 'theme.index',
                ]);
            });
        }

        if (config('packages.theme.general.slider_studio', false)) {
            foreach (['classic', 'wowy-hero'] as $template) {
                Route::get('theme/studio/slider/'.$template, [
                    'as' => 'theme.studio.'.$template.'.index',
                    'uses' => 'SliderStudioController@index',
                    'permission' => 'theme.options',
                ]);
            }
            Route::post('theme/studio/slider', [
                'as' => 'theme.studio.publish',
                'uses' => 'SliderStudioController@publish',
                'permission' => 'theme.options',
                'middleware' => 'preventDemo',
            ]);
        }

        Route::group(['prefix' => 'theme/options/{id?}'], function (): void {
            Route::get('', [
                'as' => 'theme.options',
                'uses' => 'ThemeController@getOptions',
            ]);

            Route::post('', [
                'as' => 'theme.options.post',
                'uses' => 'ThemeController@postUpdate',
                'permission' => 'theme.options',
            ]);
        });

        Route::group(['prefix' => 'theme/custom-css'], function (): void {
            Route::get('', [
                'as' => 'theme.custom-css',
                'uses' => 'ThemeController@getCustomCss',
            ]);

            Route::post('', [
                'as' => 'theme.custom-css.post',
                'uses' => 'ThemeController@postCustomCss',
                'permission' => 'theme.custom-css',
                'middleware' => 'preventDemo',
            ]);
        });

        Route::group(['prefix' => 'theme/custom-js'], function (): void {
            Route::get('', [
                'as' => 'theme.custom-js',
                'uses' => 'ThemeController@getCustomJs',
            ]);

            Route::post('', [
                'as' => 'theme.custom-js.post',
                'uses' => 'ThemeController@postCustomJs',
                'permission' => 'theme.custom-js',
                'middleware' => 'preventDemo',
            ]);
        });

        Route::group(['prefix' => 'theme/custom-html'], function (): void {
            Route::get('', [
                'as' => 'theme.custom-html',
                'uses' => 'ThemeController@getCustomHtml',
            ]);

            Route::post('', [
                'as' => 'theme.custom-html.post',
                'uses' => 'ThemeController@postCustomHtml',
                'permission' => 'theme.custom-html',
                'middleware' => 'preventDemo',
            ]);
        });

        Route::group(['prefix' => 'theme/robots-txt'], function (): void {
            Route::get('', [
                'as' => 'theme.robots-txt',
                'uses' => 'ThemeController@getRobotsTxt',
            ]);

            Route::post('', [
                'as' => 'theme.robots-txt.post',
                'uses' => 'ThemeController@postRobotsTxt',
                'permission' => 'theme.robots-txt',
                'middleware' => 'preventDemo',
            ]);
        });

        Route::prefix('settings')->name('settings.')->group(function (): void {
            Route::prefix('website-tracking')->group(function (): void {
                Route::get('/', [
                    'as' => 'website-tracking',
                    'uses' => 'WebsiteTrackingSettingController@edit',
                ]);

                Route::put('/', [
                    'as' => 'website-tracking.update',
                    'uses' => 'WebsiteTrackingSettingController@update',
                    'permission' => 'settings.website-tracking',
                    'middleware' => 'preventDemo',
                ]);
            });
        });
    });
});
