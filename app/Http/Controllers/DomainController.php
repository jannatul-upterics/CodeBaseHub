<?php

namespace App\Http\Controllers;

use App\Models\Domain;
use App\Models\Website;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class DomainController extends Controller
{
    /**
     * Display a listing of all registered domains across websites.
     */
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Domain::class);

        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', '');
        $protocol = strtolower(trim((string) $request->query('protocol', '')));
        $active = (string) $request->query('active', '');

        $query = Domain::query()->with('website');

        if ($search !== '') {
            $query->where(function (Builder $builder) use ($search): void {
                $builder->where('domain', 'like', "%{$search}%")
                    ->orWhereHas('website', function (Builder $websiteQuery) use ($search): void {
                        $websiteQuery->where('website_name', 'like', "%{$search}%");
                    });
            });
        }

        if ($status === 'verified') {
            $query->whereNotNull('verified_at');
        } elseif ($status === 'unverified') {
            $query->whereNull('verified_at');
        }

        if (in_array($protocol, Domain::PROTOCOLS, true)) {
            $query->where('protocol', $protocol);
        }

        if (in_array($active, ['0', '1'], true)) {
            $query->where('status', (int) $active);
        }

        $domains = $query->latest('id')
            ->paginate(12)
            ->withQueryString();

        $websites = Website::orderBy('website_name')->get();

        return view('domains.index', compact('domains', 'search', 'status', 'protocol', 'active', 'websites'));
    }
}
