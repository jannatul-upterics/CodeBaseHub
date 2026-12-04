<?php

namespace App\Http\Controllers;

use App\Http\Requests\RotateWebsiteDatabaseCredentialsRequest;
use App\Http\Requests\UpdateWebsiteDatabaseRequest;
use App\Models\Website;
use App\Services\DatabaseDriverManager;
use App\Services\WebsiteProvisioningService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class WebsiteDatabaseController extends Controller
{
    /**
     * Display the Database workspace tab for the specified website.
     */
    public function index(Website $website, DatabaseDriverManager $driverManager): View
    {
        Gate::authorize('viewDatabase', $website);

        $website->load('databaseConnection');
        $connection = $website->databaseConnection;
        $drivers = $driverManager->uiDriverOptions();
        $provisioningError = $website->getProvisioningError();

        return view('websites.database.index', compact(
            'website',
            'connection',
            'drivers',
            'provisioningError'
        ));
    }

    /**
     * Safely test and update database credentials for the specified website.
     */
    public function update(
        Website $website,
        UpdateWebsiteDatabaseRequest $request,
        WebsiteProvisioningService $provisioningService
    ): RedirectResponse {
        Gate::authorize('updateDatabase', $website);

        $connection = $website->databaseConnection;
        if ($connection && (int) $connection->website_id !== (int) $website->id) {
            abort(404);
        }

        $result = $provisioningService->updateCredentials($website, $request->validated());

        return redirect()
            ->route('websites.database.index', $website)
            ->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    /**
     * Test the stored database connection independently without changing tenant state.
     */
    public function test(
        Website $website,
        WebsiteProvisioningService $provisioningService
    ): RedirectResponse {
        Gate::authorize('testDatabase', $website);

        $connection = $website->databaseConnection;
        if ($connection && (int) $connection->website_id !== (int) $website->id) {
            abort(404);
        }

        $result = $provisioningService->testStoredConnection($website);

        return redirect()
            ->route('websites.database.index', $website)
            ->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    /**
     * Rotate database credentials for the website's tenant database.
     */
    public function rotate(
        Website $website,
        RotateWebsiteDatabaseCredentialsRequest $request,
        WebsiteProvisioningService $provisioningService
    ): RedirectResponse {
        Gate::authorize('rotateDatabaseCredentials', $website);

        $connection = $website->databaseConnection;
        if ($connection && (int) $connection->website_id !== (int) $website->id) {
            abort(404);
        }

        $result = $provisioningService->rotateCredentials($website, $request->validated());

        return redirect()
            ->route('websites.database.index', $website)
            ->with($result['success'] ? 'success' : 'error', $result['message']);
    }
}
