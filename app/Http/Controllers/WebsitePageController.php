<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePageRequest;
use App\Http\Requests\UpdatePageRequest;
use App\Models\Page;
use App\Models\Template;
use App\Models\Website;
use App\Services\PageResolutionService;
use App\Services\PageSyncService;
use App\Services\SectionRegistry;
use App\Services\TemplateBlueprintService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class WebsitePageController extends Controller
{
    /**
     * Display a listing of pages for the specified website.
     */
    public function index(Website $website, Request $request): View
    {
        $search = trim((string) $request->query('search', ''));
        $status = $request->query('status', '');

        $query = $website->pages()->withCount('sections');

        if ($search !== '') {
            $query->where(function ($builder) use ($search): void {
                $builder->where('title', 'like', "%{$search}%")
                    ->orWhere('slug', 'like', "%{$search}%")
                    ->orWhere('page_type', 'like', "%{$search}%");
            });
        }

        if ($status !== '') {
            $query->where('status', (int) $status);
        }

        $pages = $query->orderByDesc('is_homepage')
            ->orderBy('title')
            ->paginate(10)
            ->withQueryString();

        $totalPages = $website->pages()->count();
        $publishedPages = $website->pages()->where('status', 1)->count();
        $hasHomepage = $website->pages()->where('is_homepage', true)->exists();
        $trashedCount = $website->pages()->onlyTrashed()->count();

        return view('websites.pages.index', compact(
            'website',
            'pages',
            'search',
            'status',
            'totalPages',
            'publishedPages',
            'hasHomepage',
            'trashedCount'
        ));
    }

    /**
     * Display a listing of soft-deleted pages (Trash) for the specified website.
     */
    public function trash(Website $website, Request $request): View
    {
        $search = trim((string) $request->query('search', ''));

        $query = $website->pages()->onlyTrashed()->withCount('sections');

        if ($search !== '') {
            $query->where(function ($builder) use ($search): void {
                $builder->where('title', 'like', "%{$search}%")
                    ->orWhere('slug', 'like', "%{$search}%")
                    ->orWhere('page_type', 'like', "%{$search}%");
            });
        }

        $pages = $query->orderByDesc('deleted_at')
            ->paginate(10)
            ->withQueryString();

        $trashedCount = $website->pages()->onlyTrashed()->count();
        $activePagesCount = $website->pages()->count();

        return view('websites.pages.trash', compact(
            'website',
            'pages',
            'search',
            'trashedCount',
            'activePagesCount'
        ));
    }

    /**
     * Show the form for creating a new page for this website.
     */
    public function create(Website $website): View
    {
        $hasHomepage = $website->pages()->where('is_homepage', true)->exists();
        $templates = app(TemplateBlueprintService::class)->permittedTemplatesFor($website);
        $defaultTemplateId = $website->template_id;

        return view('websites.pages.create', compact('website', 'hasHomepage', 'templates', 'defaultTemplateId'));
    }

    /**
     * Store a newly created page in storage for this website.
     */
    public function store(Website $website, StorePageRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $isHomepage = (bool) ($request->boolean('is_homepage'));
        $templateId = ! empty($data['template_id']) ? (int) $data['template_id'] : $website->template_id;
        $initializeFromTemplate = $request->boolean('initialize_from_template');

        DB::transaction(function () use ($website, $data, $isHomepage, $templateId, $initializeFromTemplate, &$page): void {
            if ($isHomepage) {
                // Unmark existing homepage for this website
                Page::where('website_id', $website->id)
                    ->where('is_homepage', true)
                    ->update(['is_homepage' => false]);
            }

            $page = $website->pages()->create([
                'template_id' => $templateId,
                'title' => $data['title'],
                'slug' => $data['slug'],
                'page_type' => $data['page_type'],
                'is_homepage' => $isHomepage,
                'status' => (int) ($data['status'] ?? 1),
                'content' => $data['content'] ?? null,
                'meta_title' => $data['meta_title'] ?? null,
                'meta_description' => $data['meta_description'] ?? null,
            ]);

            if ($initializeFromTemplate && $templateId) {
                $template = Template::find($templateId);
                app(TemplateBlueprintService::class)->initializeSectionsForPage($page, $template);
            }

            if (! empty($data['meta_title']) || ! empty($data['meta_description'])) {
                $page->metadata()->create([
                    'website_id' => $website->id,
                    'meta_title' => $data['meta_title'] ?? null,
                    'meta_description' => $data['meta_description'] ?? null,
                ]);
            }
        });

        return redirect()
            ->route('websites.pages.show', [$website, $page])
            ->with('success', "Page '{$page->title}' created successfully.");
    }

    /**
     * Display the specified page and its sections.
     */
    public function show(Website $website, Page $page): View
    {
        // Guard against mismatched website/page
        if ($page->website_id !== $website->id) {
            abort(404);
        }

        $page->load(['sections', 'metadata', 'template']);
        $metadata = $page->metadata()->first();
        $sectionCatalog = app(SectionRegistry::class)->catalogForPage($page);

        return view('websites.pages.show', compact('website', 'page', 'metadata', 'sectionCatalog'));
    }

    /**
     * Show the form for editing the specified page.
     */
    public function edit(Website $website, Page $page): View
    {
        if ($page->website_id !== $website->id) {
            abort(404);
        }

        $currentHomepage = $website->pages()->where('is_homepage', true)->first();
        $templates = app(TemplateBlueprintService::class)->permittedTemplatesFor($website, $page);

        return view('websites.pages.edit', compact('website', 'page', 'currentHomepage', 'templates'));
    }

    /**
     * Render a website-scoped preview of a published page using its effective template and website theme.
     */
    public function preview(Website $website, Page $page): View
    {
        $resolved = app(PageResolutionService::class)->resolveForWebsitePreview($website, $page);

        return view('tenant.page', $resolved);
    }

    /**
     * Update the specified page in storage.
     */
    public function update(Website $website, Page $page, UpdatePageRequest $request): RedirectResponse
    {
        if ($page->website_id !== $website->id) {
            abort(404);
        }

        $data = $request->validated();
        $isHomepage = (bool) ($request->boolean('is_homepage'));
        $templateId = $request->has('template_id')
            ? (! empty($data['template_id']) ? (int) $data['template_id'] : null)
            : $page->template_id;

        DB::transaction(function () use ($website, $page, $data, $isHomepage, $templateId): void {
            if ($isHomepage && ! $page->is_homepage) {
                // Unmark any previous homepage
                Page::where('website_id', $website->id)
                    ->where('id', '!=', $page->id)
                    ->where('is_homepage', true)
                    ->update(['is_homepage' => false]);
            }

            $page->update([
                'template_id' => $templateId,
                'title' => $data['title'],
                'slug' => $data['slug'],
                'page_type' => $data['page_type'],
                'is_homepage' => $isHomepage,
                'status' => (int) ($data['status'] ?? 1),
                'content' => $data['content'] ?? null,
                'meta_title' => $data['meta_title'] ?? null,
                'meta_description' => $data['meta_description'] ?? null,
            ]);

            if (array_key_exists('meta_title', $data) || array_key_exists('meta_description', $data)) {
                $page->metadata()->updateOrCreate(
                    [
                        'website_id' => $website->id,
                        'page_id' => $page->id,
                    ],
                    [
                        'meta_title' => $data['meta_title'] ?? null,
                        'meta_description' => $data['meta_description'] ?? null,
                    ]
                );
            }
        });

        return redirect()
            ->route('websites.pages.show', [$website, $page])
            ->with('success', "Page '{$page->title}' updated successfully.");
    }

    /**
     * Soft delete the specified page.
     */
    public function destroy(Website $website, Page $page): RedirectResponse
    {
        if ($page->website_id !== $website->id) {
            abort(404);
        }

        $title = $page->title;
        $wasHomepage = $page->is_homepage;

        // Soft delete: relationships (sections, metadata) are preserved for later restoration
        $page->delete();

        $message = "Page '{$title}' moved to trash successfully.";
        if ($wasHomepage) {
            $message .= ' Note: You deleted the homepage. Please assign another page as homepage.';
        }

        return redirect()
            ->route('websites.pages.index', $website)
            ->with('success', $message);
    }

    /**
     * Restore the specified soft-deleted page.
     */
    public function restore(Website $website, int $id): RedirectResponse
    {
        $page = Page::onlyTrashed()
            ->where('website_id', $website->id)
            ->findOrFail($id);

        // Prevent duplicate pages during restoration:
        // Check if an active page with the same slug already exists for this website
        $slugConflict = Page::where('website_id', $website->id)
            ->where('slug', $page->slug)
            ->exists();

        if ($slugConflict) {
            return redirect()
                ->route('websites.pages.trash', $website)
                ->with('error', "Cannot restore page '{$page->title}' because an active page with slug '/{$page->slug}' already exists. Please rename or delete the existing page first.");
        }

        // Prevent multiple active homepages if another homepage was assigned while this page was in trash
        if ($page->is_homepage) {
            $activeHomepageExists = Page::where('website_id', $website->id)
                ->where('is_homepage', true)
                ->exists();

            if ($activeHomepageExists) {
                $page->is_homepage = false;
                $page->save();
            }
        }

        $page->restore();

        return redirect()
            ->route('websites.pages.trash', $website)
            ->with('success', "Page '{$page->title}' restored successfully.");
    }

    /**
     * Permanently remove the specified page and its associated records.
     */
    public function forceDelete(Website $website, int $id): RedirectResponse
    {
        $page = Page::onlyTrashed()
            ->where('website_id', $website->id)
            ->findOrFail($id);

        $title = $page->title;

        DB::transaction(function () use ($page, $website): void {
            // Delete permanently on tenant database
            app(PageSyncService::class)->forceDeletePageFromTenant($page, $website);

            // Permanently delete related sections and page-scoped metadata
            $page->sections()->delete();
            $page->metadata()->delete();
            $page->forceDelete();
        });

        return redirect()
            ->route('websites.pages.trash', $website)
            ->with('success', "Page '{$title}' permanently deleted.");
    }
}
