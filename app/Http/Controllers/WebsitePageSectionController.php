<?php

namespace App\Http\Controllers;

use App\Http\Requests\SavePageSectionRequest;
use App\Models\Page;
use App\Models\PageSection;
use App\Models\Website;
use App\Services\PageSyncService;
use App\Services\SectionRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class WebsitePageSectionController extends Controller
{
    public function __construct(
        protected SectionRegistry $sectionRegistry
    ) {}

    /**
     * Store a newly created page section.
     */
    public function store(Website $website, Page $page, SavePageSectionRequest $request): RedirectResponse
    {
        $this->ensurePageBelongsToWebsite($website, $page);
        Gate::authorize('update', $website);

        $validated = $request->validated();
        $content = $this->resolveValidatedContent($request, $validated, null, $website);
        $maxSortOrder = (int) $page->sections()->max('sort_order');

        $page->sections()->create([
            'section_name' => $validated['section_name'],
            'section_type' => $validated['section_type'],
            'content' => $content,
            'sort_order' => $maxSortOrder + 1,
            'status' => (int) ($validated['status'] ?? 1),
        ]);

        return redirect()
            ->route('websites.pages.show', [$website, $page])
            ->with('success', "Section '{$validated['section_name']}' added successfully.");
    }

    /**
     * Update an existing page section.
     */
    public function update(Website $website, Page $page, PageSection $section, SavePageSectionRequest $request): RedirectResponse
    {
        $this->ensureSectionBelongsToPage($website, $page, $section);
        Gate::authorize('update', $website);

        $validated = $request->validated();
        $content = $this->resolveValidatedContent(
            $request,
            $validated,
            is_array($section->content) ? $section->content : null,
            $website
        );

        $section->update([
            'section_name' => $validated['section_name'],
            'section_type' => $validated['section_type'],
            'content' => $content,
            'status' => (int) ($validated['status'] ?? 1),
        ]);

        return redirect()
            ->route('websites.pages.show', [$website, $page])
            ->with('success', "Section '{$section->section_name}' updated successfully.");
    }

    /**
     * Duplicate an existing page section cleanly directly after its sort order.
     */
    public function duplicate(Website $website, Page $page, PageSection $section): RedirectResponse
    {
        $this->ensureSectionBelongsToPage($website, $page, $section);
        Gate::authorize('update', $website);

        DB::transaction(function () use ($page, $section): void {
            $insertOrder = (int) $section->sort_order + 1;

            PageSyncService::withoutSyncing(function () use ($page, $insertOrder): void {
                $page->sections()
                    ->where('sort_order', '>=', $insertOrder)
                    ->increment('sort_order');
            });

            $page->sections()->create([
                'section_name' => $section->section_name.' (Copy)',
                'section_type' => $section->section_type,
                'content' => is_array($section->content) ? $section->content : [],
                'sort_order' => $insertOrder,
                'status' => $section->status,
            ]);
        });

        app(PageSyncService::class)->syncPageToTenant($page->fresh(['sections', 'metadata']), $website);

        return redirect()
            ->route('websites.pages.show', [$website, $page])
            ->with('success', "Section '{$section->section_name}' duplicated.");
    }

    /**
     * Toggle section visibility between Active (1) and Hidden (0).
     */
    public function toggleStatus(Website $website, Page $page, PageSection $section): RedirectResponse
    {
        $this->ensureSectionBelongsToPage($website, $page, $section);
        Gate::authorize('update', $website);

        $nextStatus = (int) $section->status === 1 ? 0 : 1;
        $section->update(['status' => $nextStatus]);

        $label = $nextStatus === 1 ? 'enabled' : 'hidden';

        return redirect()
            ->route('websites.pages.show', [$website, $page])
            ->with('success', "Section '{$section->section_name}' {$label}.");
    }

    /**
     * Restore a section's content back to its registered SectionRegistry defaults.
     */
    public function restoreDefault(Website $website, Page $page, PageSection $section): RedirectResponse
    {
        $this->ensureSectionBelongsToPage($website, $page, $section);
        Gate::authorize('update', $website);

        $defaults = $this->sectionRegistry->defaultContent($section->section_type);
        $section->update(['content' => $defaults]);

        return redirect()
            ->route('websites.pages.show', [$website, $page])
            ->with('success', "Restored default content for '{$section->section_name}'.");
    }

    /**
     * Persist an explicit full ordering of sections atomically inside a transaction.
     */
    public function updateOrder(Website $website, Page $page, Request $request): RedirectResponse
    {
        $this->ensurePageBelongsToWebsite($website, $page);
        Gate::authorize('update', $website);

        $validated = $request->validate([
            'order' => ['required', 'array', 'min:1'],
            'order.*' => ['integer'],
        ]);

        $orderIds = array_values(array_unique(array_map('intval', $validated['order'])));
        $validIds = $page->sections()->whereIn('id', $orderIds)->pluck('id')->all();

        DB::transaction(function () use ($page, $orderIds, $validIds): void {
            PageSyncService::withoutSyncing(function () use ($page, $orderIds, $validIds): void {
                $position = 1;
                foreach ($orderIds as $id) {
                    if (in_array($id, $validIds, true)) {
                        $page->sections()->where('id', $id)->update(['sort_order' => $position++]);
                    }
                }
            });
        });

        app(PageSyncService::class)->syncPageToTenant($page->fresh(['sections', 'metadata']), $website);

        return redirect()
            ->route('websites.pages.show', [$website, $page])
            ->with('success', 'Section order saved.');
    }

    /**
     * Delete an existing page section.
     */
    public function destroy(Website $website, Page $page, PageSection $section): RedirectResponse
    {
        $this->ensureSectionBelongsToPage($website, $page, $section);
        Gate::authorize('update', $website);

        $name = $section->section_name;
        $section->delete();

        return redirect()
            ->route('websites.pages.show', [$website, $page])
            ->with('success', "Section '{$name}' deleted.");
    }

    /**
     * Reorder a single section up or down safely, normalizing duplicate sort orders first.
     */
    public function reorder(Website $website, Page $page, Request $request): RedirectResponse
    {
        $this->ensurePageBelongsToWebsite($website, $page);
        Gate::authorize('update', $website);

        $validated = $request->validate([
            'section_id' => ['required', 'integer', 'exists:page_sections,id'],
            'direction' => ['required', 'string', 'in:up,down'],
        ]);

        /** @var PageSection|null $currentSection */
        $currentSection = $page->sections()->find($validated['section_id']);
        if (! $currentSection) {
            abort(404);
        }

        $direction = $validated['direction'];

        DB::transaction(function () use ($page, $currentSection, $direction): void {
            PageSyncService::withoutSyncing(function () use ($page, $currentSection, $direction): void {
                // Normalize sequential sort orders cleanly so duplicate sort_orders never get stuck
                $ordered = $page->sections()->orderBy('sort_order')->orderBy('id')->get();
                foreach ($ordered as $idx => $item) {
                    $seq = $idx + 1;
                    if ((int) $item->sort_order !== $seq) {
                        $item->update(['sort_order' => $seq]);
                    }
                }

                $currentSection->refresh();

                $targetSection = $direction === 'up'
                    ? $page->sections()->where('sort_order', '<', $currentSection->sort_order)->orderByDesc('sort_order')->first()
                    : $page->sections()->where('sort_order', '>', $currentSection->sort_order)->orderBy('sort_order')->first();

                if ($targetSection) {
                    $currentOrder = (int) $currentSection->sort_order;
                    $targetOrder = (int) $targetSection->sort_order;

                    $currentSection->update(['sort_order' => $targetOrder]);
                    $targetSection->update(['sort_order' => $currentOrder]);
                }
            });
        });

        app(PageSyncService::class)->syncPageToTenant($page->fresh(['sections', 'metadata']), $website);

        return redirect()
            ->route('websites.pages.show', [$website, $page])
            ->with('success', 'Section order updated.');
    }

    /**
     * @param  array<string, mixed>  $validated
     * @param  array<string, mixed>|null  $existingContent
     * @return array<string, mixed>
     */
    protected function resolveValidatedContent(
        SavePageSectionRequest $request,
        array $validated,
        ?array $existingContent,
        Website $website
    ): array {
        $sectionType = (string) $validated['section_type'];

        if (($validated['content_format'] ?? 'fields') === 'json') {
            return $this->sectionRegistry->parseAndValidateJson(
                $sectionType,
                (string) ($validated['content_json'] ?? '{}')
            );
        }

        return $this->sectionRegistry->buildContentFromStructuredInput(
            sectionType: $sectionType,
            input: $request->except(['_token', '_method', 'logo_file', 'image_file', 'item_images']),
            existingContent: $existingContent,
            website: $website,
            uploadedFiles: [
                'logo_file' => $request->file('logo_file'),
                'image_file' => $request->file('image_file'),
                'item_images' => $request->file('item_images', []),
            ]
        );
    }

    protected function ensurePageBelongsToWebsite(Website $website, Page $page): void
    {
        if ((int) $page->website_id !== (int) $website->id) {
            abort(404);
        }
    }

    protected function ensureSectionBelongsToPage(Website $website, Page $page, PageSection $section): void
    {
        $this->ensurePageBelongsToWebsite($website, $page);

        if ((int) $section->page_id !== (int) $page->id) {
            abort(404);
        }
    }
}
