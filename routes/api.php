<?php

use App\Http\Controllers\Api\PageApiController;
use App\Http\Controllers\Api\PublicSiteApiController;
use App\Http\Controllers\Api\WebsiteCustomizationApiController;
use App\Http\Controllers\TemplateController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public Page API Routes
|--------------------------------------------------------------------------
|
| These routes expose published website, theme, setting, and page data
| from CodeBaseHub. Websites are resolved strictly via verified domains.
|
*/

Route::prefix('v1')->group(function () {
    Route::get('/site', [PublicSiteApiController::class, 'site'])->name('api.v1.site');
    Route::get('/theme', [PublicSiteApiController::class, 'theme'])->name('api.v1.theme');
    Route::get('/settings', [PublicSiteApiController::class, 'settings'])->name('api.v1.settings');

    Route::get('/pages', [PageApiController::class, 'index']);
    Route::get('/pages/homepage', [PageApiController::class, 'homepage']);
    Route::get('/pages/{slug}', [PageApiController::class, 'show']);
});

Route::prefix('public/websites/{domain}')->where(['domain' => '[A-Za-z0-9.\-:]+'])->group(function () {
    Route::get('/customization', [WebsiteCustomizationApiController::class, 'customization'])->name('api.public.websites.customization');
    Route::get('/appearance', [WebsiteCustomizationApiController::class, 'appearance'])->name('api.public.websites.appearance');
});

Route::get('/templates/{template}/pages', [TemplateController::class, 'pages'])->name('api.templates.pages');

Route::middleware(['website.sync.auth', 'throttle:website-sync', 'tenant'])->group(function () {
    Route::post('/websites/{website}/sync-page', [PageApiController::class, 'syncFromTenant'])->name('api.websites.sync-page');
});
