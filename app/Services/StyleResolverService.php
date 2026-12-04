<?php

namespace App\Services;

use App\Models\Theme;
use App\Models\Website;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;
use InvalidArgumentException;

class StyleResolverService
{
    public const THEME_TYPES = ['gothic', 'modern', 'elegant', 'minimal'];

    public const DEFAULT_THEME_TYPE = 'modern';

    /**
     * Return predefined design presets, color palettes, typography, and component defaults
     * for Gothic, Modern, Elegant, and Minimal themes.
     *
     * @return array<string, array<string, mixed>>
     */
    public function presets(): array
    {
        return [
            'gothic' => [
                'theme_name' => 'Gothic',
                'slug' => 'gothic',
                'description' => 'Dark and dramatic aesthetic with rich crimson & gold palettes, authoritative serif typography, ornate double borders, and architectural presence.',
                'version' => '1.0.0',
                'default_palette' => 'obsidian-crimson',
                'palettes' => [
                    'obsidian-crimson' => [
                        'label' => 'Obsidian Crimson',
                        'primary' => '#8b1e3f',
                        'secondary' => '#2b182e',
                        'accent' => '#c9a227',
                        'background' => '#100c14',
                        'surface' => '#1b1422',
                        'text' => '#f3ece2',
                        'muted' => '#b7aab9',
                        'border' => '#47304f',
                    ],
                    'cathedral-noir' => [
                        'label' => 'Cathedral Noir',
                        'primary' => '#6d28d9',
                        'secondary' => '#1e1b2e',
                        'accent' => '#d4af37',
                        'background' => '#0b0b10',
                        'surface' => '#161520',
                        'text' => '#ede9fe',
                        'muted' => '#a5a1bd',
                        'border' => '#383254',
                    ],
                    'midnight-velvet' => [
                        'label' => 'Midnight Velvet',
                        'primary' => '#9f1239',
                        'secondary' => '#261419',
                        'accent' => '#eab308',
                        'background' => '#130c0e',
                        'surface' => '#211418',
                        'text' => '#faf0e6',
                        'muted' => '#c0a6ac',
                        'border' => '#4e2934',
                    ],
                ],
                'typography' => [
                    'heading_font' => 'Cinzel',
                    'body_font' => 'Cormorant Garamond',
                    'heading_weight' => '700',
                    'letter_spacing' => '0.06em',
                ],
                'layout' => [
                    'container_width' => '1140px',
                    'section_spacing' => '4.5rem',
                    'layout_mode' => 'boxed',
                    'navbar_style' => 'sticky',
                ],
                'components' => [
                    'button_style' => 'square',
                    'button_radius' => '2px',
                    'card_radius' => '4px',
                    'border_style' => 'double',
                    'shadow' => '0 20px 50px rgba(0, 0, 0, 0.65)',
                ],
            ],
            'modern' => [
                'theme_name' => 'Modern',
                'slug' => 'modern',
                'description' => 'Contemporary digital design system with clean geometric sans-serif typography, balanced CSS grid rhythm, and crisp elevated components.',
                'version' => '1.0.0',
                'default_palette' => 'cobalt-slate',
                'palettes' => [
                    'cobalt-slate' => [
                        'label' => 'Cobalt Slate',
                        'primary' => '#2563eb',
                        'secondary' => '#1e293b',
                        'accent' => '#06b6d4',
                        'background' => '#f8fafc',
                        'surface' => '#ffffff',
                        'text' => '#0f172a',
                        'muted' => '#475569',
                        'border' => '#e2e8f0',
                    ],
                    'emerald-grid' => [
                        'label' => 'Emerald Grid',
                        'primary' => '#059669',
                        'secondary' => '#0f172a',
                        'accent' => '#0ea5e9',
                        'background' => '#f8fafc',
                        'surface' => '#ffffff',
                        'text' => '#0f172a',
                        'muted' => '#475569',
                        'border' => '#d1fae5',
                    ],
                    'indigo-pulse' => [
                        'label' => 'Indigo Pulse',
                        'primary' => '#4f46e5',
                        'secondary' => '#1e1b4b',
                        'accent' => '#ec4899',
                        'background' => '#f1f5f9',
                        'surface' => '#ffffff',
                        'text' => '#0f172a',
                        'muted' => '#475569',
                        'border' => '#e0e7ff',
                    ],
                ],
                'typography' => [
                    'heading_font' => 'Plus Jakarta Sans',
                    'body_font' => 'Inter',
                    'heading_weight' => '700',
                    'letter_spacing' => '-0.02em',
                ],
                'layout' => [
                    'container_width' => '1200px',
                    'section_spacing' => '4rem',
                    'layout_mode' => 'fluid',
                    'navbar_style' => 'sticky',
                ],
                'components' => [
                    'button_style' => 'rounded',
                    'button_radius' => '10px',
                    'card_radius' => '16px',
                    'border_style' => 'solid',
                    'shadow' => '0 10px 30px rgba(15, 23, 42, 0.08)',
                ],
            ],
            'elegant' => [
                'theme_name' => 'Elegant',
                'slug' => 'elegant',
                'description' => 'Refined editorial and luxury brand identity pairing expressive serif headings with tailored sans-serif copy, warm champagne surfaces, and graceful spacing.',
                'version' => '1.0.0',
                'default_palette' => 'champagne-ivory',
                'palettes' => [
                    'champagne-ivory' => [
                        'label' => 'Champagne Ivory',
                        'primary' => '#6b4f3b',
                        'secondary' => '#2c2520',
                        'accent' => '#b89352',
                        'background' => '#faf7f2',
                        'surface' => '#ffffff',
                        'text' => '#231f20',
                        'muted' => '#6d645c',
                        'border' => '#e6ddd0',
                    ],
                    'botanical-sage' => [
                        'label' => 'Botanical Sage',
                        'primary' => '#3f5e4d',
                        'secondary' => '#213027',
                        'accent' => '#c5a46d',
                        'background' => '#f6f7f4',
                        'surface' => '#ffffff',
                        'text' => '#1e2722',
                        'muted' => '#5c6a61',
                        'border' => '#dce2db',
                    ],
                    'espresso-silk' => [
                        'label' => 'Espresso Silk',
                        'primary' => '#4a3728',
                        'secondary' => '#1f1711',
                        'accent' => '#a67c52',
                        'background' => '#fdfbf7',
                        'surface' => '#f5efe6',
                        'text' => '#241c16',
                        'muted' => '#6b5b4e',
                        'border' => '#e5d8c8',
                    ],
                ],
                'typography' => [
                    'heading_font' => 'Playfair Display',
                    'body_font' => 'DM Sans',
                    'heading_weight' => '600',
                    'letter_spacing' => '0.01em',
                ],
                'layout' => [
                    'container_width' => '1120px',
                    'section_spacing' => '5rem',
                    'layout_mode' => 'boxed',
                    'navbar_style' => 'standard',
                ],
                'components' => [
                    'button_style' => 'pill',
                    'button_radius' => '9999px',
                    'card_radius' => '8px',
                    'border_style' => 'solid',
                    'shadow' => '0 12px 32px rgba(35, 31, 32, 0.06)',
                ],
            ],
            'minimal' => [
                'theme_name' => 'Minimal',
                'slug' => 'minimal',
                'description' => 'Lightweight content-first Swiss aesthetic featuring crisp monochrome contrast, clean 1px hairlines, restrained geometry, and high readability.',
                'version' => '1.0.0',
                'default_palette' => 'pure-monochrome',
                'palettes' => [
                    'pure-monochrome' => [
                        'label' => 'Pure Monochrome',
                        'primary' => '#111111',
                        'secondary' => '#333333',
                        'accent' => '#525252',
                        'background' => '#ffffff',
                        'surface' => '#fafafa',
                        'text' => '#111111',
                        'muted' => '#666666',
                        'border' => '#e5e5e5',
                    ],
                    'paper-and-ink' => [
                        'label' => 'Paper & Ink',
                        'primary' => '#1c1917',
                        'secondary' => '#44403c',
                        'accent' => '#78716c',
                        'background' => '#f9f9f8',
                        'surface' => '#ffffff',
                        'text' => '#1c1917',
                        'muted' => '#57534e',
                        'border' => '#e7e5e4',
                    ],
                    'cool-stone' => [
                        'label' => 'Cool Stone',
                        'primary' => '#18181b',
                        'secondary' => '#3f3f46',
                        'accent' => '#71717a',
                        'background' => '#ffffff',
                        'surface' => '#f4f4f5',
                        'text' => '#09090b',
                        'muted' => '#52525b',
                        'border' => '#e4e4e7',
                    ],
                ],
                'typography' => [
                    'heading_font' => 'DM Sans',
                    'body_font' => 'Inter',
                    'heading_weight' => '600',
                    'letter_spacing' => '-0.025em',
                ],
                'layout' => [
                    'container_width' => '960px',
                    'section_spacing' => '3.5rem',
                    'layout_mode' => 'narrow',
                    'navbar_style' => 'standard',
                ],
                'components' => [
                    'button_style' => 'square',
                    'button_radius' => '0px',
                    'card_radius' => '0px',
                    'border_style' => 'solid',
                    'shadow' => 'none',
                ],
            ],
        ];
    }

