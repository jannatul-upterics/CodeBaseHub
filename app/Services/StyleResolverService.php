<?php

namespace App\Services;

use App\Models\Media;
use App\Models\Theme;
use App\Models\Website;
use App\Models\WebsiteThemeSetting;
use DOMDocument;
use DOMElement;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;
use InvalidArgumentException;

class StyleResolverService
{
    public const THEME_TYPES = ['gothic', 'modern', 'elegant', 'minimal'];

    public const DEFAULT_THEME_TYPE = 'modern';

    public const MAX_CUSTOM_CSS_LENGTH = 20000;

    /**
     * Controlled font registry mapped to CSS font stacks and optional Google Fonts query families.
     *
     * @var array<string, array{label: string, stack: string, google_family: ?string, category: string}>
     */
    public const SUPPORTED_FONTS = [
        'Inter' => [
            'label' => 'Inter',
            'stack' => "'Inter', system-ui, -apple-system, BlinkMacSystemFont, sans-serif",
            'google_family' => 'Inter:wght@300;400;500;600;700;800',
            'category' => 'sans-serif',
        ],
        'Plus Jakarta Sans' => [
            'label' => 'Plus Jakarta Sans',
            'stack' => "'Plus Jakarta Sans', 'Instrument Sans', system-ui, -apple-system, sans-serif",
            'google_family' => 'Plus+Jakarta+Sans:wght@400;500;600;700;800',
            'category' => 'sans-serif',
        ],
        'DM Sans' => [
            'label' => 'DM Sans',
            'stack' => "'DM Sans', system-ui, -apple-system, sans-serif",
            'google_family' => 'DM+Sans:wght@400;500;600;700',
            'category' => 'sans-serif',
        ],
        'Instrument Sans' => [
            'label' => 'Instrument Sans',
            'stack' => "'Instrument Sans', system-ui, -apple-system, sans-serif",
            'google_family' => 'Instrument+Sans:wght@400;500;600;700',
            'category' => 'sans-serif',
        ],
        'Poppins' => [
            'label' => 'Poppins',
            'stack' => "'Poppins', system-ui, -apple-system, sans-serif",
            'google_family' => 'Poppins:wght@300;400;500;600;700;800',
            'category' => 'sans-serif',
        ],
        'Roboto' => [
            'label' => 'Roboto',
            'stack' => "'Roboto', system-ui, -apple-system, sans-serif",
            'google_family' => 'Roboto:wght@300;400;500;700',
            'category' => 'sans-serif',
        ],
        'Open Sans' => [
            'label' => 'Open Sans',
            'stack' => "'Open Sans', system-ui, -apple-system, sans-serif",
            'google_family' => 'Open+Sans:wght@400;500;600;700',
            'category' => 'sans-serif',
        ],
        'Outfit' => [
            'label' => 'Outfit',
            'stack' => "'Outfit', system-ui, -apple-system, sans-serif",
            'google_family' => 'Outfit:wght@400;500;600;700;800',
            'category' => 'sans-serif',
        ],
        'Lato' => [
            'label' => 'Lato',
            'stack' => "'Lato', system-ui, -apple-system, sans-serif",
            'google_family' => 'Lato:wght@300;400;700;900',
            'category' => 'sans-serif',
        ],
        'Montserrat' => [
            'label' => 'Montserrat',
            'stack' => "'Montserrat', system-ui, -apple-system, sans-serif",
            'google_family' => 'Montserrat:wght@400;500;600;700;800',
            'category' => 'sans-serif',
        ],
        'Cinzel' => [
            'label' => 'Cinzel',
            'stack' => "'Cinzel', Georgia, 'Times New Roman', serif",
            'google_family' => 'Cinzel:wght@400;600;700;800',
            'category' => 'serif',
        ],
        'Playfair Display' => [
            'label' => 'Playfair Display',
            'stack' => "'Playfair Display', Georgia, 'Times New Roman', serif",
            'google_family' => 'Playfair+Display:ital,wght@0,400;0,600;0,700;1,400',
            'category' => 'serif',
        ],
        'Cormorant Garamond' => [
            'label' => 'Cormorant Garamond',
            'stack' => "'Cormorant Garamond', Georgia, serif",
            'google_family' => 'Cormorant+Garamond:ital,wght@0,400;0,600;0,700;1,400',
            'category' => 'serif',
        ],
        'Merriweather' => [
            'label' => 'Merriweather',
            'stack' => "'Merriweather', Georgia, serif",
            'google_family' => 'Merriweather:wght@400;700',
            'category' => 'serif',
        ],
        'Lora' => [
            'label' => 'Lora',
            'stack' => "'Lora', Georgia, serif",
            'google_family' => 'Lora:ital,wght@0,400;0,600;0,700;1,400',
            'category' => 'serif',
        ],
        'JetBrains Mono' => [
            'label' => 'JetBrains Mono',
            'stack' => "'JetBrains Mono', ui-monospace, SFMono-Regular, monospace",
            'google_family' => 'JetBrains+Mono:wght@400;500;600;700',
            'category' => 'monospace',
        ],
        'System Sans' => [
            'label' => 'System Sans (No External Load)',
            'stack' => "system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif",
            'google_family' => null,
            'category' => 'system',
        ],
        'System Serif' => [
            'label' => 'System Serif (No External Load)',
            'stack' => "Georgia, 'Times New Roman', Times, serif",
            'google_family' => null,
            'category' => 'system',
        ],
        'System Mono' => [
            'label' => 'System Monospace (No External Load)',
            'stack' => 'ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace',
            'google_family' => null,
            'category' => 'system',
        ],
    ];

