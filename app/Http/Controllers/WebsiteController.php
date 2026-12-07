<?php

namespace App\Http\Controllers;

use App\Http\Requests\RetryWebsiteProvisioningRequest;
use App\Http\Requests\StoreWebsiteRequest;
use App\Http\Requests\UpdateWebsiteRequest;
use App\Http\Requests\UpdateWebsiteStatusRequest;
use App\Jobs\PublishWebsiteJob;
use App\Models\Customer;
use App\Models\Domain;
use App\Models\Page;
use App\Models\Template;
use App\Models\Theme;
use App\Models\Website;
use App\Models\WebsiteThemeSetting;
use App\Services\DatabaseDriverManager;
use App\Services\SyncTokenService;
use App\Services\TenantSyncOrchestrator;
use App\Services\WebsiteProvisioningService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class WebsiteController extends Controller
{
    /**
     * Display a listing of websites with server-side search, filters, and pagination.
     */
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Website::class);

        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', '');
        $provider = trim((string) $request->query('provider', ''));
        $customerId = trim((string) $request->query('customer_id', ''));
        $templateId = trim((string) $request->query('template_id', ''));
        $themeId = trim((string) $request->query('theme_id', ''));
        $template = trim((string) $request->query('template', ''));

        $query = Website::query()->with([
            'customer',
            'template',
            'primaryDomain',
            'themes',
            'themeSettings.theme',
            'databaseConnection',
        ]);

        if ($search !== '') {
            $query->where(function (Builder $builder) use ($search): void {
                $builder->where('website_name', 'like', "%{$search}%")
                    ->orWhere('domain', 'like', "%{$search}%")
                    ->orWhere('provider', 'like', "%{$search}%")
                    ->orWhereHas('customer', function (Builder $customerQuery) use ($search): void {
                        $customerQuery->where('name', 'like', "%{$search}%");
                    })
                    ->orWhereHas('template', function (Builder $templateQuery) use ($search): void {
                        $templateQuery->where('template_name', 'like', "%{$search}%");
                    })
                    ->orWhereHas('themes', function (Builder $themeQuery) use ($search): void {
                        $themeQuery->where('theme_name', 'like', "%{$search}%");
                    });
            });
        }

        if (in_array($status, ['0', '1'], true)) {
            $query->where('status', (int) $status);
        }

        if ($provider !== '') {
            $query->where('provider', $provider);
        }

        if ($customerId !== '' && ctype_digit($customerId)) {
            $query->where('customer_id', (int) $customerId);
        }

        if ($templateId !== '' && ctype_digit($templateId)) {
            $query->where('template_id', (int) $templateId);
        }

        if ($themeId !== '' && ctype_digit($themeId)) {
            $query->whereHas('themes', function (Builder $themeQuery) use ($themeId): void {
                $themeQuery->where('themes.id', (int) $themeId);
            });
        }

        if ($template !== '') {
            $query->where(function (Builder $builder) use ($template): void {
                $builder->whereHas('template', function (Builder $templateQuery) use ($template): void {
                    $templateQuery->where('template_name', $template);
                })->orWhereHas('themes', function (Builder $themeQuery) use ($template): void {
                    $themeQuery->where('theme_name', $template);
                });
            });
        }

        $websites = $query->latest('id')
            ->paginate(10)
            ->withQueryString();

        $providers = Website::query()
            ->select('provider')
            ->distinct()
            ->orderBy('provider')
            ->pluck('provider');

        $customers = Customer::orderBy('name')->get(['id', 'name']);
        $templates = Template::orderBy('template_name')->get(['id', 'template_name']);
        $themes = Theme::orderBy('theme_name')->get(['id', 'theme_name']);

        return view('websites.index', compact(
            'websites',
            'search',
            'status',
            'provider',
            'providers',
            'customerId',
            'customers',
            'templateId',
            'templates',
            'themeId',
            'themes',
            'template'
        ));
    }

    /**
     * Show the form for creating a new website.
     */
    public function create(Request $request): View
    {
        Gate::authorize('create', Website::class);

        $customers = Customer::orderBy('name')->get();
        $themes = Theme::where('status', 1)->orderBy('theme_name')->get();
        $templates = Template::where('status', 1)->orderBy('template_name')->get();
        $templatePages = Page::whereNull('website_id')
            ->where('is_template', true)
            ->with('sections')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
        $selectedCustomerId = $request->query('customer_id');

        return view('websites.create', compact(
            'customers',
            'themes',
            'templates',
            'templatePages',
            'selectedCustomerId'
        ));
    }

    /**
     * Store a newly created website in storage.
     */
    public function store(
        StoreWebsiteRequest $request,
        WebsiteProvisioningService $provisioningService
    ): RedirectResponse {
        Gate::authorize('create', Website::class);

        $data = $request->validated();
        $themeId = $data['theme_id'] ?? null;
        $protocol = $data['protocol'] ?? Domain::PROTOCOL_HTTPS;
        $data['status'] = isset($data['status']) ? (int) $data['status'] : 1;
        unset($data['theme_id'], $data['protocol']);

        $tenantDbMode = $data['tenant_db_mode'] ?? null;
        $driver = (string) ($data['driver'] ?? config('database.default', 'mysql'));
        $dbConfig = [
            'driver' => $driver,
            'host' => $data['db_host'] ?? config("database.connections.{$driver}.host", '127.0.0.1'),
            'port' => (int) ($data['db_port'] ?? config("database.connections.{$driver}.port", 3306)),
            'database' => $data['db_name'] ?? null,
            'username' => $data['db_username'] ?? config("database.connections.{$driver}.username", 'root'),
            'password' => $data['db_password'] ?? config("database.connections.{$driver}.password", ''),
        ];
        $runMigrations = (bool) ($data['run_migrations'] ?? true);

        $selectedPages = $data['selected_pages'] ?? null;
        unset($data['selected_pages']);

        unset(
            $data['tenant_db_mode'],
            $data['driver'],
            $data['db_host'],
            $data['db_port'],
            $data['db_name'],
            $data['db_username'],
            $data['db_password'],
            $data['run_migrations']
        );

        try {
            // Safely persist website, theme setting, primary domain, and template pages within a transaction
            $website = DB::transaction(function () use ($data, $themeId, $protocol, $selectedPages): Website {
                $website = Website::create($data);

                if ($themeId) {
                    WebsiteThemeSetting::create([
                        'website_id' => $website->id,
                        'theme_id' => (int) $themeId,
                        'setting_key' => 'active_theme',
                        'setting_value' => 'active',
                    ]);
                }

                Domain::firstOrCreate(
                    ['domain' => $website->domain],
                    [
                        'tenant_id' => $website->id,
                        'protocol' => $protocol,
                        'is_primary' => true,
                        'ssl_enabled' => false,
                        'status' => 1,
                    ]
                );

                if (! empty($selectedPages)) {
                    $templatePages = Page::whereNull('website_id')
                        ->where('is_template', true)
                        ->whereIn('slug', (array) $selectedPages)
                        ->with('sections')
                        ->get();

                    foreach ($templatePages as $tplPage) {
                        $newPage = $website->pages()->create([
                            'template_id' => $tplPage->template_id ?? $website->template_id,
                            'title' => $tplPage->title,
                            'slug' => $tplPage->slug,
                            'page_type' => $tplPage->page_type,
                            'is_homepage' => (bool) $tplPage->is_homepage,
                            'status' => 1,
                            'content' => $tplPage->content,
                            'meta_title' => $tplPage->meta_title,
                            'meta_description' => $tplPage->meta_description,
                            'canonical_url' => $tplPage->canonical_url,
                            'og_image' => $tplPage->og_image,
                        ]);

                        foreach ($tplPage->sections as $sec) {
                            $newPage->sections()->create([
                                'section_name' => $sec->section_name,
                                'section_type' => $sec->section_type,
                                'content' => $sec->content,
                                'sort_order' => $sec->sort_order,
                                'status' => $sec->status,
                            ]);
                        }
                    }
                }

                return $website;
            });
        } catch (Throwable $e) {
            Log::error('Failed to create website record', [
                'domain' => $data['domain'] ?? null,
                'error' => $e->getMessage(),
            ]);

            return redirect()
                ->back()
                ->withInput($request->except(['db_password', 'create_db_password', 'connect_db_password']))
                ->with('error', 'Unable to create website. Please verify your details and try again.');
        }

        if ($tenantDbMode) {
            try {
                if ($tenantDbMode === 'connect') {
                    $provisioningService->connectExistingDatabase($website, $dbConfig, $runMigrations);
                } else {
                    $provisioningService->provisionNewDatabase($website, $dbConfig);
                }

                return redirect()
                    ->route('websites.index')
                    ->with('success', "Website '{$website->website_name}' created and tenant database provisioned successfully.");
            } catch (Throwable $e) {
                Log::error('Website tenant provisioning failed on store', [
                    'website_id' => $website->id,
                    'error' => $e->getMessage(),
                ]);

                return redirect()
                    ->route('websites.show', $website)
                    ->with('warning', "Website '{$website->website_name}' was registered, but tenant database provisioning failed: {$e->getMessage()}. You can retry provisioning below.");
            }
        }

        return redirect()
            ->route('websites.index')
            ->with('success', "Website '{$website->website_name}' created successfully.");
    }

    /**
     * Display the specified website.
     */
    public function show(Website $website): View
    {
        Gate::authorize('view', $website);

        $website->load([
            'customer',
            'template',
            'primaryDomain',
            'domains',
            'pages',
            'themeSettings.theme',
            'themes',
            'settings',
            'metadata',
            'databaseConnection',
        ]);
        $allThemes = Theme::where('status', 1)->orderBy('theme_name')->get();
        $assignedTheme = $website->themeSettings->firstWhere('setting_key', 'active_theme')?->theme
            ?? $website->themes->first();

        return view('websites.show', compact('website', 'allThemes', 'assignedTheme'));
    }

    /**
     * Show the form for editing the specified website.
     */
    public function edit(Website $website): View
    {
        Gate::authorize('update', $website);

        $website->load('primaryDomain');
        $customers = Customer::orderBy('name')->get();
        $themes = Theme::where('status', 1)->orderBy('theme_name')->get();
        $templates = Template::where('status', 1)
            ->when($website->template_id, fn (Builder $q) => $q->orWhere('id', $website->template_id))
            ->orderBy('template_name')
            ->get();
        $currentThemeId = $website->themeSettings()->where('setting_key', 'active_theme')->value('theme_id')
            ?? $website->themeSettings()->first()?->theme_id;

        return view('websites.edit', compact('website', 'customers', 'themes', 'templates', 'currentThemeId'));
    }

    /**
     * Update the specified website in storage.
     */
    public function update(UpdateWebsiteRequest $request, Website $website): RedirectResponse
    {
        Gate::authorize('update', $website);

        $data = $request->validated();
        $hasThemeField = $request->has('theme_id');
        $themeId = $data['theme_id'] ?? null;
        $protocol = $data['protocol'] ?? null;

        if (array_key_exists('status', $data)) {
            $data['status'] = (int) $data['status'];
        }

        unset($data['theme_id'], $data['protocol']);

        try {
            DB::transaction(function () use ($website, $data, $hasThemeField, $themeId, $protocol): void {
                $website->update($data);

                if ($themeId) {
                    WebsiteThemeSetting::updateOrCreate(
                        ['website_id' => $website->id, 'setting_key' => 'active_theme'],
                        ['theme_id' => (int) $themeId, 'setting_value' => 'active']
                    );
                } elseif ($hasThemeField) {
                    $website->themeSettings()
                        ->where('setting_key', 'active_theme')
                        ->delete();
                }

                $this->syncPrimaryDomain($website, $website->domain, $protocol);
            });
        } catch (Throwable $e) {
            Log::error('Failed to update website record', [
                'website_id' => $website->id,
                'error' => $e->getMessage(),
            ]);

            return redirect()
                ->back()
                ->withInput()
                ->with('error', 'Unable to update website. Please verify your details and try again.');
        }

        return redirect()
            ->route('websites.show', $website)
            ->with('success', "Website '{$website->website_name}' updated successfully.");
    }

    /**
     * Quickly activate or deactivate a website without opening the full edit form.
     */
    public function updateStatus(UpdateWebsiteStatusRequest $request, Website $website): RedirectResponse
    {
        Gate::authorize('update', $website);

        $status = (int) $request->validated('status');

        try {
            $website->update(['status' => $status]);
        } catch (Throwable $e) {
            Log::error('Failed to update website status', [
                'website_id' => $website->id,
                'error' => $e->getMessage(),
            ]);

            return redirect()
                ->back(fallback: route('websites.index'))
                ->with('error', "Unable to update status for '{$website->website_name}'.");
        }

        $actionLabel = $status === 1 ? 'activated' : 'deactivated';

        return redirect()
            ->back(fallback: route('websites.index'))
            ->with('success', "Website '{$website->website_name}' {$actionLabel} successfully.");
    }

    /**
     * Synchronize the website's primary domain record without duplicating or resetting existing SSL status.
     */
    protected function syncPrimaryDomain(Website $website, string $domainName, ?string $protocol): void
    {
        $matchingDomain = Domain::where('tenant_id', $website->id)
            ->where('domain', $domainName)
            ->first();

        if ($matchingDomain) {
            if (! $matchingDomain->is_primary) {
                Domain::where('tenant_id', $website->id)
                    ->where('id', '!=', $matchingDomain->id)
                    ->update(['is_primary' => false]);
                $matchingDomain->is_primary = true;
            }

            if ($protocol !== null) {
                $matchingDomain->protocol = $protocol;
            }

            if ($matchingDomain->isDirty()) {
                $matchingDomain->save();
            }

            return;
        }

        $primaryDomain = Domain::where('tenant_id', $website->id)
            ->where('is_primary', true)
            ->first();

        if ($primaryDomain) {
            $primaryDomain->domain = $domainName;

            if ($protocol !== null) {
                $primaryDomain->protocol = $protocol;
            }

            $primaryDomain->save();

            return;
        }

        Domain::create([
            'tenant_id' => $website->id,
            'domain' => $domainName,
            'protocol' => $protocol ?? Domain::PROTOCOL_HTTPS,
            'is_primary' => true,
            'ssl_enabled' => false,
            'status' => 1,
        ]);
    }

    /**
     * Assign or update a theme configuration on the website.
     */
    public function assignTheme(Request $request, Website $website): RedirectResponse
    {
        Gate::authorize('update', $website);

        $validated = $request->validate([
            'theme_id' => ['required', 'integer', 'exists:themes,id'],
            'setting_key' => ['nullable', 'string', 'max:100'],
            'setting_value' => ['nullable', 'string', 'max:255'],
        ]);

        $theme = Theme::findOrFail($validated['theme_id']);

        WebsiteThemeSetting::updateOrCreate(
            ['website_id' => $website->id, 'setting_key' => $validated['setting_key'] ?? 'active_theme'],
            [
                'theme_id' => $theme->id,
                'setting_value' => $validated['setting_value'] ?? 'active',
            ]
        );

        return redirect()
            ->route('websites.show', $website)
            ->with('success', "Theme '{$theme->theme_name}' applied to website.");
    }

    /**
     * Remove the specified website and its associated storage directory safely.
     */
    public function destroy(Website $website): RedirectResponse
    {
        Gate::authorize('delete', $website);

        $websiteId = $website->id;
        $name = $website->website_name;

        try {
            DB::transaction(function () use ($website): void {
                $website->delete();
            });
        } catch (Throwable $e) {
            Log::error('Failed to delete website record', [
                'website_id' => $websiteId,
                'error' => $e->getMessage(),
            ]);

            return redirect()
                ->route('websites.index')
                ->with('error', "Unable to delete website '{$name}'. Please try again.");
        }

        $storageCleaned = $this->cleanupWebsiteMediaDirectory($websiteId);

        if (! $storageCleaned) {
            return redirect()
                ->route('websites.index')
                ->with('warning', "Website '{$name}' was deleted, but its media directory could not be completely removed from storage.");
        }

        return redirect()
            ->route('websites.index')
            ->with('success', "Website '{$name}' deleted successfully.");
    }

    /**
     * Safely remove the website-specific media directory from public storage.
     */
    protected function cleanupWebsiteMediaDirectory(int $websiteId): bool
    {
        $websiteDirectory = "websites/{$websiteId}";

        try {
            $disk = Storage::disk('public');

            if (! $disk->directoryExists($websiteDirectory)) {
                return true;
            }

            return $disk->deleteDirectory($websiteDirectory);
        } catch (Throwable $e) {
            Log::warning('Failed to clean up website media directory after deletion', [
                'website_id' => $websiteId,
                'directory' => $websiteDirectory,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Test database connection before saving.
     */
    public function testDatabaseConnection(
        Request $request,
        WebsiteProvisioningService $provisioningService
    ): JsonResponse {
        Gate::authorize('create', Website::class);

        $validated = $request->validate([
            'mode' => ['required', 'string', 'in:create,connect'],
            'driver' => ['nullable', 'string', Rule::in(DatabaseDriverManager::SUPPORTED_UI_DRIVERS)],
            'host' => ['nullable', 'string'],
            'port' => ['nullable', 'integer', 'between:1,65535'],
            'database' => ['nullable', 'string', 'max:64', 'regex:/^[a-zA-Z0-9_]+$/'],
            'username' => ['nullable', 'string'],
            'password' => ['nullable', 'string'],
        ]);

        $driver = (string) ($validated['driver'] ?? config('database.default', 'mysql'));
        $driverConfig = config("database.connections.{$driver}", []);

        $config = [
            'driver' => $driver,
            'host' => $validated['host'] ?? ($driverConfig['host'] ?? '127.0.0.1'),
            'port' => (int) ($validated['port'] ?? ($driverConfig['port'] ?? 3306)),
            'database' => $validated['database'] ?? null,
            'username' => $validated['username'] ?? ($driverConfig['username'] ?? 'root'),
            'password' => $validated['password'] ?? ($driverConfig['password'] ?? ''),
        ];

        $result = $provisioningService->testConnection($config, $validated['mode']);

        return response()->json($result, $result['success'] ? 200 : 422);
    }

    /**
     * Retry tenant database provisioning for a website.
     */
    public function retryProvisioning(
        RetryWebsiteProvisioningRequest $request,
        Website $website,
        WebsiteProvisioningService $provisioningService
    ): RedirectResponse {
        Gate::authorize('retryProvisioning', $website);

        $validated = $request->validated();

        try {
            $provisioningService->retryProvisioning($website, $validated);

            return redirect()
                ->back(fallback: route('websites.show', $website))
                ->with('success', "Tenant database for '{$website->website_name}' provisioned successfully.");
        } catch (Throwable $e) {
            return redirect()
                ->back(fallback: route('websites.show', $website))
                ->withInput($request->except(['db_password']))
                ->with('error', 'Tenant database provisioning failed: '.$e->getMessage());
        }
    }

    /**
     * One-click Publish / Sync All workflow synchronizing website data into its tenant database.
     */
    public function publishAndSync(
        Request $request,
        Website $website,
        TenantSyncOrchestrator $orchestrator
    ): RedirectResponse {
        Gate::authorize('update', $website);

        if ($request->boolean('async')) {
            $website->forceFill(['sync_status' => 'pending'])->save();
            PublishWebsiteJob::dispatch($website);

            return redirect()
                ->route('websites.show', $website)
                ->with('info', "Publish & Sync queued for '{$website->website_name}'.");
        }

        $result = $orchestrator->publishAll($website);

        if ($result['locked'] ?? false) {
            return redirect()
                ->route('websites.show', $website)
                ->with('warning', $result['message']);
        }

        if ($result['success']) {
            return redirect()
                ->route('websites.show', $website)
                ->with('success', $result['message'])
                ->with('sync_modules', $result['modules']);
        }

        return redirect()
            ->route('websites.show', $website)
            ->with('error', $result['message'])
            ->with('sync_modules', $result['modules']);
    }

    /**
     * Generate or rotate the Bearer authentication token for tenant-to-central sync requests.
     */
    public function rotateSyncToken(Website $website, SyncTokenService $tokenService): RedirectResponse
    {
        Gate::authorize('update', $website);

        $plainToken = $tokenService->generate($website);

        return redirect()
            ->route('websites.show', $website)
            ->with('success', 'Sync API token generated. Copy it now—it will not be shown again.')
            ->with('generated_sync_token', $plainToken);
    }

    /**
     * Revoke the active Bearer authentication token for a website.
     */
    public function revokeSyncToken(Website $website, SyncTokenService $tokenService): RedirectResponse
    {
        Gate::authorize('update', $website);

        $tokenService->revoke($website);

        return redirect()
            ->route('websites.show', $website)
            ->with('success', 'Sync API token revoked.');
    }
}