    /**
     * Build a structured default appearance payload for a preset theme type.
     *
     * @return array<string, mixed>
     */
    public function defaultStructuredAppearance(string $themeType, ?string $paletteKey = null): array
    {
        $type = in_array($themeType, self::THEME_TYPES, true) ? $themeType : self::DEFAULT_THEME_TYPE;
        $preset = $this->presets()[$type];
        $chosenPaletteKey = $paletteKey && isset($preset['palettes'][$paletteKey])
            ? $paletteKey
            : $preset['default_palette'];

        $palette = $preset['palettes'][$chosenPaletteKey];
        unset($palette['label']);

        return [
            'theme_type' => $type,
            'palette_key' => $chosenPaletteKey,
            'palette' => $palette,
            'typography' => $preset['typography'],
            'layout' => $preset['layout'],
            'components' => $preset['components'],
        ];
    }

    /**
     * Detect canonical theme type (gothic, modern, elegant, minimal) from Theme model metadata.
     */
    public function detectThemeType(?Theme $theme): string
    {
        if (! $theme) {
            return self::DEFAULT_THEME_TYPE;
        }

        $appearance = is_array($theme->appearance) ? $theme->appearance : [];
        $explicit = strtolower(trim((string) ($appearance['theme_type'] ?? '')));
        if (in_array($explicit, self::THEME_TYPES, true)) {
            return $explicit;
        }

        $haystack = strtolower(trim($theme->slug.' '.$theme->theme_name));
        foreach (self::THEME_TYPES as $type) {
            if (Str::contains($haystack, $type)) {
                return $type;
            }
        }

        if (Str::contains($haystack, ['minimalist', 'nordic', 'mono'])) {
            return 'minimal';
        }
        if (Str::contains($haystack, ['luxury', 'breeze', 'editorial', 'serif'])) {
            return 'elegant';
        }
        if (Str::contains($haystack, ['obsidian', 'dark', 'cathedral', 'noir'])) {
            return 'gothic';
        }

        return self::DEFAULT_THEME_TYPE;
    }

