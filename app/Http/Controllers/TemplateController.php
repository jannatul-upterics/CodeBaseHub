<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTemplateRequest;
use App\Http\Requests\UpdateTemplateRequest;
use App\Models\Template;
use App\Models\Theme;
use App\Services\DomainResolutionService;
use App\Services\StyleResolverService;
use App\Services\TemplateBlueprintService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class TemplateController extends Controller
{
    public function __construct(
        protected TemplateBlueprintService $blueprintService,
        protected StyleResolverService $styleResolver
    ) {}

    /**
     * Display a listing of page and site layout templates.
     */
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));
        $status = $request->query('status', '');

        $query = Template::query()->withCount('activeWebsites');

        if ($search !== '') {
            $query->where(function ($builder) use ($search): void {
                $builder->where('template_name', 'like', "%{$search}%")
                    ->orWhere('slug', 'like', "%{$search}%")
                    ->orWhere('category', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        if ($status !== '') {
            $query->where('status', (int) $status);
        }

        $templates = $query->orderBy('template_name')
            ->paginate(12)
            ->withQueryString();

        return view('templates.index', compact('templates', 'search', 'status'));
    }

    /**
     * Show the form for creating a new template.
     */
    public function create(): View
    {
        $presets = $this->blueprintService->catalogPresets();
        $viewPaths = $this->blueprintService->availableViewPaths();

        return view('templates.create', compact('presets', 'viewPaths'));
    }

    /**
     * Store a newly created template in storage.
     */
    public function store(StoreTemplateRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $data['status'] = isset($data['status']) ? (int) $data['status'] : 1;

        $category = (string) ($data['category'] ?? '');
        if ($category === '') {
            $category = TemplateBlueprintService::DEFAULT_CATEGORY;
        }
        $data['category'] = $category;

        $presets = $this->blueprintService->catalogPresets();
        if (empty($data['view_path'])) {
            $data['view_path'] = $presets[$category]['view_path'] ?? 'templates.business.layout';
        }

        $data['image_path'] = $this->blueprintService->syncTemplateImage(
            $request->file('image'),
            false,
            null
        );

        $data['section_blueprint'] = $this->blueprintService->buildBlueprintForPersistence(
            hasBlueprintJson: $request->has('blueprint_json'),
            blueprintJson: $data['blueprint_json'] ?? null,
            blueprintArray: $data['section_blueprint'] ?? null,
            category: $category,
            existingBlueprint: null
        );

        unset($data['image'], $data['blueprint_json']);

        $template = Template::create($data);

        return redirect()
            ->route('templates.index')
            ->with('success', "Template '{$template->template_name}' created successfully.");
    }

    /**
     * Display the specified template details alongside live embedded preview and active website usage.
     */
    public function show(Request $request, Template $template): View
    {
        $template->loadCount(['activeWebsites', 'pages']);
        $themes = Theme::where('status', 1)->orderBy('theme_name')->get();
        $selectedThemeId = $request->query('theme_id', $themes->first()?->id);
        $resolvedViewPath = $this->blueprintService->resolveViewPath($template);
        $viewPathMissing = ! empty($template->view_path) && $template->view_path !== $resolvedViewPath;
        $previewSections = $this->blueprintService->resolvePreviewSections($template);

        return view('templates.show', compact(
            'template',
            'themes',
            'selectedThemeId',
            'resolvedViewPath',
            'viewPathMissing',
            'previewSections'
        ));
    }

    /**
     * Render the specified template's real Blade layout and section blueprint combined with a theme.
     */
    public function preview(Request $request, Template $template): View
    {
        $themeId = $request->query('theme_id');
        $theme = $themeId
            ? Theme::where('status', 1)->find($themeId)
            : Theme::where('status', 1)
                ->orderByRaw("CASE WHEN slug = 'modern' THEN 0 ELSE 1 END")
                ->first();

        $resolvedTheme = $this->styleResolver->resolveForTheme($theme);
        $resolvedViewPath = $this->blueprintService->resolveViewPath($template, $resolvedTheme);
        $normalizedSections = $this->blueprintService->resolvePreviewSections($template);
        $availableThemes = Theme::where('status', 1)->orderBy('theme_name')->get();

        $syntheticPage = (object) [
            'title' => $template->template_name,
            'page_type' => $this->blueprintService->detectCategory($template),
            'content' => null,
            'meta_title' => $template->template_name.' — Live Template Preview',
            'meta_description' => $template->description,
        ];

        return view('templates.preview', [
            'template' => $template,
            'resolvedTemplateView' => $resolvedViewPath,
            'resolvedTheme' => $resolvedTheme,
            'normalizedSections' => $normalizedSections,
            'page' => $syntheticPage,
            'availableThemes' => $availableThemes,
            'activeThemeModel' => $theme,
        ]);
    }

    /**
     * Show the form for editing the specified template.
     */
    public function edit(Template $template): View
    {
        $presets = $this->blueprintService->catalogPresets();
        $viewPaths = $this->blueprintService->availableViewPaths();

        return view('templates.edit', compact('template', 'presets', 'viewPaths'));
    }

    /**
     * Update the specified template in storage while preserving omitted blueprint/view_path/image values.
     */
    public function update(UpdateTemplateRequest $request, Template $template): RedirectResponse
    {
        $data = $request->validated();
        $data['status'] = isset($data['status']) ? (int) $data['status'] : 0;

        $category = ! empty($data['category'])
            ? (string) $data['category']
            : $this->blueprintService->detectCategory($template);
        $data['category'] = $category;

        if (! $request->filled('view_path')) {
            $data['view_path'] = $template->view_path;
        }

        $data['image_path'] = $this->blueprintService->syncTemplateImage(
            uploadedFile: $request->file('image'),
            removeImage: $request->boolean('remove_image'),
            existingImagePath: $template->image_path,
            templateId: $template->id
        );

        $data['section_blueprint'] = $this->blueprintService->buildBlueprintForPersistence(
            hasBlueprintJson: $request->has('blueprint_json'),
            blueprintJson: $data['blueprint_json'] ?? null,
            blueprintArray: $data['section_blueprint'] ?? null,
            category: $category,
            existingBlueprint: is_array($template->section_blueprint) ? $template->section_blueprint : null
        );

        unset($data['image'], $data['remove_image'], $data['blueprint_json']);

        $template->update($data);

        return redirect()
            ->route('templates.show', $template)
            ->with('success', "Template '{$template->template_name}' updated successfully.");
    }

    /**
     * Remove the specified template from storage unless active websites depend on it.
     */
    public function destroy(Template $template): RedirectResponse|JsonResponse
    {
        $name = $template->template_name;
        $blockedCount = 0;

        DB::transaction(function () use ($template, &$blockedCount): void {
            $blockedCount = $template->activeWebsites()->lockForUpdate()->count();

            if ($blockedCount > 0) {
                return;
            }

            $this->blueprintService->deleteStoredImageIfUnused($template->image_path, $template->id);
            $template->delete();
        });

        if ($blockedCount > 0) {
            $message = "Cannot delete template '{$name}' because it is currently assigned to {$blockedCount} active website(s).";

            if (request()->wantsJson()) {
                return response()->json(['success' => false, 'message' => $message], 422);
            }

            return redirect()
                ->route('templates.show', $template)
                ->with('error', $message);
        }

        return redirect()
            ->route('templates.index')
            ->with('success', "Template '{$name}' deleted successfully.");
    }

    /**
     * Return paginated pages strictly belonging to the selected template and scoped cleanly by website/tenant boundaries.
     */
    public function pages(Request $request, Template $template): JsonResponse
    {
        $websiteId = $request->query('website_id');
        $domainParam = $request->header('X-Website-Domain') ?: $request->query('domain');

        if ($domainParam) {
            $resolvedWebsite = app(DomainResolutionService::class)->resolveActiveWebsite((string) $domainParam);
            if (! $resolvedWebsite) {
                return response()->json([
                    'success' => false,
                    'message' => 'Website not found for the supplied domain.',
                ], 404);
            }
            $websiteId = $resolvedWebsite->id;
        }

        $query = $template->pages()
            ->with('website:id,website_name,domain');

        if ($websiteId !== null && $websiteId !== '') {
            $query->where('website_id', (int) $websiteId);
        } elseif ($request->boolean('blueprints_only') || ! Auth::check()) {
            $query->whereNull('website_id')->where('is_template', true);
        }

        $search = trim((string) $request->query('search', ''));
        if ($search !== '') {
            $query->where(function ($builder) use ($search): void {
                $builder->where('title', 'like', "%{$search}%")
                    ->orWhere('slug', 'like', "%{$search}%");
            });
        }

        if ($request->filled('status')) {
            $query->where('status', (int) $request->query('status'));
        }

        $perPage = max(1, min(50, (int) $request->query('per_page', 15)));
        $paginator = $query->orderBy('sort_order')
            ->orderBy('id')
            ->paginate($perPage);

        return response()->json([
            'success' => true,
            'template_id' => $template->id,
            'pages' => $paginator->items(),
            'pagination' => [
                'total' => $paginator->total(),
                'per_page' => $paginator->perPage(),
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }
}
