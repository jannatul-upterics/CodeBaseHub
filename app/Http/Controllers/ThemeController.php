<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreThemeRequest;
use App\Http\Requests\UpdateThemeRequest;
use App\Models\Theme;
use App\Services\SectionRegistry;
use App\Services\StyleResolverService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ThemeController extends Controller
{
    /**
     * Display a listing of design themes.
     */
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));
        $status = $request->query('status', '');

        $query = Theme::query()->withCount('websites');

        if ($search !== '') {
            $query->where(function ($builder) use ($search): void {
                $builder->where('theme_name', 'like', "%{$search}%")
                    ->orWhere('slug', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        if ($status !== '') {
            $query->where('status', (int) $status);
        }

        $themes = $query->orderBy('theme_name')
            ->paginate(12)
            ->withQueryString();

        return view('themes.index', compact('themes', 'search', 'status'));
    }

    /**
     * Show the form for creating a new theme.
     */
    public function create(): View
    {
        return view('themes.create');
    }

    /**
     * Store a newly created theme in storage.
     */
    public function store(StoreThemeRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $data['status'] = isset($data['status']) ? (int) $data['status'] : 1;

        $styleResolver = app(StyleResolverService::class);
        $appearance = $styleResolver->buildAppearanceForPersistence(
            hasRawJson: $request->has('appearance_json'),
            rawJson: $data['appearance_json'] ?? null,
            themeType: $data['theme_type'] ?? null,
            appearanceArray: $data['appearance'] ?? null,
            existingAppearance: null
        );

        unset($data['appearance_json'], $data['theme_type']);
        if ($appearance !== null) {
            $data['appearance'] = $appearance;
        }

        $theme = Theme::create($data);

        return redirect()
            ->route('themes.index')
            ->with('success', "Theme '{$theme->theme_name}' created successfully.");
    }

    /**
     * Display the specified theme.
     */
    public function show(Theme $theme): View
    {
        $theme->load(['websites.primaryDomain', 'websiteThemeSettings']);

        return view('themes.show', compact('theme'));
    }

    /**
     * Show the form for editing the specified theme.
     */
    public function edit(Theme $theme): View
    {
        return view('themes.edit', compact('theme'));
    }

    /**
     * Update the specified theme in storage.
     */
    public function update(UpdateThemeRequest $request, Theme $theme): RedirectResponse
    {
        $data = $request->validated();
        $data['status'] = isset($data['status']) ? (int) $data['status'] : 0;

        $styleResolver = app(StyleResolverService::class);
        $appearance = $styleResolver->buildAppearanceForPersistence(
            hasRawJson: $request->has('appearance_json'),
            rawJson: $data['appearance_json'] ?? null,
            themeType: $data['theme_type'] ?? null,
            appearanceArray: $data['appearance'] ?? null,
            existingAppearance: is_array($theme->appearance) ? $theme->appearance : null
        );

        unset($data['appearance_json'], $data['theme_type']);
        $data['appearance'] = $appearance;

        $theme->update($data);
        $styleResolver->clearThemeCache($theme);

        return redirect()
            ->route('themes.show', $theme)
            ->with('success', "Theme '{$theme->theme_name}' updated successfully.");
    }

    /**
     * Render a live standalone preview of the specified theme using sample sections and selectable palettes.
     */
    public function preview(Request $request, Theme $theme): View
    {
        $styleResolver = app(StyleResolverService::class);
        $sectionRegistry = app(SectionRegistry::class);

        $paletteOverride = trim((string) $request->query('palette', ''));
        $resolvedTheme = $styleResolver->resolveForTheme($theme, $paletteOverride !== '' ? $paletteOverride : null);

        $sampleSections = $sectionRegistry->normalizeSections([
            [
                'section_name' => 'Signature Hero',
                'section_type' => 'hero',
                'sort_order' => 1,
                'content' => [
                    'eyebrow' => ucfirst($resolvedTheme['theme_type']).' Design System',
                    'heading' => $theme->theme_name.' Visual Experience',
                    'subheading' => $theme->description ?: 'Cohesive typography, structured spacing tokens, and isolated multi-tenant rendering.',
                    'body' => 'Every component adapts cleanly to the active theme layout without altering underlying template structures or page content.',
                    'button_text' => 'Explore Components',
                    'button_url' => '#sections',
                    'secondary_button_text' => 'Back to Details',
                    'secondary_button_url' => route('themes.show', $theme),
                ],
            ],
            [
                'section_name' => 'Design Tokens',
                'section_type' => 'features',
                'sort_order' => 2,
                'content' => [
                    'eyebrow' => 'Architecture',
                    'heading' => 'Theme Components & Structure',
                    'subheading' => 'Pre-built section blocks styled consistently via CSS custom properties.',
                    'items' => [
                        [
                            'badge' => 'Palette',
                            'title' => 'Color Harmony',
                            'description' => 'Primary '.$resolvedTheme['palette']['primary'].' paired with accent '.$resolvedTheme['palette']['accent'].'.',
                            'meta' => 'Surface: '.$resolvedTheme['palette']['surface'],
                        ],
                        [
                            'badge' => 'Typography',
                            'title' => 'Font Pairing',
                            'description' => ($resolvedTheme['typography']['heading_font'] ?? 'Sans').' headings paired with '.($resolvedTheme['typography']['body_font'] ?? 'Sans').' body.',
                            'meta' => 'Weight: '.($resolvedTheme['typography']['heading_weight'] ?? '700'),
                        ],
                        [
                            'badge' => 'Geometry',
                            'title' => 'Layout Rhythm',
                            'description' => 'Container width '.($resolvedTheme['layout']['container_width'] ?? '1140px').' with '.($resolvedTheme['components']['button_style'] ?? 'rounded').' buttons.',
                            'meta' => 'Navbar: '.($resolvedTheme['layout']['navbar_style'] ?? 'sticky'),
                        ],
                    ],
                ],
            ],
            [
                'section_name' => 'Call to Action',
                'section_type' => 'cta',
                'sort_order' => 3,
                'content' => [
                    'eyebrow' => 'Ready to Apply',
                    'heading' => 'Assign '.$theme->theme_name.' to Any Tenant Website',
                    'body' => 'Websites can apply this design system immediately and customize individual colors without cross-tenant interference.',
                    'button_text' => 'Configure on Website',
                    'button_url' => route('themes.show', $theme),
                ],
            ],
        ]);

        return view('themes.preview', compact('theme', 'resolvedTheme', 'sampleSections'));
    }

    /**
     * Remove the specified theme from storage with safe dependency handling.
     */
    public function destroy(Theme $theme): RedirectResponse
    {
        $websiteCount = $theme->websites()->count();
        if ($websiteCount > 0) {
            return redirect()
                ->route('themes.index')
                ->with('error', "Cannot delete theme '{$theme->theme_name}' because it is currently assigned to {$websiteCount} website(s). Please reassign those websites to another theme first.");
        }

        $name = $theme->theme_name;
        $theme->delete();

        return redirect()
            ->route('themes.index')
            ->with('success', "Theme '{$name}' deleted successfully.");
    }
}