    /**
     * Validate and normalize appearance configuration submitted via JSON textarea or form array.
     *
     * @return array<string, mixed>
     *
     * @throws InvalidArgumentException
     */
    public function parseAndValidateAppearance(?string $rawJson, ?string $explicitThemeType = null): array
    {
        $decoded = [];

        if ($rawJson !== null && trim($rawJson) !== '') {
            $parsed = json_decode($rawJson, true);
            if (json_last_error() !== JSON_ERROR_NONE || ! is_array($parsed)) {
                throw new InvalidArgumentException('The appearance JSON must be a valid JSON object: '.json_last_error_msg());
            }
            $decoded = $parsed;
        }

        if ($explicitThemeType !== null && trim($explicitThemeType) !== '') {
            $normalizedType = strtolower(trim($explicitThemeType));
            if (! in_array($normalizedType, self::THEME_TYPES, true)) {
                throw new InvalidArgumentException('Selected theme type must be one of: '.implode(', ', self::THEME_TYPES).'.');
            }
            $decoded['theme_type'] = $normalizedType;
        }

        return $this->validateAppearanceArray($decoded);
    }

    /**
     * Validate an already-decoded appearance array against allowed keys, colors, sizes, and safe CSS rules.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws InvalidArgumentException
     */
    public function validateAppearanceArray(array $data): array
    {
        if (isset($data['theme_type'])) {
            $themeType = strtolower(trim((string) $data['theme_type']));
            if (! in_array($themeType, self::THEME_TYPES, true)) {
                throw new InvalidArgumentException('Invalid appearance theme_type. Allowed values: '.implode(', ', self::THEME_TYPES).'.');
            }
            $data['theme_type'] = $themeType;
        }

        $colorFields = ['primary', 'secondary', 'accent', 'background', 'surface', 'text', 'muted', 'border'];
        if (isset($data['palette'])) {
            if (! is_array($data['palette'])) {
                throw new InvalidArgumentException('Appearance palette must be an object of color tokens.');
            }
            foreach ($data['palette'] as $key => $value) {
                if (! in_array($key, $colorFields, true)) {
                    throw new InvalidArgumentException("Unsupported palette token '{$key}'.");
                }
                if (! $this->isValidHexColor((string) $value)) {
                    throw new InvalidArgumentException("Palette token '{$key}' must be a valid hex color (e.g. #2563eb).");
                }
            }
        }

        foreach (['primary_color', 'accent_color', 'background_color', 'text_color'] as $legacyColorKey) {
            if (isset($data[$legacyColorKey]) && (string) $data[$legacyColorKey] !== '') {
                if (! $this->isValidHexColor((string) $data[$legacyColorKey])) {
                    throw new InvalidArgumentException("Color token '{$legacyColorKey}' must be a valid hex color.");
                }
            }
        }

        if (isset($data['typography'])) {
            if (! is_array($data['typography'])) {
                throw new InvalidArgumentException('Appearance typography must be an object.');
            }
            foreach (['heading_font', 'body_font'] as $fontKey) {
                if (isset($data['typography'][$fontKey]) && ! $this->isSafeFontName((string) $data['typography'][$fontKey])) {
                    throw new InvalidArgumentException("Typography '{$fontKey}' contains invalid characters.");
                }
            }
        }

        if (isset($data['layout'])) {
            if (! is_array($data['layout'])) {
                throw new InvalidArgumentException('Appearance layout must be an object.');
            }
            if (isset($data['layout']['layout_mode']) && ! in_array($data['layout']['layout_mode'], ['boxed', 'fluid', 'narrow'], true)) {
                throw new InvalidArgumentException('Layout mode must be one of: boxed, fluid, narrow.');
            }
            if (isset($data['layout']['navbar_style']) && ! in_array($data['layout']['navbar_style'], ['standard', 'sticky', 'transparent'], true)) {
                throw new InvalidArgumentException('Navbar style must be one of: standard, sticky, transparent.');
            }
            foreach (['container_width', 'section_spacing'] as $sizeKey) {
                if (isset($data['layout'][$sizeKey]) && ! $this->isSafeCssLength((string) $data['layout'][$sizeKey])) {
                    throw new InvalidArgumentException("Layout '{$sizeKey}' must be a valid CSS length (e.g. 1200px or 4rem).");
                }
            }
        }

        if (isset($data['components'])) {
            if (! is_array($data['components'])) {
                throw new InvalidArgumentException('Appearance components must be an object.');
            }
            if (isset($data['components']['button_style']) && ! in_array($data['components']['button_style'], ['pill', 'rounded', 'square'], true)) {
                throw new InvalidArgumentException('Component button_style must be one of: pill, rounded, square.');
            }
            foreach (['button_radius', 'card_radius'] as $radiusKey) {
                if (isset($data['components'][$radiusKey]) && ! $this->isSafeCssLength((string) $data['components'][$radiusKey])) {
                    throw new InvalidArgumentException("Component '{$radiusKey}' must be a valid CSS length.");
                }
            }
        }

        if (isset($data['custom_css']) && ! $this->isSafeCustomCss((string) $data['custom_css'])) {
            throw new InvalidArgumentException('Custom CSS contains disallowed expressions, scripts, or @import directives.');
        }

        return $data;
    }

