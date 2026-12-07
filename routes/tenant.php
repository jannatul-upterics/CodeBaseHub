<?php

declare(strict_types=1);

use App\Http\Controllers\TenantPageController;
use Illuminate\Support\Facades\Route;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;

/*
|--------------------------------------------------------------------------
| Tenant Routes
|--------------------------------------------------------------------------
|
| Here you can register the tenant routes for your application.
| These routes are loaded by the TenantRouteServiceProvider.
|
| Feel free to customize them however you want. Good luck!
|
*/

Route::middleware([
    'web',
    PreventAccessFromCentralDomains::class,
    'tenant:strict',
])->group(function () {
    // Root '/' is dispatched via RootPageController in routes/web.php so central and tenant roots never collide.
    Route::get('/{slug}', [TenantPageController::class, 'show'])
        ->where('slug', '^(?!_)(?!site-page$|site-page/|api$|api/|storage$|storage/|up$|tenant-status$|sanctum$|sanctum/|build$|build/|tenancy$|tenancy/|login$|logout$|dashboard$)[A-Za-z0-9\-_]+(?:/[A-Za-z0-9\-_]+)*$')
        ->name('tenant.page');
});

Route::middleware([
    'web',
    InitializeTenancyByDomain::class,
    PreventAccessFromCentralDomains::class,
])->group(function () {
    Route::get('/tenant-status', function () {
        return response()->json([
            'tenant_id' => tenant('id'),
        ]);
    })->name('tenant.status');
});
