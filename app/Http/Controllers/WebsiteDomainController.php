<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreDomainRequest;
use App\Http\Requests\UpdateDomainRequest;
use App\Http\Requests\UpdateDomainStatusRequest;
use App\Models\Domain;
use App\Models\Website;
use App\Services\DomainVerificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class WebsiteDomainController extends Controller
{
    /**
     * Display a listing of domains for the website.
     */
    public function index(Website $website): View
    {
        Gate::authorize('viewAny', Domain::class);

        $domains = $website->domains()->orderByDesc('is_primary')->orderBy('domain')->get();

        return view('websites.domains.index', compact('website', 'domains'));
    }

    /**
     * Store a newly added domain for the website.
     */
    public function store(Website $website, StoreDomainRequest $request): RedirectResponse
    {
        Gate::authorize('create', Domain::class);

        $validated = $request->validated();
        $isPrimary = $request->boolean('is_primary');
        $protocol = $validated['protocol'] ?? Domain::PROTOCOL_HTTPS;

        DB::transaction(function () use ($website, $validated, $isPrimary, $protocol): void {
            if ($isPrimary) {
                Domain::where('tenant_id', $website->id)->update(['is_primary' => false]);
                $website->update(['domain' => $validated['domain']]);
            }

            // verified_at and ssl_enabled are strictly unverified initially
            $website->domains()->create([
                'domain' => $validated['domain'],
                'protocol' => $protocol,
                'is_primary' => $isPrimary,
                'status' => (int) ($validated['status'] ?? 1),
                'verified_at' => null,
                'ssl_enabled' => false,
            ]);
        });

        return redirect()
            ->route('websites.domains.index', $website)
            ->with('success', "Domain '{$validated['domain']}' registered. Run DNS verification when records are active.");
    }

    /**
     * Update an existing domain record.
     */
    public function update(Website $website, Domain $domain, UpdateDomainRequest $request): RedirectResponse
    {
        if ($domain->tenant_id !== $website->id) {
            abort(404);
        }

        Gate::authorize('update', $domain);

        $validated = $request->validated();
        $isPrimary = $request->boolean('is_primary');
        $domainNameChanged = ($domain->domain !== $validated['domain']);

        DB::transaction(function () use ($website, $domain, $validated, $isPrimary, $domainNameChanged): void {
            if ($isPrimary) {
                Domain::where('tenant_id', $website->id)
                    ->where('id', '!=', $domain->id)
                    ->update(['is_primary' => false]);

                $website->update(['domain' => $validated['domain']]);
            }

            $updateData = [
                'domain' => $validated['domain'],
                'protocol' => $validated['protocol'] ?? $domain->resolvedProtocol(),
                'is_primary' => $isPrimary,
                'status' => (int) ($validated['status'] ?? $domain->status),
            ];

            // If domain name changed, reset verification and SSL state
            if ($domainNameChanged) {
                $updateData['verified_at'] = null;
                $updateData['ssl_enabled'] = false;
            }

            $domain->update($updateData);
        });

        return redirect()
            ->route('websites.domains.index', $website)
            ->with('success', "Domain '{$domain->domain}' updated successfully.");
    }

    /**
     * Quickly activate or deactivate a domain.
     */
    public function updateStatus(
        Website $website,
        Domain $domain,
        UpdateDomainStatusRequest $request
    ): RedirectResponse {
        if ($domain->tenant_id !== $website->id) {
            abort(404);
        }

        Gate::authorize('update', $domain);

        $status = (int) $request->validated('status');
        $domain->update(['status' => $status]);

        $label = $status === 1 ? 'activated' : 'disabled';

        return redirect()
            ->route('websites.domains.index', $website)
            ->with('success', "Domain '{$domain->domain}' {$label} successfully.");
    }

    /**
     * Toggle or make this domain the primary domain.
     */
    public function makePrimary(Website $website, Domain $domain): RedirectResponse
    {
        if ($domain->tenant_id !== $website->id) {
            abort(404);
        }

        Gate::authorize('update', $domain);

        DB::transaction(function () use ($website, $domain): void {
            Domain::where('tenant_id', $website->id)->update(['is_primary' => false]);
            $domain->update(['is_primary' => true]);
            $website->update(['domain' => $domain->domain]);
        });

        return redirect()
            ->route('websites.domains.index', $website)
            ->with('success', "'{$domain->domain}' is now the primary domain for {$website->website_name}.");
    }

    /**
     * Trigger DNS and SSL verification check for domain.
     */
    public function verifyDnsSsl(
        Website $website,
        Domain $domain,
        Request $request,
        DomainVerificationService $verificationService
    ): RedirectResponse {
        if ($domain->tenant_id !== $website->id) {
            abort(404);
        }

        Gate::authorize('verify', $domain);

        $validated = $request->validate([
            'force_verify' => ['nullable', 'boolean'],
        ]);

        if ((bool) ($validated['force_verify'] ?? false)) {
            Gate::authorize('forceVerify', $domain);

            $domain->update([
                'verified_at' => now(),
                'ssl_enabled' => true,
            ]);

            return redirect()
                ->route('websites.domains.index', $website)
                ->with('success', "Domain '{$domain->domain}' manually verified.");
        }

        $result = $verificationService->verify($domain);

        if ($result['dns_verified']) {
            $domain->update([
                'verified_at' => now(),
                'ssl_enabled' => $result['ssl_enabled'],
            ]);

            return redirect()
                ->route('websites.domains.index', $website)
                ->with('success', $result['message']);
        }

        $domain->update([
            'verified_at' => null,
            'ssl_enabled' => false,
        ]);

        return redirect()
            ->route('websites.domains.index', $website)
            ->with('warning', $result['message']);
    }

    /**
     * Delete domain record from storage.
     */
    public function destroy(Website $website, Domain $domain): RedirectResponse
    {
        if ($domain->tenant_id !== $website->id) {
            abort(404);
        }

        Gate::authorize('delete', $domain);

        $name = $domain->domain;
        $wasPrimary = $domain->is_primary;

        $domain->delete();

        $message = "Domain '{$name}' removed.";
        if ($wasPrimary) {
            $message .= ' Warning: The primary domain was removed. Please assign a new primary domain.';
        }

        return redirect()
            ->route('websites.domains.index', $website)
            ->with('success', $message);
    }
}