    /**
     * Validate appearance JSON/array/theme_type inputs on Form Requests without duplicating rules.
     */
    public function attachRequestValidationErrors(
        Validator $validator,
        mixed $rawJson,
        mixed $themeType,
        mixed $appearanceArray
    ): void {
        if ($rawJson !== null && trim((string) $rawJson) !== '') {
            try {
                $this->parseAndValidateAppearance(
                    (string) $rawJson,
                    $themeType !== null && trim((string) $themeType) !== '' ? (string) $themeType : null
                );
            } catch (InvalidArgumentException $e) {
                $validator->errors()->add('appearance_json', $e->getMessage());
            }
        }

        if (is_array($appearanceArray) && ! empty($appearanceArray)) {
            try {
                $this->validateAppearanceArray($appearanceArray);
            } catch (InvalidArgumentException $e) {
                $validator->errors()->add('appearance', $e->getMessage());
            }
        }
    }

    /**
     * Build the normalized appearance array to persist on Theme store/update,
     * preserving existing appearance when editing unrelated fields.
     *
     * @param  array<string, mixed>|null  $appearanceArray
     * @param  array<string, mixed>|null  $existingAppearance
     * @return array<string, mixed>|null
     */
    public function buildAppearanceForPersistence(
        bool $hasRawJson,
        ?string $rawJson,
        ?string $themeType,
        ?array $appearanceArray = null,
        ?array $existingAppearance = null
    ): ?array {
        $normalizedType = $themeType !== null && trim($themeType) !== '' ? strtolower(trim($themeType)) : null;

        if ($hasRawJson && $rawJson !== null && trim($rawJson) !== '') {
            $parsed = $this->parseAndValidateAppearance($rawJson, $normalizedType);
            $baseType = (string) ($parsed['theme_type'] ?? $normalizedType ?? self::DEFAULT_THEME_TYPE);
            $defaults = $this->defaultStructuredAppearance($baseType, $parsed['palette_key'] ?? null);

            return array_replace_recursive($defaults, $parsed);
        }

        if (is_array($appearanceArray) && ! empty($appearanceArray)) {
            $validated = $this->validateAppearanceArray($appearanceArray);
            if ($normalizedType !== null) {
                $validated['theme_type'] = $normalizedType;
            }
            $baseType = (string) ($validated['theme_type'] ?? $normalizedType ?? self::DEFAULT_THEME_TYPE);

            return array_replace_recursive(
                $this->defaultStructuredAppearance($baseType, $validated['palette_key'] ?? null),
                $validated
            );
        }

        if ($normalizedType !== null) {
            if (is_array($existingAppearance) && ! empty($existingAppearance) && ($existingAppearance['theme_type'] ?? null) === $normalizedType) {
                return $existingAppearance;
            }

            return $this->defaultStructuredAppearance($normalizedType);
        }

        return $existingAppearance;
    }