    /**
     * All website-level customization keys persisted in website_theme_settings.
     *
     * @var list<string>
     */
    public const WEBSITE_SETTING_KEYS = [
        // Colors
        'primary_color',
        'secondary_color',
        'accent_color',
        'background_color',
        'surface_color',
        'text_color',
        'muted_color',
        'border_color',
        // Typography
        'heading_font',
        'body_font',
        'font_family',
        'base_font_size',
        'heading_font_size',
        'font_weight',
        'heading_weight',
        'line_height',
        'letter_spacing',
        'text_alignment',
        // Branding
        'logo',
        'favicon',
        // Buttons
        'button_style',
        'button_variant',
        'button_bg_color',
        'button_text_color',
        'button_border_color',
        'button_border_radius',
        'button_size',
        'button_padding',
        'button_font_weight',
        'button_hover_bg_color',
        'button_hover_text_color',
        // Layout
        'layout_mode',
        'container_width',
        'content_max_width',
        'section_spacing',
        'section_padding',
        'header_height',
        'content_alignment',
        'column_layout',
        'card_radius',
        'spacing_scale',
        // Navbar
        'navbar_style',
        'navbar_sticky',
        'navbar_position',
        'navbar_bg_color',
        'navbar_text_color',
        'navbar_link_color',
        'navbar_hover_color',
        'navbar_active_color',
        'navbar_height',
        'navbar_border_shadow',
        'logo_alignment',
        'nav_alignment',
        'mobile_menu_style',
        // Background image
        'background_image',
        'background_position',
        'background_size',
        'background_repeat',
        'background_attachment',
        'background_overlay_color',
        'background_overlay_opacity',
        // Custom CSS
        'custom_css',
    ];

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
                    'base_font_size' => '18px',
                    'heading_font_size' => '42px',
                    'font_weight' => '400',
                    'heading_weight' => '700',
                    'line_height' => '1.75',
                    'letter_spacing' => '0.06em',
                    'text_alignment' => 'left',
                ],
                'layout' => [
                    'container_width' => '1140px',
                    'content_max_width' => '1140px',
                    'section_spacing' => '4.5rem',
                    'section_padding' => '2.5rem',
                    'header_height' => '76px',
                    'content_alignment' => 'left',
                    'column_layout' => 'auto',
                    'layout_mode' => 'boxed',
                    'navbar_style' => 'sticky',
                    'spacing_scale' => 'relaxed',
                ],
                'components' => [
                    'button_style' => 'square',
                    'button_variant' => 'solid',
                    'button_radius' => '2px',
                    'button_size' => 'md',
                    'button_padding' => '0.85rem 2rem',
                    'button_font_weight' => '600',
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
                    'base_font_size' => '16px',
                    'heading_font_size' => '40px',
                    'font_weight' => '400',
                    'heading_weight' => '700',
                    'line_height' => '1.65',
                    'letter_spacing' => '-0.02em',
                    'text_alignment' => 'left',
                ],
                'layout' => [
                    'container_width' => '1200px',
                    'content_max_width' => '1200px',
                    'section_spacing' => '4rem',
                    'section_padding' => '2.5rem',
                    'header_height' => '72px',
                    'content_alignment' => 'left',
                    'column_layout' => 'auto',
                    'layout_mode' => 'fluid',
                    'navbar_style' => 'sticky',
                    'spacing_scale' => 'normal',
                ],
                'components' => [
                    'button_style' => 'rounded',
                    'button_variant' => 'solid',
                    'button_radius' => '10px',
                    'button_size' => 'md',
                    'button_padding' => '0.78rem 1.5rem',
                    'button_font_weight' => '600',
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
                    'base_font_size' => '16px',
                    'heading_font_size' => '44px',
                    'font_weight' => '400',
                    'heading_weight' => '600',
                    'line_height' => '1.75',
                    'letter_spacing' => '0.01em',
                    'text_alignment' => 'left',
                ],
                'layout' => [
                    'container_width' => '1120px',
                    'content_max_width' => '1120px',
                    'section_spacing' => '5rem',
                    'section_padding' => '3rem',
                    'header_height' => '78px',
                    'content_alignment' => 'left',
                    'column_layout' => 'auto',
                    'layout_mode' => 'boxed',
                    'navbar_style' => 'standard',
                    'spacing_scale' => 'relaxed',
                ],
                'components' => [
                    'button_style' => 'pill',
                    'button_variant' => 'solid',
                    'button_radius' => '9999px',
                    'button_size' => 'md',
                    'button_padding' => '0.85rem 2.2rem',
                    'button_font_weight' => '500',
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
                    'base_font_size' => '16px',
                    'heading_font_size' => '36px',
                    'font_weight' => '400',
                    'heading_weight' => '600',
                    'line_height' => '1.7',
                    'letter_spacing' => '-0.025em',
                    'text_alignment' => 'left',
                ],
                'layout' => [
                    'container_width' => '960px',
                    'content_max_width' => '960px',
                    'section_spacing' => '3.5rem',
                    'section_padding' => '2rem',
                    'header_height' => '68px',
                    'content_alignment' => 'left',
                    'column_layout' => 'auto',
                    'layout_mode' => 'narrow',
                    'navbar_style' => 'standard',
                    'spacing_scale' => 'compact',
                ],
                'components' => [
                    'button_style' => 'square',
                    'button_variant' => 'solid',
                    'button_radius' => '0px',
                    'button_size' => 'md',
                    'button_padding' => '0.7rem 1.45rem',
                    'button_font_weight' => '500',
                    'card_radius' => '0px',
                    'border_style' => 'solid',
                    'shadow' => 'none',
                ],
            ],
        ];
    }

    /**
     * Supported font dropdown options.
     *
     * @return array<string, string>
     */
    public function supportedFonts(): array
    {
        $options = [];
        foreach (self::SUPPORTED_FONTS as $name => $meta) {
            $options[$name] = $meta['label'];
        }

        return $options;
    }

    /**
     * Check whether a font name is in the controlled font list.
     */
    public function isSupportedFont(string $fontName): bool
    {
        return array_key_exists(trim($fontName), self::SUPPORTED_FONTS);
    }

    /**
     * Build a single deduplicated Google Fonts stylesheet URL for the requested font names.
     *
     * @param  list<string>  $fontNames
     */
    public function googleFontsUrl(array $fontNames): ?string
    {
        $families = [];

        foreach ($fontNames as $fontName) {
            $trimmed = trim($fontName);
            if ($trimmed === '' || ! isset(self::SUPPORTED_FONTS[$trimmed])) {
                continue;
            }

            $family = self::SUPPORTED_FONTS[$trimmed]['google_family'];
            if ($family !== null && ! in_array($family, $families, true)) {
                $families[] = $family;
            }
        }

        if (empty($families)) {
            return null;
        }

        $query = implode('&', array_map(static fn (string $family): string => 'family='.$family, $families));

        return "https://fonts.googleapis.com/css2?{$query}&display=swap";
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

        foreach (['primary_color', 'secondary_color', 'accent_color', 'background_color', 'surface_color', 'text_color', 'muted_color', 'border_color'] as $legacyColorKey) {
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
            foreach (['container_width', 'content_max_width', 'section_spacing', 'section_padding', 'header_height'] as $sizeKey) {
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
            if (isset($data['components']['button_variant']) && ! in_array($data['components']['button_variant'], ['solid', 'outline', 'ghost'], true)) {
                throw new InvalidArgumentException('Component button_variant must be one of: solid, outline, ghost.');
            }
            foreach (['button_radius', 'card_radius'] as $radiusKey) {
                if (isset($data['components'][$radiusKey]) && ! $this->isSafeCssLength((string) $data['components'][$radiusKey])) {
                    throw new InvalidArgumentException("Component '{$radiusKey}' must be a valid CSS length.");
                }
            }
        }

        if (isset($data['custom_css']) && ! $this->isSafeCustomCss((string) $data['custom_css'])) {
            throw new InvalidArgumentException('Custom CSS contains disallowed expressions, scripts, HTML tags, or @import directives.');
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

        if ($paletteOverride === null && ! empty($rawAppearance['palette']) && is_array($rawAppearance['palette'])) {
            $palette = array_merge($palette, array_intersect_key($rawAppearance['palette'], $palette));
        }

        if ($paletteOverride === null) {
            foreach ([
                'primary_color' => 'primary',
                'secondary_color' => 'secondary',
                'accent_color' => 'accent',
                'background_color' => 'background',
                'surface_color' => 'surface',
                'text_color' => 'text',
                'muted_color' => 'muted',
                'border_color' => 'border',
            ] as $flatKey => $paletteField) {
                if (! empty($rawAppearance[$flatKey]) && $this->isValidHexColor((string) $rawAppearance[$flatKey])) {
                    $palette[$paletteField] = (string) $rawAppearance[$flatKey];
                }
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

        $navbar = $this->defaultNavbarForLayout($layout);
        if (is_array($rawAppearance['navbar'] ?? null)) {
            $navbar = array_merge($navbar, $rawAppearance['navbar']);
        }

        $background = $this->defaultBackgroundConfig();
        if (is_array($rawAppearance['background'] ?? null)) {
            $background = array_merge($background, $rawAppearance['background']);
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
            navbar: $navbar,
            background: $background,
            logo: (string) ($rawAppearance['logo'] ?? ''),
            favicon: (string) ($rawAppearance['favicon'] ?? ''),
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

        $requestAttr = $this->requestAttributeKey($website->id);
        if ($this->hasHttpRequest() && request()->attributes->has($requestAttr)) {
            /** @var array<string, mixed> $memoized */
            $memoized = request()->attributes->get($requestAttr);

            return $memoized;
        }

        $cacheKey = $this->websiteCacheKey($website->id);

        /** @var array<string, mixed> $resolvedPayload */
        $resolvedPayload = Cache::remember($cacheKey, now()->addMinutes(10), function () use ($website): array {
            $theme = $this->resolveActiveThemeModel($website);
            $resolved = $this->resolveForTheme($theme);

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
            $navbar = $resolved['navbar'];
            $background = $resolved['background'];
            $logo = $resolved['logo'];
            $favicon = $resolved['favicon'];
            $customCss = $resolved['custom_css'];

            // 1. Colors
            foreach ([
                'primary_color' => 'primary',
                'secondary_color' => 'secondary',
                'accent_color' => 'accent',
                'background_color' => 'background',
                'surface_color' => 'surface',
                'text_color' => 'text',
                'muted_color' => 'muted',
                'border_color' => 'border',
            ] as $settingKey => $paletteKey) {
                if (! empty($settingsMap[$settingKey]) && $this->isValidHexColor((string) $settingsMap[$settingKey])) {
                    $palette[$paletteKey] = (string) $settingsMap[$settingKey];
                }
            }

            // 2. Typography
            if (! empty($settingsMap['heading_font']) && $this->isSafeFontName((string) $settingsMap['heading_font'])) {
                $typography['heading_font'] = (string) $settingsMap['heading_font'];
            }
            if (! empty($settingsMap['body_font']) && $this->isSafeFontName((string) $settingsMap['body_font'])) {
                $typography['body_font'] = (string) $settingsMap['body_font'];
            } elseif (! empty($settingsMap['font_family']) && $this->isSafeFontName((string) $settingsMap['font_family'])) {
                $typography['body_font'] = (string) $settingsMap['font_family'];
            }
            if (! empty($settingsMap['base_font_size']) && $this->isSafeCssLength((string) $settingsMap['base_font_size'])) {
                $typography['base_font_size'] = (string) $settingsMap['base_font_size'];
            }
            if (! empty($settingsMap['heading_font_size']) && $this->isSafeCssLength((string) $settingsMap['heading_font_size'])) {
                $typography['heading_font_size'] = (string) $settingsMap['heading_font_size'];
            }
            if (! empty($settingsMap['font_weight']) && in_array((string) $settingsMap['font_weight'], ['300', '400', '500', '600', '700', '800'], true)) {
                $typography['font_weight'] = (string) $settingsMap['font_weight'];
            }
            if (! empty($settingsMap['heading_weight']) && in_array((string) $settingsMap['heading_weight'], ['400', '500', '600', '700', '800', '900'], true)) {
                $typography['heading_weight'] = (string) $settingsMap['heading_weight'];
            }
            if (! empty($settingsMap['line_height']) && $this->isSafeNumericInRange((string) $settingsMap['line_height'], 1.0, 2.5)) {
                $typography['line_height'] = (string) $settingsMap['line_height'];
            }
            if (array_key_exists('letter_spacing', $settingsMap) && $settingsMap['letter_spacing'] !== '' && $this->isSafeLetterSpacing((string) $settingsMap['letter_spacing'])) {
                $typography['letter_spacing'] = (string) $settingsMap['letter_spacing'];
            }
            if (! empty($settingsMap['text_alignment']) && in_array((string) $settingsMap['text_alignment'], ['left', 'center', 'right', 'justify'], true)) {
                $typography['text_alignment'] = (string) $settingsMap['text_alignment'];
            }

            // 3. Branding (Logo & Favicon)
            if (array_key_exists('logo', $settingsMap)) {
                $logo = trim((string) $settingsMap['logo']);
            }
            if (array_key_exists('favicon', $settingsMap)) {
                $favicon = trim((string) $settingsMap['favicon']);
            }

            // 4. Button Styles
            if (! empty($settingsMap['button_style']) && in_array($settingsMap['button_style'], ['pill', 'rounded', 'square'], true)) {
                $components['button_style'] = (string) $settingsMap['button_style'];
                $components['button_radius'] = $this->radiusForButtonStyle($components['button_style'], $components['button_radius']);
            }
            if (! empty($settingsMap['button_variant']) && in_array($settingsMap['button_variant'], ['solid', 'outline', 'ghost'], true)) {
                $components['button_variant'] = (string) $settingsMap['button_variant'];
            }
            if (! empty($settingsMap['button_border_radius']) && $this->isSafeCssLength((string) $settingsMap['button_border_radius'])) {
                $components['button_radius'] = (string) $settingsMap['button_border_radius'];
            }
            if (! empty($settingsMap['button_size']) && in_array($settingsMap['button_size'], ['sm', 'md', 'lg'], true)) {
                $components['button_size'] = (string) $settingsMap['button_size'];
                $components['button_padding'] = $this->paddingForButtonSize($components['button_size']);
            }
            if (! empty($settingsMap['button_padding']) && $this->isSafeCssPadding((string) $settingsMap['button_padding'])) {
                $components['button_padding'] = (string) $settingsMap['button_padding'];
            }
            if (! empty($settingsMap['button_font_weight']) && in_array((string) $settingsMap['button_font_weight'], ['400', '500', '600', '700', '800'], true)) {
                $components['button_font_weight'] = (string) $settingsMap['button_font_weight'];
            }
            foreach ([
                'button_bg_color' => 'button_bg_color',
                'button_text_color' => 'button_text_color',
                'button_border_color' => 'button_border_color',
                'button_hover_bg_color' => 'button_hover_bg_color',
                'button_hover_text_color' => 'button_hover_text_color',
            ] as $settingKey => $compKey) {
                if (! empty($settingsMap[$settingKey]) && $this->isValidHexColor((string) $settingsMap[$settingKey])) {
                    $components[$compKey] = (string) $settingsMap[$settingKey];
                }
            }

            // 5. Layout Configuration
            if (! empty($settingsMap['layout_mode']) && in_array($settingsMap['layout_mode'], ['boxed', 'fluid', 'narrow'], true)) {
                $layout['layout_mode'] = (string) $settingsMap['layout_mode'];
            }
            foreach (['container_width', 'content_max_width', 'section_spacing', 'section_padding', 'header_height'] as $lengthKey) {
                if (! empty($settingsMap[$lengthKey]) && $this->isSafeCssLength((string) $settingsMap[$lengthKey])) {
                    $layout[$lengthKey] = (string) $settingsMap[$lengthKey];
                }
            }
            if (! empty($settingsMap['content_alignment']) && in_array($settingsMap['content_alignment'], ['left', 'center', 'right'], true)) {
                $layout['content_alignment'] = (string) $settingsMap['content_alignment'];
            }
            if (! empty($settingsMap['column_layout']) && in_array((string) $settingsMap['column_layout'], ['auto', '1', '2', '3', '4'], true)) {
                $layout['column_layout'] = (string) $settingsMap['column_layout'];
            }
            if (! empty($settingsMap['card_radius']) && $this->isSafeCssLength((string) $settingsMap['card_radius'])) {
                $components['card_radius'] = (string) $settingsMap['card_radius'];
            }
            if (! empty($settingsMap['spacing_scale']) && in_array($settingsMap['spacing_scale'], ['compact', 'normal', 'relaxed', 'spacious'], true)) {
                $layout['spacing_scale'] = (string) $settingsMap['spacing_scale'];
            }

            // 6. Navbar Customization
            if (! empty($settingsMap['navbar_style']) && in_array($settingsMap['navbar_style'], ['standard', 'sticky', 'transparent'], true)) {
                $layout['navbar_style'] = (string) $settingsMap['navbar_style'];
                $navbar['style'] = (string) $settingsMap['navbar_style'];
                $navbar['sticky'] = $navbar['style'] === 'sticky';
                $navbar['position'] = $navbar['sticky'] ? 'sticky' : 'static';
            }
            if (array_key_exists('navbar_sticky', $settingsMap) && $settingsMap['navbar_sticky'] !== '') {
                $navbar['sticky'] = filter_var($settingsMap['navbar_sticky'], FILTER_VALIDATE_BOOLEAN);
                $navbar['position'] = $navbar['sticky'] ? 'sticky' : ($navbar['position'] === 'sticky' ? 'static' : $navbar['position']);
            }
            if (! empty($settingsMap['navbar_position']) && in_array($settingsMap['navbar_position'], ['static', 'sticky', 'fixed', 'relative'], true)) {
                $navbar['position'] = (string) $settingsMap['navbar_position'];
                $navbar['sticky'] = in_array($navbar['position'], ['sticky', 'fixed'], true);
            }
            foreach ([
                'navbar_bg_color' => 'background_color',
                'navbar_text_color' => 'text_color',
                'navbar_link_color' => 'link_color',
                'navbar_hover_color' => 'hover_color',
                'navbar_active_color' => 'active_color',
            ] as $settingKey => $navKey) {
                if (! empty($settingsMap[$settingKey]) && $this->isValidHexColor((string) $settingsMap[$settingKey])) {
                    $navbar[$navKey] = (string) $settingsMap[$settingKey];
                }
            }
            if (! empty($settingsMap['navbar_height']) && $this->isSafeCssLength((string) $settingsMap['navbar_height'])) {
                $navbar['height'] = (string) $settingsMap['navbar_height'];
            }
            if (! empty($settingsMap['navbar_border_shadow']) && in_array($settingsMap['navbar_border_shadow'], ['none', 'border', 'shadow', 'both'], true)) {
                $navbar['border_shadow'] = (string) $settingsMap['navbar_border_shadow'];
            }
            if (! empty($settingsMap['logo_alignment']) && in_array($settingsMap['logo_alignment'], ['left', 'center', 'right'], true)) {
                $navbar['logo_alignment'] = (string) $settingsMap['logo_alignment'];
            }
            if (! empty($settingsMap['nav_alignment']) && in_array($settingsMap['nav_alignment'], ['left', 'center', 'right'], true)) {
                $navbar['nav_alignment'] = (string) $settingsMap['nav_alignment'];
            }
            if (! empty($settingsMap['mobile_menu_style']) && in_array($settingsMap['mobile_menu_style'], ['dropdown', 'drawer', 'fullscreen'], true)) {
                $navbar['mobile_menu_style'] = (string) $settingsMap['mobile_menu_style'];
            }

            // 7. Background Image Customization
            if (array_key_exists('background_image', $settingsMap)) {
                $background['image'] = trim((string) $settingsMap['background_image']);
            }
            if (! empty($settingsMap['background_position']) && in_array($settingsMap['background_position'], ['center center', 'top center', 'bottom center', 'left center', 'right center', 'top left', 'top right', 'bottom left', 'bottom right'], true)) {
                $background['position'] = (string) $settingsMap['background_position'];
            }
            if (! empty($settingsMap['background_size']) && in_array($settingsMap['background_size'], ['cover', 'contain', 'auto'], true)) {
                $background['size'] = (string) $settingsMap['background_size'];
            }
            if (! empty($settingsMap['background_repeat']) && in_array($settingsMap['background_repeat'], ['no-repeat', 'repeat', 'repeat-x', 'repeat-y'], true)) {
                $background['repeat'] = (string) $settingsMap['background_repeat'];
            }
            if (! empty($settingsMap['background_attachment']) && in_array($settingsMap['background_attachment'], ['scroll', 'fixed'], true)) {
                $background['attachment'] = (string) $settingsMap['background_attachment'];
            }
            if (! empty($settingsMap['background_overlay_color']) && $this->isValidHexColor((string) $settingsMap['background_overlay_color'])) {
                $background['overlay_color'] = (string) $settingsMap['background_overlay_color'];
            }
            if (array_key_exists('background_overlay_opacity', $settingsMap) && $settingsMap['background_overlay_opacity'] !== '' && $this->isSafeNumericInRange((string) $settingsMap['background_overlay_opacity'], 0.0, 1.0)) {
                $background['overlay_opacity'] = (string) $settingsMap['background_overlay_opacity'];
            }

            // 8. Custom CSS
            if (array_key_exists('custom_css', $settingsMap)) {
                $candidateCss = (string) $settingsMap['custom_css'];
                $customCss = ($candidateCss !== '' && $this->isSafeCustomCss($candidateCss)) ? $candidateCss : '';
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
                navbar: $navbar,
                background: $background,
                logo: $logo,
                favicon: $favicon,
                customCss: $customCss
            );
        });

        if ($this->hasHttpRequest()) {
            request()->attributes->set($requestAttr, $resolvedPayload);
        }

        return $resolvedPayload;
    }

    /**
     * Build flat default settings map expected by WebsiteThemeController and ThemeManagementTest.
     *
     * @return array<string, string>
     */
    public function toLegacyDefaults(?Theme $theme): array
    {
        $resolved = $this->resolveForTheme($theme);

        return [
            'primary_color' => (string) $resolved['palette']['primary'],
            'secondary_color' => (string) $resolved['palette']['secondary'],
            'accent_color' => (string) $resolved['palette']['accent'],
            'background_color' => (string) $resolved['palette']['background'],
            'surface_color' => (string) $resolved['palette']['surface'],
            'text_color' => (string) $resolved['palette']['text'],
            'muted_color' => (string) $resolved['palette']['muted'],
            'border_color' => (string) $resolved['palette']['border'],
            'font_family' => (string) $resolved['typography']['body_font'],
            'heading_font' => (string) $resolved['typography']['heading_font'],
            'body_font' => (string) $resolved['typography']['body_font'],
            'base_font_size' => (string) ($resolved['typography']['base_font_size'] ?? '16px'),
            'heading_font_size' => (string) ($resolved['typography']['heading_font_size'] ?? '40px'),
            'font_weight' => (string) ($resolved['typography']['font_weight'] ?? '400'),
            'heading_weight' => (string) ($resolved['typography']['heading_weight'] ?? '700'),
            'line_height' => (string) ($resolved['typography']['line_height'] ?? '1.65'),
            'letter_spacing' => (string) ($resolved['typography']['letter_spacing'] ?? 'normal'),
            'text_alignment' => (string) ($resolved['typography']['text_alignment'] ?? 'left'),
            'logo' => (string) $resolved['logo'],
            'favicon' => (string) ($resolved['favicon'] ?? ''),
            'button_style' => (string) $resolved['components']['button_style'],
            'button_variant' => (string) ($resolved['components']['button_variant'] ?? 'solid'),
            'button_bg_color' => (string) ($resolved['components']['button_bg_color'] ?? $resolved['palette']['primary']),
            'button_text_color' => (string) ($resolved['components']['button_text_color'] ?? '#ffffff'),
            'button_border_color' => (string) ($resolved['components']['button_border_color'] ?? $resolved['palette']['primary']),
            'button_border_radius' => (string) ($resolved['components']['button_radius'] ?? '10px'),
            'button_size' => (string) ($resolved['components']['button_size'] ?? 'md'),
            'button_padding' => (string) ($resolved['components']['button_padding'] ?? '0.78rem 1.5rem'),
            'button_font_weight' => (string) ($resolved['components']['button_font_weight'] ?? '600'),
            'button_hover_bg_color' => (string) ($resolved['components']['button_hover_bg_color'] ?? $resolved['palette']['secondary']),
            'button_hover_text_color' => (string) ($resolved['components']['button_hover_text_color'] ?? '#ffffff'),
            'layout_mode' => (string) $resolved['layout']['layout_mode'],
            'container_width' => (string) ($resolved['layout']['container_width'] ?? '1200px'),
            'content_max_width' => (string) ($resolved['layout']['content_max_width'] ?? '1200px'),
            'section_spacing' => (string) ($resolved['layout']['section_spacing'] ?? '4rem'),
            'section_padding' => (string) ($resolved['layout']['section_padding'] ?? '2.5rem'),
            'header_height' => (string) ($resolved['layout']['header_height'] ?? '72px'),
            'content_alignment' => (string) ($resolved['layout']['content_alignment'] ?? 'left'),
            'column_layout' => (string) ($resolved['layout']['column_layout'] ?? 'auto'),
            'card_radius' => (string) ($resolved['components']['card_radius'] ?? '12px'),
            'spacing_scale' => (string) ($resolved['layout']['spacing_scale'] ?? 'normal'),
            'navbar_style' => (string) $resolved['layout']['navbar_style'],
            'navbar_sticky' => ! empty($resolved['navbar']['sticky']) ? '1' : '0',
            'navbar_position' => (string) ($resolved['navbar']['position'] ?? 'sticky'),
            'navbar_bg_color' => (string) ($resolved['navbar']['background_color'] ?? ''),
            'navbar_text_color' => (string) ($resolved['navbar']['text_color'] ?? ''),
            'navbar_link_color' => (string) ($resolved['navbar']['link_color'] ?? ''),
            'navbar_hover_color' => (string) ($resolved['navbar']['hover_color'] ?? ''),
            'navbar_active_color' => (string) ($resolved['navbar']['active_color'] ?? ''),
            'navbar_height' => (string) ($resolved['navbar']['height'] ?? '72px'),
            'navbar_border_shadow' => (string) ($resolved['navbar']['border_shadow'] ?? 'border'),
            'logo_alignment' => (string) ($resolved['navbar']['logo_alignment'] ?? 'left'),
            'nav_alignment' => (string) ($resolved['navbar']['nav_alignment'] ?? 'right'),
            'mobile_menu_style' => (string) ($resolved['navbar']['mobile_menu_style'] ?? 'dropdown'),
            'background_image' => (string) ($resolved['background']['image'] ?? ''),
            'background_position' => (string) ($resolved['background']['position'] ?? 'center center'),
            'background_size' => (string) ($resolved['background']['size'] ?? 'cover'),
            'background_repeat' => (string) ($resolved['background']['repeat'] ?? 'no-repeat'),
            'background_attachment' => (string) ($resolved['background']['attachment'] ?? 'scroll'),
            'background_overlay_color' => (string) ($resolved['background']['overlay_color'] ?? '#0f172a'),
            'background_overlay_opacity' => (string) ($resolved['background']['overlay_opacity'] ?? '0.35'),
            'custom_css' => (string) $resolved['custom_css'],
        ];
    }

    /**
     * Resolve a stored media path or URL to a public HTTP(S) URL if the asset exists.
     */
    public function resolvePublicAssetUrl(?string $path): ?string
    {
        $trimmed = trim((string) $path);
        if ($trimmed === '') {
            return null;
        }

        if (Str::startsWith($trimmed, ['http://', 'https://'])) {
            return $trimmed;
        }

        $relative = ltrim($trimmed, '/');
        if (Str::startsWith($relative, 'storage/')) {
            $storageKey = substr($relative, strlen('storage/'));
            if ($storageKey !== '' && Storage::disk('public')->exists($storageKey)) {
                return $this->publicDiskUrl($storageKey);
            }

            return null;
        }

        if (Storage::disk('public')->exists($relative)) {
            return $this->publicDiskUrl($relative);
        }

        if (file_exists(public_path($relative))) {
            return asset($relative);
        }

        return null;
    }

    /**
     * Store an uploaded image/icon/SVG safely in the website's public media directory,
     * sanitizing SVGs and creating a Media record.
     *
     * @throws InvalidArgumentException
     */
    public function storeUploadedAsset(Website $website, UploadedFile $file, string $altText = 'Website Asset'): string
    {
        $mimeType = (string) ($file->getMimeType() ?: $file->getClientMimeType() ?: 'application/octet-stream');
        $extension = strtolower((string) ($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'bin'));
        $originalName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $sanitizedBase = Str::slug($originalName) ?: 'asset';
        $isSvg = $extension === 'svg' || Str::contains($mimeType, 'svg');

        if ($isSvg) {
            $rawSvg = (string) file_get_contents($file->getRealPath());
            $sanitizedSvg = $this->sanitizeSvgContent($rawSvg);
            if ($sanitizedSvg === null) {
                throw new InvalidArgumentException('The uploaded SVG contains unsafe or invalid markup and was rejected.');
            }

            $fileName = $sanitizedBase.'-'.Str::lower(Str::random(12)).'.svg';
            $storedPath = "websites/{$website->id}/media/{$fileName}";
            Storage::disk('public')->put($storedPath, $sanitizedSvg);
            $fileSize = strlen($sanitizedSvg);
            $mimeType = 'image/svg+xml';
        } else {
            $fileName = $sanitizedBase.'.'.$extension;
            $storedPath = $file->store("websites/{$website->id}/media", 'public');
            $fileSize = (int) $file->getSize();
        }

        $website->media()->create([
            'file_name' => $fileName,
            'file_path' => $storedPath,
            'file_type' => 'image',
            'mime_type' => $mimeType,
            'file_size' => $fileSize,
            'alt_text' => $altText,
            'status' => 1,
        ]);

        return 'storage/'.$storedPath;
    }

    /**
     * Delete a replaced or removed customization asset from public disk only when no longer referenced.
     */
    public function deleteStoredAssetIfUnused(?string $storedValue, ?int $ignoringSettingId = null): void
    {
        $trimmed = trim((string) $storedValue);
        if ($trimmed === '' || Str::startsWith($trimmed, ['http://', 'https://'])) {
            return;
        }

        $relative = ltrim($trimmed, '/');
        if (! Str::startsWith($relative, 'storage/')) {
            return;
        }

        $diskPath = substr($relative, strlen('storage/'));
        if ($diskPath === '') {
            return;
        }

        $candidates = array_values(array_unique([
            $trimmed,
            $relative,
            'storage/'.$diskPath,
            $diskPath,
        ]));

        $stillReferencedByThemeSettings = WebsiteThemeSetting::query()
            ->whereIn('setting_value', $candidates)
            ->when($ignoringSettingId !== null, fn ($q) => $q->where('id', '!=', $ignoringSettingId))
            ->exists();

        if ($stillReferencedByThemeSettings) {
            return;
        }

        $themeUploadTags = [
            'Website Theme Logo',
            'Website Logo',
            'Website Favicon',
            'Website Background Image',
        ];

        $matchingMedia = Media::query()->where('file_path', $diskPath)->get();
        $hasLibraryMedia = $matchingMedia->contains(
            static fn (Media $media): bool => ! in_array((string) $media->alt_text, $themeUploadTags, true)
        );

        if ($hasLibraryMedia) {
            return;
        }

        if (Storage::disk('public')->exists($diskPath)) {
            Storage::disk('public')->delete($diskPath);
        }

        foreach ($matchingMedia as $media) {
            $media->delete();
        }
    }

    /**
     * Sanitize an SVG document by stripping scripts, event handlers, foreignObjects, and unsafe URIs.
     */
    public function sanitizeSvgContent(string $rawSvg): ?string
    {
        $trimmed = trim($rawSvg);
        if ($trimmed === '' || ! Str::contains(strtolower($trimmed), '<svg')) {
            return null;
        }

        $dom = new DOMDocument('1.0', 'UTF-8');
        $previousErrors = libxml_use_internal_errors(true);
        $loaded = $dom->loadXML($trimmed, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previousErrors);

        if (! $loaded || ! $dom->documentElement instanceof DOMElement) {
            return null;
        }

        if (strtolower($dom->documentElement->tagName) !== 'svg') {
            return null;
        }

        $disallowedTags = ['script', 'foreignobject', 'iframe', 'object', 'embed', 'audio', 'video', 'canvas', 'link', 'meta', 'base'];
        foreach ($disallowedTags as $tag) {
            $nodes = [];
            foreach ($dom->getElementsByTagName('*') as $el) {
                if (strtolower($el->tagName) === $tag) {
                    $nodes[] = $el;
                }
            }
            foreach ($nodes as $node) {
                $node->parentNode?->removeChild($node);
            }
        }

        foreach ($dom->getElementsByTagName('*') as $element) {
            if (! $element instanceof DOMElement || ! $element->hasAttributes()) {
                continue;
            }

            $attributesToRemove = [];
            foreach ($element->attributes as $attribute) {
                $attrName = strtolower($attribute->nodeName);
                $attrVal = trim($attribute->nodeValue ?? '');

                if (str_starts_with($attrName, 'on')) {
                    $attributesToRemove[] = $attribute->nodeName;

                    continue;
                }

                if (in_array($attrName, ['href', 'xlink:href', 'src'], true)) {
                    if ($attrVal !== '' && ! str_starts_with($attrVal, '#')) {
                        $attributesToRemove[] = $attribute->nodeName;
                    }

                    continue;
                }

                if (preg_match('/(javascript:|vbscript:|data:text\/html|expression\s*\()/i', $attrVal) === 1) {
                    $attributesToRemove[] = $attribute->nodeName;
                }
            }

            foreach ($attributesToRemove as $name) {
                $element->removeAttribute($name);
            }
        }

        $output = $dom->saveXML($dom->documentElement);
        if (! is_string($output) || trim($output) === '') {
            return null;
        }

        if (preg_match('/(<script|on[a-z]+\s*=|javascript:|vbscript:)/i', $output) === 1) {
            return null;
        }

        return $output;
    }

    public function clearWebsiteCache(int $websiteId): void
    {
        Cache::forget($this->websiteCacheKey($websiteId));

        if ($this->hasHttpRequest()) {
            request()->attributes->remove($this->requestAttributeKey($websiteId));
        }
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

    protected function requestAttributeKey(int $websiteId): string
    {
        return "_cbh_resolved_style_{$websiteId}";
    }

    protected function hasHttpRequest(): bool
    {
        return app()->bound('request') && request() instanceof Request;
    }

    protected function publicDiskUrl(string $diskPath): string
    {
        if (config('filesystems.disks.public.driver') === 'local') {
            return asset('storage/'.ltrim($diskPath, '/'));
        }

        return Storage::disk('public')->url($diskPath);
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
     * @param  array<string, mixed>  $typography
     * @param  array<string, mixed>  $layout
     * @param  array<string, mixed>  $components
     * @param  array<string, mixed>  $navbar
     * @param  array<string, mixed>  $background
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
        array $navbar,
        array $background,
        string $logo,
        string $favicon,
        string $customCss
    ): array {
        $headingFont = (string) ($typography['heading_font'] ?? 'Plus Jakarta Sans');
        $bodyFont = (string) ($typography['body_font'] ?? 'Inter');
        $googleFontsUrl = $this->googleFontsUrl([$headingFont, $bodyFont]);

        $buttonVariant = (string) ($components['button_variant'] ?? 'solid');
        $buttonSize = (string) ($components['button_size'] ?? 'md');
        $buttonBg = (string) ($components['button_bg_color'] ?? $palette['primary']);
        $buttonText = (string) ($components['button_text_color'] ?? '#ffffff');
        $buttonBorder = (string) ($components['button_border_color'] ?? $buttonBg);
        $buttonHoverBg = (string) ($components['button_hover_bg_color'] ?? $palette['secondary']);
        $buttonHoverText = (string) ($components['button_hover_text_color'] ?? '#ffffff');
        $buttonPadding = (string) ($components['button_padding'] ?? $this->paddingForButtonSize($buttonSize));
        $buttonFontSize = $this->fontSizeForButtonSize($buttonSize);
        $buttonFontWeight = (string) ($components['button_font_weight'] ?? '600');

        $spacingScaleKey = (string) ($layout['spacing_scale'] ?? 'normal');
        $spacingScaleFactor = match ($spacingScaleKey) {
            'compact' => '0.82',
            'relaxed' => '1.2',
            'spacious' => '1.4',
            default => '1',
        };

        $columnLayout = (string) ($layout['column_layout'] ?? 'auto');
        $gridColumns = match ($columnLayout) {
            '1' => 'minmax(0, 1fr)',
            '2' => 'repeat(2, minmax(0, 1fr))',
            '3' => 'repeat(3, minmax(0, 1fr))',
            '4' => 'repeat(4, minmax(0, 1fr))',
            default => 'repeat(auto-fit, minmax(260px, 1fr))',
        };

        $logoUrl = $this->resolvePublicAssetUrl($logo);
        $faviconUrl = $this->resolvePublicAssetUrl($favicon);
        $backgroundImageUrl = $this->resolvePublicAssetUrl((string) ($background['image'] ?? ''));

        $navbarBg = ! empty($navbar['background_color']) ? (string) $navbar['background_color'] : $palette['surface'];
        $navbarText = ! empty($navbar['text_color']) ? (string) $navbar['text_color'] : $palette['text'];
        $navbarLink = ! empty($navbar['link_color']) ? (string) $navbar['link_color'] : $palette['muted'];
        $navbarHover = ! empty($navbar['hover_color']) ? (string) $navbar['hover_color'] : $palette['primary'];
        $navbarActive = ! empty($navbar['active_color']) ? (string) $navbar['active_color'] : $palette['primary'];
        $navbarHeight = (string) ($navbar['height'] ?? ($layout['header_height'] ?? '72px'));
        $navbarPosition = (string) ($navbar['position'] ?? (! empty($navbar['sticky']) ? 'sticky' : 'static'));

        $bgImageToken = $backgroundImageUrl !== null
            ? 'url("'.addslashes($backgroundImageUrl).'")'
            : 'none';

        $tokens = [
            // Colors
            '--cbh-theme-primary' => $palette['primary'],
            '--cbh-theme-secondary' => $palette['secondary'],
            '--cbh-theme-accent' => $palette['accent'],
            '--cbh-theme-bg' => $palette['background'],
            '--cbh-theme-background' => $palette['background'],
            '--cbh-theme-surface' => $palette['surface'],
            '--cbh-theme-text' => $palette['text'],
            '--cbh-theme-muted' => $palette['muted'],
            '--cbh-theme-border' => $palette['border'],
            // Typography
            '--cbh-theme-font-heading' => $this->fontStackFor($headingFont),
            '--cbh-theme-font-body' => $this->fontStackFor($bodyFont),
            '--cbh-theme-font-size-base' => (string) ($typography['base_font_size'] ?? '16px'),
            '--cbh-theme-font-size-heading' => (string) ($typography['heading_font_size'] ?? '40px'),
            '--cbh-theme-font-weight' => (string) ($typography['font_weight'] ?? '400'),
            '--cbh-theme-heading-weight' => (string) ($typography['heading_weight'] ?? '700'),
            '--cbh-theme-line-height' => (string) ($typography['line_height'] ?? '1.65'),
            '--cbh-theme-letter-spacing' => (string) ($typography['letter_spacing'] ?? 'normal'),
            '--cbh-theme-text-align' => (string) ($typography['text_alignment'] ?? 'left'),
            // Layout
            '--cbh-theme-container-width' => (string) ($layout['container_width'] ?? '1140px'),
            '--cbh-theme-content-max-width' => (string) ($layout['content_max_width'] ?? ($layout['container_width'] ?? '1140px')),
            '--cbh-theme-section-spacing' => (string) ($layout['section_spacing'] ?? '4rem'),
            '--cbh-theme-section-padding' => (string) ($layout['section_padding'] ?? '2.5rem'),
            '--cbh-theme-header-height' => (string) ($layout['header_height'] ?? $navbarHeight),
            '--cbh-theme-content-align' => (string) ($layout['content_alignment'] ?? 'left'),
            '--cbh-theme-spacing-scale' => $spacingScaleFactor,
            '--cbh-theme-grid-columns' => $gridColumns,
            // Components & Buttons
            '--cbh-theme-btn-radius' => (string) ($components['button_radius'] ?? '8px'),
            '--cbh-theme-btn-bg' => $buttonBg,
            '--cbh-theme-btn-text' => $buttonText,
            '--cbh-theme-btn-border' => $buttonBorder,
            '--cbh-theme-btn-padding' => $buttonPadding,
            '--cbh-theme-btn-font-size' => $buttonFontSize,
            '--cbh-theme-btn-font-weight' => $buttonFontWeight,
            '--cbh-theme-btn-hover-bg' => $buttonHoverBg,
            '--cbh-theme-btn-hover-text' => $buttonHoverText,
            '--cbh-theme-card-radius' => (string) ($components['card_radius'] ?? '12px'),
            '--cbh-theme-shadow' => (string) ($components['shadow'] ?? 'none'),
            // Navbar
            '--cbh-theme-navbar-bg' => $navbarBg,
            '--cbh-theme-navbar-text' => $navbarText,
            '--cbh-theme-navbar-link' => $navbarLink,
            '--cbh-theme-navbar-hover' => $navbarHover,
            '--cbh-theme-navbar-active' => $navbarActive,
            '--cbh-theme-navbar-height' => $navbarHeight,
            '--cbh-theme-navbar-position' => $navbarPosition,
            // Background Image & Overlay
            '--cbh-theme-bg-image' => $bgImageToken,
            '--cbh-theme-bg-position' => (string) ($background['position'] ?? 'center center'),
            '--cbh-theme-bg-size' => (string) ($background['size'] ?? 'cover'),
            '--cbh-theme-bg-repeat' => (string) ($background['repeat'] ?? 'no-repeat'),
            '--cbh-theme-bg-attachment' => (string) ($background['attachment'] ?? 'scroll'),
            '--cbh-theme-bg-overlay-color' => (string) ($background['overlay_color'] ?? '#0f172a'),
            '--cbh-theme-bg-overlay-opacity' => (string) ($background['overlay_opacity'] ?? '0.35'),
        ];

        $cssLines = [];
        foreach ($tokens as $var => $value) {
            $cssLines[] = "    {$var}: {$value};";
        }

        $tokensCss = ":root, [data-theme=\"{$themeType}\"] {\n".implode("\n", $cssLines)."\n}";
        $inlineCss = $tokensCss;
        if ($customCss !== '') {
            $inlineCss .= "\n".$customCss;
        }

        return [
            'theme_id' => $theme?->id,
            'theme_name' => $theme?->theme_name ?? ucfirst($themeType),
            'theme_slug' => $theme?->slug ?? $themeType,
            'theme_type' => $themeType,
            'theme_version' => $theme?->version ?? '1.0.0',
            'layout_view' => "themes.{$themeType}.layout",
            'component_prefix' => "themes.{$themeType}.components",
            'stylesheet' => "css/themes/{$themeType}.css",
            'palette_key' => $paletteKey,
            'palettes' => $palettes,
            'palette' => $palette,
            'typography' => array_merge($typography, [
                'google_fonts_url' => $googleFontsUrl,
            ]),
            'layout' => $layout,
            'components' => array_merge($components, [
                'button_variant' => $buttonVariant,
                'button_size' => $buttonSize,
                'button_bg_color' => $buttonBg,
                'button_text_color' => $buttonText,
                'button_border_color' => $buttonBorder,
                'button_hover_bg_color' => $buttonHoverBg,
                'button_hover_text_color' => $buttonHoverText,
                'button_padding' => $buttonPadding,
                'button_font_weight' => $buttonFontWeight,
            ]),
            'navbar' => $navbar,
            'background' => array_merge($background, [
                'image_url' => $backgroundImageUrl,
            ]),
            'branding' => [
                'logo' => $logo,
                'logo_url' => $logoUrl,
                'favicon' => $favicon,
                'favicon_url' => $faviconUrl,
            ],
            'tokens' => $tokens,
            'tokens_css' => $tokensCss,
            'inline_css' => $inlineCss,
            'logo' => $logo,
            'favicon' => $favicon,
            'custom_css' => $customCss,
        ];
    }

    /**
     * @param  array<string, mixed>  $layout
     * @return array<string, mixed>
     */
    protected function defaultNavbarForLayout(array $layout): array
    {
        $style = (string) ($layout['navbar_style'] ?? 'sticky');

        return [
            'style' => $style,
            'sticky' => $style === 'sticky',
            'position' => $style === 'sticky' ? 'sticky' : 'static',
            'background_color' => '',
            'text_color' => '',
            'link_color' => '',
            'hover_color' => '',
            'active_color' => '',
            'height' => (string) ($layout['header_height'] ?? '72px'),
            'border_shadow' => 'border',
            'logo_alignment' => 'left',
            'nav_alignment' => 'right',
            'mobile_menu_style' => 'dropdown',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function defaultBackgroundConfig(): array
    {
        return [
            'image' => '',
            'position' => 'center center',
            'size' => 'cover',
            'repeat' => 'no-repeat',
            'attachment' => 'scroll',
            'overlay_color' => '#0f172a',
            'overlay_opacity' => '0.35',
        ];
    }

    public function fontStackFor(string $fontName): string
    {
        if (isset(self::SUPPORTED_FONTS[$fontName])) {
            return self::SUPPORTED_FONTS[$fontName]['stack'];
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

    protected function paddingForButtonSize(string $size): string
    {
        return match ($size) {
            'sm' => '0.5rem 1.05rem',
            'lg' => '1rem 2.25rem',
            default => '0.78rem 1.5rem',
        };
    }

    protected function fontSizeForButtonSize(string $size): string
    {
        return match ($size) {
            'sm' => '0.82rem',
            'lg' => '1.05rem',
            default => '0.92rem',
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

    public function isSafeCssPadding(string $value): bool
    {
        return preg_match('/^(?:\d+(?:\.\d+)?(?:px|rem|em)|0)(?:\s+(?:\d+(?:\.\d+)?(?:px|rem|em)|0)){0,3}$/', trim($value)) === 1;
    }

    public function isSafeLetterSpacing(string $value): bool
    {
        $trimmed = trim($value);

        return $trimmed === 'normal'
            || preg_match('/^-?\d+(\.\d+)?(px|rem|em)$|^0$/', $trimmed) === 1;
    }

    public function isSafeNumericInRange(string $value, float $min, float $max): bool
    {
        if (! is_numeric(trim($value))) {
            return false;
        }
        $num = (float) trim($value);

        return $num >= $min && $num <= $max;
    }

    public function isSafeCustomCss(string $value): bool
    {
        if (strlen($value) > self::MAX_CUSTOM_CSS_LENGTH) {
            return false;
        }

        return preg_match('/(<[a-z\/!?\[]|javascript:|vbscript:|expression\s*\(|@import|data:text\/html|-moz-binding|behavior\s*:)/i', $value) !== 1;
    }
}
