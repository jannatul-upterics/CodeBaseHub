<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateWebsiteThemeSettingsRequest;
use App\Models\Theme;
use App\Models\Website;
use App\Models\WebsiteThemeSetting;
use App\Services\StyleResolverService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class WebsiteThemeController extends Controller
{
    public function __construct(
        protected StyleResolverService $styleResolver
    ) {}

    /**
     * Display the theme & customization workspace for the website.
     */
    public function index(Website $website): View
    {
        Gate::authorize('view', $website);

        $allThemes = Theme::where('status', 1)->orderBy('theme_name')->get();

        $activeThemeSetting = $website->themeSettings()
            ->where('setting_key', 'active_theme')
            ->first();

        $activeTheme = $activeThemeSetting?->theme ?? $allThemes->first();

        $themeSettings = $website->themeSettings()
            ->with('theme')
            ->get();

        $mediaAssets = $website->media()
            ->where('file_type', 'image')
            ->latest('id')
            ->get();

        $defaultAppearance = $this->defaultAppearanceFor($website, $activeTheme);
        $resolvedTheme = $this->styleResolver->resolveForWebsite($website);
        $supportedFonts = $this->styleResolver->supportedFonts();

        return view('websites.theme.index', compact(
            'website',
            'allThemes',
            'activeTheme',
            'themeSettings',
            'mediaAssets',
            'defaultAppearance',
            'resolvedTheme',
            'supportedFonts'
        ));
    }

    /**
     * Set or switch the active theme for the website.
     */
    public function setActiveTheme(Website $website, Request $request): RedirectResponse
    {
        Gate::authorize('update', $website);

        $validated = $request->validate([
            'theme_id' => ['required', 'integer', 'exists:themes,id'],
        ]);

        $theme = Theme::findOrFail($validated['theme_id']);

        WebsiteThemeSetting::updateOrCreate(
            [
                'website_id' => $website->id,
                'setting_key' => 'active_theme',
            ],
            [
                'theme_id' => $theme->id,
                'setting_value' => 'active',
            ]
        );

        $this->styleResolver->clearWebsiteCache($website->id);

        return redirect()
            ->route('websites.theme.index', $website)
            ->with('success', "Active theme switched to '{$theme->theme_name}'.");
    }

    /**
     * Update website customization parameters across colors, typography, branding, buttons, layout, navbar, background, and CSS.
     */
    public function updateSettings(Website $website, UpdateWebsiteThemeSettingsRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $themeId = (int) $validated['theme_id'];

        $uploadSpecs = [
            'logo' => [
                'file_field' => 'logo_file',
                'remove_field' => 'remove_logo',
                'alt_text' => 'Website Theme Logo',
            ],
            'favicon' => [
                'file_field' => 'favicon_file',
                'remove_field' => 'remove_favicon',
                'alt_text' => 'Website Favicon',
            ],
            'background_image' => [
                'file_field' => 'background_image_file',
                'remove_field' => 'remove_background_image',
                'alt_text' => 'Website Background Image',
            ],
        ];

        $replacedOldAssets = [];

        foreach ($uploadSpecs as $settingKey => $spec) {
            $existingSetting = WebsiteThemeSetting::query()
                ->where('website_id', $website->id)
                ->where('theme_id', $themeId)
                ->where('setting_key', $settingKey)
                ->first();
            $existingValue = $existingSetting?->setting_value;

            if ($request->hasFile($spec['file_field'])) {
                $newStoredPath = $this->styleResolver->storeUploadedAsset(
                    $website,
                    $request->file($spec['file_field']),
                    $spec['alt_text']
                );
                $validated[$settingKey] = $newStoredPath;

                if ($existingValue && $existingValue !== $newStoredPath) {
                    $replacedOldAssets[] = ['value' => $existingValue, 'setting_id' => $existingSetting?->id];
                }
            } elseif ($request->boolean($spec['remove_field'])) {
                $validated[$settingKey] = '';
                if ($existingValue) {
                    $replacedOldAssets[] = ['value' => $existingValue, 'setting_id' => $existingSetting?->id];
                }
            } elseif (array_key_exists($settingKey, $validated) && $validated[$settingKey] === null) {
                // Preserve existing stored asset when no replacement was uploaded and path input was empty
                unset($validated[$settingKey]);
            }
        }

        // Keep font_family and body_font synchronized when one is supplied
        if (! empty($validated['body_font']) && ! array_key_exists('font_family', $validated)) {
            $validated['font_family'] = $validated['body_font'];
        } elseif (! empty($validated['font_family']) && ! array_key_exists('body_font', $validated)) {
            $validated['body_font'] = $validated['font_family'];
        }

        // Persist only keys explicitly submitted in this request so unrelated categories are preserved
        foreach (StyleResolverService::WEBSITE_SETTING_KEYS as $key) {
            if (array_key_exists($key, $validated)) {
                $value = $validated[$key];
                WebsiteThemeSetting::updateOrCreate(
                    [
                        'website_id' => $website->id,
                        'theme_id' => $themeId,
                        'setting_key' => $key,
                    ],
                    [
                        'setting_value' => $value !== null ? (string) $value : '',
                    ]
                );
            }
        }

        // Clean up replaced or removed files only after database settings point to the new values
        foreach ($replacedOldAssets as $oldAsset) {
            $this->styleResolver->deleteStoredAssetIfUnused($oldAsset['value'], $oldAsset['setting_id']);
        }

        $this->styleResolver->clearWebsiteCache($website->id);

        return redirect()
            ->route('websites.theme.index', $website)
            ->with('success', 'Theme configuration updated successfully.');
    }

    /**
     * Reset website theme settings to default values.
     */
    public function resetSettings(Website $website, Request $request): RedirectResponse
    {
        Gate::authorize('update', $website);

        $themeId = (int) ($request->input('theme_id') ?? $website->activeTheme()?->id ?? 1);
        $theme = Theme::find($themeId) ?? $website->activeTheme() ?? Theme::first();
        $resolvedThemeId = $theme ? $theme->id : $themeId;

        $assetValuesBeforeReset = WebsiteThemeSetting::query()
            ->where('website_id', $website->id)
            ->where('theme_id', $resolvedThemeId)
            ->whereIn('setting_key', ['logo', 'favicon', 'background_image'])
            ->get(['id', 'setting_value']);

        $defaultValues = $this->defaultAppearanceFor($website, $theme);

        foreach ($defaultValues as $key => $val) {
            WebsiteThemeSetting::updateOrCreate(
                [
                    'website_id' => $website->id,
                    'theme_id' => $resolvedThemeId,
                    'setting_key' => $key,
                ],
                [
                    'setting_value' => (string) $val,
                ]
            );
        }

        foreach ($assetValuesBeforeReset as $oldSetting) {
            $this->styleResolver->deleteStoredAssetIfUnused($oldSetting->setting_value, $oldSetting->id);
        }

        $this->styleResolver->clearWebsiteCache($website->id);

        return redirect()
            ->route('websites.theme.index', $website)
            ->with('success', 'Theme settings have been reset to default values.');
    }

    /**
     * Build default appearance settings for a website, merged with any theme defaults.
     *
     * @return array<string, string>
     */
    protected function defaultAppearanceFor(Website $website, ?Theme $theme = null): array
    {
        return $this->styleResolver->toLegacyDefaults($theme);
    }
}