    /**
     * Resolve design system tokens, Blade layout, stylesheet, and overrides for a standalone Theme (e.g. preview).
     *
     * @return array<string, mixed>
     */
    public function resolveForTheme(?Theme $theme, ?string $paletteOverride = null): array
    {
        $themeType = $this->detectThemeType($theme);
        $preset = $this->presets()[$themeType];
        $rawAppearance = is_array($theme?->appearance) ? $theme->appearance : [];

        $paletteKey = (string) ($paletteOverride ?: ($rawAppearance['palette_key'] ?? $preset['default_palette']));
        if (! isset($preset['palettes'][$paletteKey])) {
            $paletteKey = $preset['default_palette'];
        }

        $palette = $preset['palettes'][$paletteKey];
        unset($palette['label']);

        // When previewing a different palette explicitly via ?palette=..., let that preset palette win over stored palette
        if ($paletteOverride === null && ! empty($rawAppearance['palette']) && is_array($rawAppearance['palette'])) {
            $palette = array_merge($palette, array_intersect_key($rawAppearance['palette'], $palette));
        }

        // Legacy flat appearance color support
        if ($paletteOverride === null) {
            if (! empty($rawAppearance['primary_color'])) {
                $palette['primary'] = (string) $rawAppearance['primary_color'];
            }
            if (! empty($rawAppearance['accent_color'])) {
                $palette['accent'] = (string) $rawAppearance['accent_color'];
            }
            if (! empty($rawAppearance['background_color'])) {
                $palette['background'] = (string) $rawAppearance['background_color'];
            }
            if (! empty($rawAppearance['text_color'])) {
                $palette['text'] = (string) $rawAppearance['text_color'];
            }
        }

        $typography = array_merge(
            $preset['typography'],
            is_array($rawAppearance['typography'] ?? null) ? $rawAppearance['typography'] : []
        );
        if (! empty($rawAppearance['font_family']) && empty($rawAppearance['typography']['body_font'])) {
            $typography['body_font'] = (string) $rawAppearance['font_family'];
        }

        $layout = array_merge(
            $preset['layout'],
            is_array($rawAppearance['layout'] ?? null) ? $rawAppearance['layout'] : []
        );
        if (! empty($rawAppearance['layout_mode'])) {
            $layout['layout_mode'] = (string) $rawAppearance['layout_mode'];
        }
        if (! empty($rawAppearance['navbar_style'])) {
            $layout['navbar_style'] = (string) $rawAppearance['navbar_style'];
        }

        $components = array_merge(
            $preset['components'],
            is_array($rawAppearance['components'] ?? null) ? $rawAppearance['components'] : []
        );
        if (! empty($rawAppearance['button_style'])) {
            $components['button_style'] = (string) $rawAppearance['button_style'];
            $components['button_radius'] = $this->radiusForButtonStyle($components['button_style'], $components['button_radius']);
        }

        $customCss = isset($rawAppearance['custom_css']) && $this->isSafeCustomCss((string) $rawAppearance['custom_css'])
            ? (string) $rawAppearance['custom_css']
            : '';

        return $this->compileResolvedPayload(
            theme: $theme,
            themeType: $themeType,
            paletteKey: $paletteKey,
            palettes: $preset['palettes'],
            palette: $palette,
            typography: $typography,
            layout: $layout,
            components: $components,
            logo: (string) ($rawAppearance['logo'] ?? ''),
            customCss: $customCss
        );
    }

