<?php

namespace App\Http\Controllers;

use App\Models\Page;
use App\Models\Website;
use App\Services\PageResolutionService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PageController extends Controller
{
    public function __construct(
        protected PageResolutionService $pageResolution
    ) {}

    /**
     * Display a listing of pages across websites.
     */
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));
        $websiteId = $request->query('website_id', '');

        $query = Page::query()->with(['website', 'template'])->withCount('sections');

        if ($search !== '') {
            $query->where(function ($builder) use ($search): void {
                $builder->where('title', 'like', "%{$search}%")
                    ->orWhere('slug', 'like', "%{$search}%");
            });
        }

        if ($websiteId !== '') {
            $query->where('website_id', (int) $websiteId);
        }

        $pages = $query->latest('id')
            ->paginate(12)
            ->withQueryString();

        $websites = Website::orderBy('website_name')->get();

        return view('pages.index', compact('pages', 'search', 'websiteId', 'websites'));
    }

    /**
     * Preview a published central page scoped by website context and authorization.
     */
    public function preview(Request $request, string $slug): View
    {
        $resolved = $this->pageResolution->resolveForAdminPreview($request, $slug);

        return view('tenant.page', $resolved);
    }
}