    /**
     * Resolve design system tokens and active theme layout for a Website, applying isolated website overrides and caching.
     * Falls back cleanly to an active system theme or Modern preset when assigned theme is missing or inactive.
     *
     * @return array<string, mixed>
     */
    public function resolveForWebsite(?Website $website): array
    {
        if (! $website) {
            return $this->resolveForTheme(null);
        }

        $cacheKey = $this->websiteCacheKey($website->id);

        return Cache::remember($cacheKey, now()->addMinutes(10), function () use ($website): array {
            $theme = $this->resolveActiveThemeModel($website);
            $resolved = $this->resolveForTheme($theme);

            // Fetch isolated per-website theme overrides
            $settingsMap = $website->themeSettings()
                ->when($theme, function ($query) use ($theme): void {
                    $query->where(function ($inner) use ($theme): void {
                        $inner->where('theme_id', $theme->id)
                            ->orWhereNull('theme_id');
                    });
                })
                ->get()
                ->pluck('setting_value', 'setting_key')
                ->all();

            if (empty($settingsMap)) {
                return $resolved;
            }

            $palette = $resolved['palette'];
            $typography = $resolved['typography'];
            $layout = $resolved['layout'];
            $components = $resolved['components'];
            $logo = $resolved['logo'];
            $customCss = $resolved['custom_css'];

            if (! empty($settingsMap['primary_color']) && $this->isValidHexColor((string) $settingsMap['primary_color'])) {
                $palette['primary'] = (string) $settingsMap['primary_color'];
            }
            if (! empty($settingsMap['accent_color']) && $this->isValidHexColor((string) $settingsMap['accent_color'])) {
                $palette['accent'] = (string) $settingsMap['accent_color'];
            }
            if (! empty($settingsMap['background_color']) && $this->isValidHexColor((string) $settingsMap['background_color'])) {
                $palette['background'] = (string) $settingsMap['background_color'];
            }
            if (! empty($settingsMap['text_color']) && $this->isValidHexColor((string) $settingsMap['text_color'])) {
                $palette['text'] = (string) $settingsMap['text_color'];
            }
            if (! empty($settingsMap['font_family']) && $this->isSafeFontName((string) $settingsMap['font_family'])) {
                $typography['body_font'] = (string) $settingsMap['font_family'];
            }
            if (! empty($settingsMap['layout_mode']) && in_array($settingsMap['layout_mode'], ['boxed', 'fluid', 'narrow'], true)) {
                $layout['layout_mode'] = (string) $settingsMap['layout_mode'];
            }
            if (! empty($settingsMap['navbar_style']) && in_array($settingsMap['navbar_style'], ['standard', 'sticky', 'transparent'], true)) {
                $layout['navbar_style'] = (string) $settingsMap['navbar_style'];
            }
            if (! empty($settingsMap['button_style']) && in_array($settingsMap['button_style'], ['pill', 'rounded', 'square'], true)) {
                $components['button_style'] = (string) $settingsMap['button_style'];
                $components['button_radius'] = $this->radiusForButtonStyle($components['button_style'], $components['button_radius']);
            }
            if (! empty($settingsMap['logo'])) {
                $logo = (string) $settingsMap['logo'];
            }
            if (! empty($settingsMap['custom_css']) && $this->isSafeCustomCss((string) $settingsMap['custom_css'])) {
                $customCss = (string) $settingsMap['custom_css'];
            }

            return $this->compileResolvedPayload(
                theme: $theme,
                themeType: $resolved['theme_type'],
                paletteKey: $resolved['palette_key'],
                palettes: $resolved['palettes'],
                palette: $palette,
                typography: $typography,
                layout: $layout,
                components: $components,
                logo: $logo,
                customCss: $customCss
            );
        });
    }

    /**
     * Build flat legacy defaults expected by WebsiteThemeController and existing ThemeManagementTest.
     *
     * @return array<string, string>
     */
    public function toLegacyDefaults(?Theme $theme): array
    {
        $resolved = $this->resolveForTheme($theme);

        return [
            'primary_color' => (string) $resolved['palette']['primary'],
            'accent_color' => (string) $resolved['palette']['accent'],
            'background_color' => (string) $resolved['palette']['background'],
            'text_color' => (string) $resolved['palette']['text'],
            'font_family' => (string) $resolved['typography']['body_font'],
            'logo' => (string) $resolved['logo'],
            'button_style' => (string) $resolved['components']['button_style'],
            'layout_mode' => (string) $resolved['layout']['layout_mode'],
            'navbar_style' => (string) $resolved['layout']['navbar_style'],
            'custom_css' => (string) $resolved['custom_css'],
        ];
    }

    public function clearWebsiteCache(int $websiteId): void
    {
        Cache::forget($this->websiteCacheKey($websiteId));
    }

    public function clearThemeCache(Theme $theme): void
    {
        $websiteIds = $theme->websiteThemeSettings()
            ->pluck('website_id')
            ->unique();

        foreach ($websiteIds as $websiteId) {
            $this->clearWebsiteCache((int) $websiteId);
        }
    }

    protected function websiteCacheKey(int $websiteId): string
    {
        return "website_theme_resolved_{$websiteId}";
    }

    /**
     * Resolve an active Theme model for public rendering, falling back when missing or inactive.
     */
    protected function resolveActiveThemeModel(Website $website): ?Theme
    {
        $activeSetting = $website->themeSettings()
            ->where('setting_key', 'active_theme')
            ->with('theme')
            ->first();

        if ($activeSetting?->theme && (int) $activeSetting->theme->status === 1) {
            return $activeSetting->theme;
        }

        $attachedActive = $website->themes()->where('status', 1)->first();
        if ($attachedActive) {
            return $attachedActive;
        }

        return Theme::where('status', 1)
            ->orderByRaw("CASE WHEN slug = 'modern' THEN 0 ELSE 1 END")
            ->first();
    }

    /**
     * @param  array<string, array<string, string>>  $palettes
     * @param  array<string, string>  $palette
     * @param  array<string, string>  $typography
     * @param  array<string, string>  $layout
     * @param  array<string, string>  $components
     * @return array<string, mixed>
     */
    protected function compileResolvedPayload(
        ?Theme $theme,
        string $themeType,
        string $paletteKey,
        array $palettes,
        array $palette,
        array $typography,
        array $layout,
        array $components,
        string $logo,
        string $customCss
    ): array {
        $tokens = [
            '--cbh-theme-primary' => $palette['primary'],
            '--cbh-theme-secondary' => $palette['secondary'],
            '--cbh-theme-accent' => $palette['accent'],
            '--cbh-theme-bg' => $palette['background'],
            '--cbh-theme-surface' => $palette['surface'],
            '--cbh-theme-text' => $palette['text'],
            '--cbh-theme-muted' => $palette['muted'],
            '--cbh-theme-border' => $palette['border'],
            '--cbh-theme-font-heading' => $this->fontStackFor($typography['heading_font']),
            '--cbh-theme-font-body' => $this->fontStackFor($typography['body_font']),
            '--cbh-theme-heading-weight' => (string) ($typography['heading_weight'] ?? '700'),
            '--cbh-theme-letter-spacing' => (string) ($typography['letter_spacing'] ?? 'normal'),
            '--cbh-theme-container-width' => (string) ($layout['container_width'] ?? '1140px'),
            '--cbh-theme-section-spacing' => (string) ($layout['section_spacing'] ?? '4rem'),
            '--cbh-theme-btn-radius' => (string) ($components['button_radius'] ?? '8px'),
            '--cbh-theme-card-radius' => (string) ($components['card_radius'] ?? '12px'),
            '--cbh-theme-shadow' => (string) ($components['shadow'] ?? 'none'),
        ];

        $cssLines = [];
        foreach ($tokens as $var => $value) {
            $cssLines[] = "    {$var}: {$value};";
        }

        $inlineCss = ":root, [data-theme=\"{$themeType}\"] {\n".implode("\n", $cssLines)."\n}";
        if ($customCss !== '') {
            $inlineCss .= "\n".$customCss;
        }

        return [
            'theme_id' => $theme?->id,
            'theme_name' => $theme?->theme_name ?? ucfirst($themeType),
            'theme_slug' => $theme?->slug ?? $themeType,
            'theme_type' => $themeType,
            'layout_view' => "themes.{$themeType}.layout",
            'component_prefix' => "themes.{$themeType}.components",
            'stylesheet' => "css/themes/{$themeType}.css",
            'palette_key' => $paletteKey,
            'palettes' => $palettes,
            'palette' => $palette,
            'typography' => $typography,
            'layout' => $layout,
            'components' => $components,
            'tokens' => $tokens,
            'inline_css' => $inlineCss,
            'logo' => $logo,
            'custom_css' => $customCss,
        ];
    }

    public function fontStackFor(string $fontName): string
    {
        $map = [
            'Cinzel' => "'Cinzel', Georgia, 'Times New Roman', serif",
            'Playfair Display' => "'Playfair Display', Georgia, 'Times New Roman', serif",
            'Cormorant Garamond' => "'Cormorant Garamond', Georgia, serif",
            'Plus Jakarta Sans' => "'Plus Jakarta Sans', 'Instrument Sans', system-ui, -apple-system, sans-serif",
            'Inter' => "'Inter', system-ui, -apple-system, BlinkMacSystemFont, sans-serif",
            'DM Sans' => "'DM Sans', system-ui, -apple-system, sans-serif",
            'Instrument Sans' => "'Instrument Sans', system-ui, -apple-system, sans-serif",
            'Poppins' => "'Poppins', system-ui, sans-serif",
            'Roboto' => "'Roboto', system-ui, sans-serif",
            'Merriweather' => "'Merriweather', Georgia, serif",
            'JetBrains Mono' => "'JetBrains Mono', ui-monospace, SFMono-Regular, monospace",
        ];

        if (isset($map[$fontName])) {
            return $map[$fontName];
        }

        $cleaned = preg_replace('/[^a-zA-Z0-9 \-_]/', '', $fontName) ?: 'Inter';

        return "'{$cleaned}', system-ui, -apple-system, sans-serif";
    }

    protected function radiusForButtonStyle(string $style, string $default): string
    {
        return match ($style) {
            'pill' => '9999px',
            'rounded' => '10px',
            'square' => '2px',
            default => $default,
        };
    }

    public function isValidHexColor(string $value): bool
    {
        return preg_match('/^#([a-fA-F0-9]{3}){1,2}$/', trim($value)) === 1;
    }

    public function isSafeFontName(string $value): bool
    {
        $trimmed = trim($value);

        return $trimmed !== '' && strlen($trimmed) <= 80 && preg_match('/^[a-zA-Z0-9 \-,_]+$/', $trimmed) === 1;
    }

    public function isSafeCssLength(string $value): bool
    {
        return preg_match('/^\d+(\.\d+)?(px|rem|em|%|vw)$|^0$/', trim($value)) === 1;
    }

    public function isSafeCustomCss(string $value): bool
    {
        if (strlen($value) > 5000) {
            return false;
        }

        return preg_match('/(<\/?script|<\/?style|javascript:|vbscript:|expression\s*\(|@import|data:text\/html)/i', $value) !== 1;
    }
}
