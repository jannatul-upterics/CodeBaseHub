@extends('layouts.dashboard')

@section('title', 'Website Customization — ' . $website->website_name)
@section('breadcrumb', 'Theme & Customization')

@section('content')
@include('websites._header', ['activeTab' => 'theme'])

@php
    $settingsMap = $themeSettings->pluck('setting_value', 'setting_key')->toArray();

    $val = static function (string $key, mixed $fallback = '') use ($settingsMap, $defaultAppearance): string {
        return (string) old($key, $settingsMap[$key] ?? ($defaultAppearance[$key] ?? $fallback));
    };

    // 1. Colors
    $primaryColor = $val('primary_color', '#2563eb');
    $secondaryColor = $val('secondary_color', '#1e293b');
    $accentColor = $val('accent_color', '#06b6d4');
    $backgroundColor = $val('background_color', '#f8fafc');
    $surfaceColor = $val('surface_color', '#ffffff');
    $textColor = $val('text_color', '#0f172a');
    $mutedColor = $val('muted_color', '#475569');
    $borderColor = $val('border_color', '#e2e8f0');

    // 2. Typography
    $headingFont = $val('heading_font', 'Plus Jakarta Sans');
    $bodyFont = old('body_font', $settingsMap['body_font'] ?? ($settingsMap['font_family'] ?? ($defaultAppearance['body_font'] ?? 'Inter')));
    $baseFontSize = $val('base_font_size', '16px');
    $headingFontSize = $val('heading_font_size', '40px');
    $fontWeight = $val('font_weight', '400');
    $headingWeight = $val('heading_weight', '700');
    $lineHeight = $val('line_height', '1.65');
    $letterSpacing = $val('letter_spacing', 'normal');
    $textAlignment = $val('text_alignment', 'left');

    // 3. Branding
    $logo = $val('logo', '');
    $favicon = $val('favicon', '');

    // 4. Buttons
    $buttonStyle = $val('button_style', 'rounded');
    $buttonVariant = $val('button_variant', 'solid');
    $buttonBgColor = $val('button_bg_color', $primaryColor);
    $buttonTextColor = $val('button_text_color', '#ffffff');
    $buttonBorderColor = $val('button_border_color', $primaryColor);
    $buttonBorderRadius = $val('button_border_radius', '10px');
    $buttonSize = $val('button_size', 'md');
    $buttonPadding = $val('button_padding', '0.78rem 1.5rem');
    $buttonFontWeight = $val('button_font_weight', '600');
    $buttonHoverBgColor = $val('button_hover_bg_color', $secondaryColor);
    $buttonHoverTextColor = $val('button_hover_text_color', '#ffffff');

    // 5. Layout
    $layoutMode = $val('layout_mode', 'fluid');
    $containerWidth = $val('container_width', '1200px');
    $contentMaxWidth = $val('content_max_width', '1200px');
    $sectionSpacing = $val('section_spacing', '4rem');
    $sectionPadding = $val('section_padding', '2.5rem');
    $headerHeight = $val('header_height', '72px');
    $contentAlignment = $val('content_alignment', 'left');
    $columnLayout = $val('column_layout', 'auto');
    $cardRadius = $val('card_radius', '12px');
    $spacingScale = $val('spacing_scale', 'normal');

    // 6. Navbar
    $navbarStyle = $val('navbar_style', 'sticky');
    $navbarSticky = $val('navbar_sticky', '1');
    $navbarPosition = $val('navbar_position', 'sticky');
    $navbarBgColor = $val('navbar_bg_color', $surfaceColor);
    $navbarTextColor = $val('navbar_text_color', $textColor);
    $navbarLinkColor = $val('navbar_link_color', $mutedColor);
    $navbarHoverColor = $val('navbar_hover_color', $primaryColor);
    $navbarActiveColor = $val('navbar_active_color', $primaryColor);
    $navbarHeight = $val('navbar_height', '72px');
    $navbarBorderShadow = $val('navbar_border_shadow', 'border');
    $logoAlignment = $val('logo_alignment', 'left');
    $navAlignment = $val('nav_alignment', 'right');
    $mobileMenuStyle = $val('mobile_menu_style', 'dropdown');

    // 7. Background
    $backgroundImage = $val('background_image', '');
    $backgroundPosition = $val('background_position', 'center center');
    $backgroundSize = $val('background_size', 'cover');
    $backgroundRepeat = $val('background_repeat', 'no-repeat');
    $backgroundAttachment = $val('background_attachment', 'scroll');
    $backgroundOverlayColor = $val('background_overlay_color', '#0f172a');
    $backgroundOverlayOpacity = $val('background_overlay_opacity', '0.35');

    // 8. Custom CSS
    $customCss = $val('custom_css', '');

    $assetPreviewUrl = static function (string $path): string {
        if ($path === '') {
            return '';
        }
        return str_starts_with($path, 'http') || str_starts_with($path, '/') ? $path : asset($path);
    };
@endphp

@if ($errors->any())
    <div class="cbh-alert cbh-alert-danger mb-4">
        <i class="bi bi-exclamation-triangle-fill cbh-alert-icon"></i>
        <div>
            <strong>Validation Errors Encountered:</strong>
            <ul class="mb-0 mt-1 ps-3" style="font-size:0.875rem;">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
        <button class="cbh-alert-close" onclick="this.closest('.cbh-alert').remove()" aria-label="Dismiss">
            <i class="bi bi-x-lg" style="font-size:0.75rem;"></i>
        </button>
    </div>
@endif

<div id="reset-alert-banner" class="cbh-alert cbh-alert-info mb-4 d-none" role="alert">
    <i class="bi bi-info-circle-fill cbh-alert-icon"></i>
    <div class="flex-grow-1">
        <strong>Default values loaded into form.</strong> Remember to click <strong>Save Changes</strong> to apply and persist these settings.
    </div>
    <button class="cbh-alert-close" onclick="document.getElementById('reset-alert-banner').classList.add('d-none')" aria-label="Dismiss">
        <i class="bi bi-x-lg" style="font-size:0.75rem;"></i>
    </button>
</div>

<div class="row g-4">
    {{-- Left Column: Active Theme, Stored Snapshot & Live Preview --}}
    <div class="col-12 col-xl-4">
        <div class="cbh-card mb-4">
            <div class="cbh-card-header">
                <div>
                    <h2 class="cbh-card-title">Active Theme</h2>
                    <p class="cbh-card-subtitle">Visual design system powering this website</p>
                </div>
            </div>
            <div class="cbh-card-body p-4">
                @if ($activeTheme)
                    <div class="p-3 rounded border mb-3 bg-light">
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <h3 class="fw-bold mb-0 text-dark" style="font-size:1.1rem;">{{ $activeTheme->theme_name }}</h3>
                            <span class="cbh-badge cbh-badge-success">
                                <i class="bi bi-check-circle-fill me-1" style="font-size:0.4rem;"></i>
                                Active
                            </span>
                        </div>
                        <div class="font-monospace text-muted small mb-2">v{{ $activeTheme->version ?? '1.0.0' }} &middot; slug: {{ $activeTheme->slug }}</div>
                        <p class="small text-secondary mb-0">{{ $activeTheme->description ?? 'No theme description provided.' }}</p>
                    </div>
                @else
                    <div class="alert alert-warning mb-3">No active theme currently assigned to this website.</div>
                @endif

                <form method="POST" action="{{ route('websites.theme.set_active', $website) }}">
                    @csrf
                    <label for="theme_id_select" class="cbh-form-label">Switch Active Theme</label>
                    <div class="d-flex gap-2">
                        <select id="theme_id_select" name="theme_id" class="cbh-select flex-grow-1" required>
                            @foreach ($allThemes as $t)
                                <option value="{{ $t->id }}" {{ $activeTheme && $activeTheme->id === $t->id ? 'selected' : '' }}>
                                    {{ $t->theme_name }} (v{{ $t->version ?? '1.0' }})
                                </option>
                            @endforeach
                        </select>
                        <button type="submit" class="cbh-btn cbh-btn-secondary" style="white-space:nowrap;">
                            Apply
                        </button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Live Visual Preview Card --}}
        <div class="cbh-card mb-4">
            <div class="cbh-card-header d-flex justify-content-between align-items-center">
                <div>
                    <h3 class="cbh-card-title mb-0">Live Customization Preview</h3>
                    <p class="cbh-card-subtitle mb-0">Interactive simulation of public rendering</p>
                </div>
                <span class="cbh-badge cbh-badge-neutral">
                    <i class="bi bi-eye me-1"></i> Live
                </span>
            </div>
            <div class="cbh-card-body p-3">
                <div id="theme_preview_container"
                     class="rounded border shadow-sm overflow-hidden"
                     style="background-color: {{ $backgroundColor }}; color: {{ $textColor }}; font-family: '{{ $bodyFont }}', sans-serif; border-color: {{ $borderColor }} !important;">

                    {{-- Preview Navbar --}}
                    <div id="preview_navbar"
                         class="px-3 py-2 d-flex align-items-center justify-content-between border-bottom"
                         style="background-color: {{ $navbarBgColor }}; color: {{ $navbarTextColor }}; border-color: {{ $borderColor }} !important;">
                        <div class="d-flex align-items-center gap-2">
                            <img id="preview_logo_img"
                                 src="{{ $assetPreviewUrl($logo) }}"
                                 alt="Logo"
                                 style="max-height: 24px; width: auto; object-fit: contain; {{ $logo === '' ? 'display:none;' : '' }}"
                                 onerror="this.style.display='none'; document.getElementById('preview_logo_fallback').style.display='inline-flex';">
                            <span id="preview_logo_fallback"
                                  style="{{ $logo !== '' ? 'display:none;' : 'display:inline-flex;' }}width:26px;height:26px;border-radius:6px;background:{{ $primaryColor }};align-items:center;justify-content:center;color:#fff;font-weight:bold;font-size:0.8rem;">
                                {{ strtoupper(substr($website->website_name, 0, 1)) }}
                            </span>
                            <span class="fw-bold" id="preview_site_name" style="font-size:0.95rem;color:{{ $navbarTextColor }};">
                                {{ $website->website_name }}
                            </span>
                        </div>
                        <div class="d-flex gap-2 small">
                            <span style="color: {{ $navbarActiveColor }}; font-weight: 600;">Home</span>
                            <span style="color: {{ $navbarLinkColor }};">About</span>
                        </div>
                    </div>

                    {{-- Preview Body --}}
                    <div class="p-4" id="preview_surface_panel" style="background-color: {{ $surfaceColor }}; margin: 1rem; border-radius: {{ $cardRadius }}; border: 1px solid {{ $borderColor }};">
                        <span id="preview_accent_badge" class="badge mb-2" style="background-color:{{ $accentColor }};color:#fff;font-size:0.7rem;">
                            {{ $activeTheme->theme_name ?? 'Modern' }} Theme
                        </span>
                        <h4 id="preview_heading" class="fw-bold mb-2" style="color:{{ $textColor }}; font-family: '{{ $headingFont }}', serif;">
                            {{ $website->website_name }}
                        </h4>
                        <p id="preview_muted_copy" class="mb-3 small" style="color: {{ $mutedColor }}; line-height: {{ $lineHeight }};">
                            Live preview reflecting colors, typography, surface cards, and button styling.
                        </p>

                        <div class="d-flex flex-wrap gap-2 align-items-center">
                            <button type="button"
                                    id="preview_primary_btn"
                                    class="btn btn-sm fw-semibold"
                                    style="background: {{ $buttonBgColor }}; color: {{ $buttonTextColor }}; border: 1px solid {{ $buttonBorderColor }}; border-radius: {{ $buttonBorderRadius }}; padding: {{ $buttonPadding }};">
                                Primary Action
                            </button>
                            <button type="button"
                                    id="preview_secondary_btn"
                                    class="btn btn-sm fw-semibold"
                                    style="background: transparent; color: {{ $textColor }}; border: 1px solid {{ $borderColor }}; border-radius: {{ $buttonBorderRadius }};">
                                Secondary
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Stored Settings Readout --}}
        <div class="cbh-card">
            <div class="cbh-card-header d-flex justify-content-between align-items-center">
                <div>
                    <h3 class="cbh-card-title mb-0">Stored Settings ({{ $themeSettings->count() }})</h3>
                    <p class="cbh-card-subtitle mb-0">Saved overrides in database</p>
                </div>
                <button type="button" class="cbh-btn cbh-btn-ghost text-danger cbh-btn-sm" data-bs-toggle="modal" data-bs-target="#confirmResetModal" title="Reset stored database values to defaults">
                    <i class="bi bi-arrow-counterclockwise"></i> Reset Stored
                </button>
            </div>
            @if ($themeSettings->count() > 0)
                <div class="cbh-table-responsive" style="max-height: 280px; overflow-y: auto;">
                    <table class="cbh-table">
                        <thead>
                            <tr>
                                <th>Parameter</th>
                                <th>Value</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($themeSettings as $ts)
                                <tr>
                                    <td class="font-monospace text-secondary" style="font-size:0.78rem;">{{ $ts->setting_key }}</td>
                                    <td>
                                        @if (str_starts_with((string) $ts->setting_value, '#'))
                                            <span class="d-inline-flex align-items-center gap-1 font-monospace" style="font-size:0.78rem;">
                                                <span style="display:inline-block;width:12px;height:12px;border-radius:3px;background-color:{{ $ts->setting_value }};border:1px solid #ccc;"></span>
                                                {{ $ts->setting_value }}
                                            </span>
                                        @else
                                            <span class="font-monospace" style="font-size:0.78rem;">{{ Str::limit($ts->setting_value, 28) }}</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="p-3 text-muted small text-center">No overrides stored yet. Default theme styling is active.</div>
            @endif
        </div>
    </div>

    {{-- Right Column: Unified 8-Tab Customization Form --}}
    <div class="col-12 col-xl-8">
        <div class="cbh-card">
            <div class="cbh-card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <h2 class="cbh-card-title">Website Customization Studio</h2>
                    <p class="cbh-card-subtitle">Configure colors, typography, branding, buttons, layout, navbar, background, and custom CSS</p>
                </div>
                <button type="button" class="cbh-btn cbh-btn-secondary cbh-btn-sm" id="btnResetForm" onclick="resetFormToDefaults()">
                    <i class="bi bi-arrow-counterclockwise me-1"></i> Reset to Default
                </button>
            </div>

            <form id="themeForm" method="POST" action="{{ route('websites.theme.settings.update', $website) }}" enctype="multipart/form-data">
                @csrf
                <input type="hidden" name="theme_id" value="{{ $activeTheme?->id ?? ($allThemes->first()?->id ?? 1) }}">

                {{-- 8 Customization Category Tabs --}}
                <div class="px-4 pt-3 border-bottom bg-light">
                    <ul class="nav nav-tabs border-bottom-0 gap-1 flex-wrap" id="customizationTabs" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link active" id="tab-colors-btn" data-bs-toggle="tab" data-bs-target="#tab-colors" type="button" role="tab">
                                <i class="bi bi-palette me-1"></i> Colors
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="tab-typography-btn" data-bs-toggle="tab" data-bs-target="#tab-typography" type="button" role="tab">
                                <i class="bi bi-type me-1"></i> Typography
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="tab-branding-btn" data-bs-toggle="tab" data-bs-target="#tab-branding" type="button" role="tab">
                                <i class="bi bi-image me-1"></i> Logo &amp; Favicon
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="tab-buttons-btn" data-bs-toggle="tab" data-bs-target="#tab-buttons" type="button" role="tab">
                                <i class="bi bi-ui-radios-grid me-1"></i> Buttons
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="tab-layout-btn" data-bs-toggle="tab" data-bs-target="#tab-layout" type="button" role="tab">
                                <i class="bi bi-layout-wtf me-1"></i> Layout
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="tab-navbar-btn" data-bs-toggle="tab" data-bs-target="#tab-navbar" type="button" role="tab">
                                <i class="bi bi-menu-button-wide me-1"></i> Navbar
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="tab-background-btn" data-bs-toggle="tab" data-bs-target="#tab-background" type="button" role="tab">
                                <i class="bi bi-card-image me-1"></i> Background
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="tab-css-btn" data-bs-toggle="tab" data-bs-target="#tab-css" type="button" role="tab">
                                <i class="bi bi-code-slash me-1"></i> Custom CSS
                            </button>
                        </li>
                    </ul>
                </div>

                <div class="cbh-card-body p-4">
                    <div class="tab-content" id="customizationTabsContent">

                        {{-- 1. COLORS TAB --}}
                        <div class="tab-pane fade show active" id="tab-colors" role="tabpanel">
                            <div class="row g-3">
                                @php
                                    $colorInputs = [
                                        ['key' => 'primary_color', 'label' => 'Primary Color', 'val' => $primaryColor, 'hint' => 'Main brand and primary CTA color.'],
                                        ['key' => 'secondary_color', 'label' => 'Secondary Color', 'val' => $secondaryColor, 'hint' => 'Secondary brand accents and dark bands.'],
                                        ['key' => 'accent_color', 'label' => 'Accent Color', 'val' => $accentColor, 'hint' => 'Eyebrow labels, highlights, and badges.'],
                                        ['key' => 'background_color', 'label' => 'Background Color', 'val' => $backgroundColor, 'hint' => 'Global page canvas background.'],
                                        ['key' => 'surface_color', 'label' => 'Surface Color', 'val' => $surfaceColor, 'hint' => 'Cards, panels, and elevated surfaces.'],
                                        ['key' => 'text_color', 'label' => 'Main Text Color', 'val' => $textColor, 'hint' => 'Headings and primary body text.'],
                                        ['key' => 'muted_color', 'label' => 'Muted Text Color', 'val' => $mutedColor, 'hint' => 'Subtitles, captions, and secondary copy.'],
                                        ['key' => 'border_color', 'label' => 'Border Color', 'val' => $borderColor, 'hint' => 'Dividers, card outlines, and inputs.'],
                                    ];
                                @endphp
                                @foreach ($colorInputs as $ci)
                                    <div class="col-12 col-md-6">
                                        <label for="{{ $ci['key'] }}" class="cbh-form-label">{{ $ci['label'] }}</label>
                                        <div class="input-group">
                                            <input type="color"
                                                   class="form-control form-control-color"
                                                   id="{{ $ci['key'] }}_picker"
                                                   value="{{ preg_match('/^#[a-fA-F0-9]{6}$/', $ci['val']) ? $ci['val'] : '#2563eb' }}"
                                                   oninput="syncColorInput('{{ $ci['key'] }}_picker', '{{ $ci['key'] }}')">
                                            <input type="text"
                                                   id="{{ $ci['key'] }}"
                                                   name="{{ $ci['key'] }}"
                                                   class="cbh-input font-monospace @error($ci['key']) is-invalid @enderror"
                                                   value="{{ $ci['val'] }}"
                                                   placeholder="#2563eb"
                                                   oninput="syncColorPicker('{{ $ci['key'] }}', '{{ $ci['key'] }}_picker')">
                                        </div>
                                        <div class="cbh-form-hint">{{ $ci['hint'] }}</div>
                                        @error($ci['key'])
                                            <div class="cbh-form-error">{{ $message }}</div>
                                        @enderror
                                    </div>
                                @endforeach
                            </div>
                        </div>

                        {{-- 2. TYPOGRAPHY TAB --}}
                        <div class="tab-pane fade" id="tab-typography" role="tabpanel">
                            <div class="row g-3">
                                <div class="col-12 col-md-6">
                                    <label for="heading_font" class="cbh-form-label">Heading Font Family</label>
                                    <select id="heading_font" name="heading_font" class="cbh-select @error('heading_font') is-invalid @enderror" onchange="updateLivePreview()">
                                        @foreach ($supportedFonts as $fontVal => $fontLabel)
                                            <option value="{{ $fontVal }}" {{ $headingFont === $fontVal ? 'selected' : '' }}>{{ $fontLabel }}</option>
                                        @endforeach
                                    </select>
                                    @error('heading_font') <div class="cbh-form-error">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-12 col-md-6">
                                    <label for="body_font" class="cbh-form-label">Body Font Family</label>
                                    <select id="body_font" name="body_font" class="cbh-select @error('body_font') is-invalid @enderror" onchange="updateLivePreview()">
                                        @foreach ($supportedFonts as $fontVal => $fontLabel)
                                            <option value="{{ $fontVal }}" {{ $bodyFont === $fontVal ? 'selected' : '' }}>{{ $fontLabel }}</option>
                                        @endforeach
                                    </select>
                                    @error('body_font') <div class="cbh-form-error">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-12 col-md-4">
                                    <label for="base_font_size" class="cbh-form-label">Base Font Size</label>
                                    <input type="text" id="base_font_size" name="base_font_size" class="cbh-input font-monospace @error('base_font_size') is-invalid @enderror" value="{{ $baseFontSize }}" placeholder="16px">
                                    <div class="cbh-form-hint">e.g. 16px or 1rem (11px–32px)</div>
                                    @error('base_font_size') <div class="cbh-form-error">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-12 col-md-4">
                                    <label for="heading_font_size" class="cbh-form-label">Heading Font Size</label>
                                    <input type="text" id="heading_font_size" name="heading_font_size" class="cbh-input font-monospace @error('heading_font_size') is-invalid @enderror" value="{{ $headingFontSize }}" placeholder="40px">
                                    <div class="cbh-form-hint">e.g. 40px or 2.5rem (18px–96px)</div>
                                    @error('heading_font_size') <div class="cbh-form-error">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-12 col-md-4">
                                    <label for="line_height" class="cbh-form-label">Line Height</label>
                                    <input type="number" step="0.05" min="1.0" max="2.5" id="line_height" name="line_height" class="cbh-input font-monospace @error('line_height') is-invalid @enderror" value="{{ $lineHeight }}" oninput="updateLivePreview()">
                                    @error('line_height') <div class="cbh-form-error">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-12 col-md-4">
                                    <label for="font_weight" class="cbh-form-label">Body Font Weight</label>
                                    <select id="font_weight" name="font_weight" class="cbh-select @error('font_weight') is-invalid @enderror">
                                        @foreach (['300' => '300 (Light)', '400' => '400 (Regular)', '500' => '500 (Medium)', '600' => '600 (SemiBold)', '700' => '700 (Bold)'] as $wVal => $wLabel)
                                            <option value="{{ $wVal }}" {{ $fontWeight === $wVal ? 'selected' : '' }}>{{ $wLabel }}</option>
                                        @endforeach
                                    </select>
                                    @error('font_weight') <div class="cbh-form-error">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-12 col-md-4">
                                    <label for="heading_weight" class="cbh-form-label">Heading Font Weight</label>
                                    <select id="heading_weight" name="heading_weight" class="cbh-select @error('heading_weight') is-invalid @enderror">
                                        @foreach (['400' => '400 (Regular)', '500' => '500 (Medium)', '600' => '600 (SemiBold)', '700' => '700 (Bold)', '800' => '800 (ExtraBold)', '900' => '900 (Black)'] as $wVal => $wLabel)
                                            <option value="{{ $wVal }}" {{ $headingWeight === $wVal ? 'selected' : '' }}>{{ $wLabel }}</option>
                                        @endforeach
                                    </select>
                                    @error('heading_weight') <div class="cbh-form-error">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-12 col-md-4">
                                    <label for="letter_spacing" class="cbh-form-label">Letter Spacing</label>
                                    <input type="text" id="letter_spacing" name="letter_spacing" class="cbh-input font-monospace @error('letter_spacing') is-invalid @enderror" value="{{ $letterSpacing }}" placeholder="normal or 0.02em">
                                    @error('letter_spacing') <div class="cbh-form-error">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-12 col-md-4">
                                    <label for="text_alignment" class="cbh-form-label">Text Alignment</label>
                                    <select id="text_alignment" name="text_alignment" class="cbh-select @error('text_alignment') is-invalid @enderror">
                                        @foreach (['left' => 'Left', 'center' => 'Center', 'right' => 'Right', 'justify' => 'Justify'] as $aVal => $aLabel)
                                            <option value="{{ $aVal }}" {{ $textAlignment === $aVal ? 'selected' : '' }}>{{ $aLabel }}</option>
                                        @endforeach
                                    </select>
                                    @error('text_alignment') <div class="cbh-form-error">{{ $message }}</div> @enderror
                                </div>
                            </div>
                        </div>

                        {{-- 3. LOGO & FAVICON TAB --}}
                        <div class="tab-pane fade" id="tab-branding" role="tabpanel">
                            <div class="row g-4">
                                {{-- Website Logo --}}
                                <div class="col-12">
                                    <label for="logo" class="cbh-form-label">Brand Logo</label>
                                    <div class="row g-2 align-items-center mb-2">
                                        <div class="col-auto">
                                            <div style="width: 60px; height: 60px; border-radius: 8px; border: 1px solid var(--cbh-border); background: var(--cbh-neutral-100); display: flex; align-items: center; justify-content: center; overflow: hidden; padding: 4px;">
                                                <img id="logo_preview_thumb"
                                                     src="{{ $assetPreviewUrl($logo) }}"
                                                     alt="Logo Preview"
                                                     style="max-width: 100%; max-height: 100%; object-fit: contain; {{ $logo === '' ? 'display:none;' : '' }}"
                                                     onerror="this.style.display='none'; document.getElementById('logo_fallback_icon').style.display='block';">
                                                <i id="logo_fallback_icon" class="bi bi-image text-muted" style="font-size: 1.5rem; {{ $logo !== '' ? 'display:none;' : '' }}"></i>
                                            </div>
                                        </div>
                                        <div class="col">
                                            <div class="input-group">
                                                <input type="text"
                                                       id="logo"
                                                       name="logo"
                                                       class="cbh-input font-monospace @error('logo') is-invalid @enderror"
                                                       value="{{ $logo }}"
                                                       placeholder="storage/websites/{{ $website->id }}/media/logo.png"
                                                       oninput="onAssetPathChanged('logo', this.value)">
                                                @if ($mediaAssets->count() > 0)
                                                    <button type="button" class="cbh-btn cbh-btn-secondary" onclick="openMediaPicker('logo')">
                                                        <i class="bi bi-images me-1"></i> Library
                                                    </button>
                                                @endif
                                            </div>
                                            @error('logo') <div class="cbh-form-error">{{ $message }}</div> @enderror
                                        </div>
                                    </div>
                                    <div class="p-3 rounded bg-light border d-flex flex-column gap-2">
                                        <label for="logo_file" class="cbh-form-label mb-0" style="font-size: 0.82rem;">
                                            <i class="bi bi-cloud-arrow-up me-1"></i> Upload New Logo (PNG, JPG, WEBP, SVG, max 5MB)
                                        </label>
                                        <input type="file" id="logo_file" name="logo_file" class="form-control form-control-sm @error('logo_file') is-invalid @enderror" accept="image/png,image/jpeg,image/webp,image/svg+xml,image/gif" onchange="handleImageFilePreview(this, 'logo')">
                                        @error('logo_file') <div class="cbh-form-error">{{ $message }}</div> @enderror
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" value="1" id="remove_logo" name="remove_logo">
                                            <label class="form-check-label small text-danger" for="remove_logo">Remove current logo on save (falls back to site title)</label>
                                        </div>
                                    </div>
                                </div>

                                {{-- Website Favicon --}}
                                <div class="col-12">
                                    <label for="favicon" class="cbh-form-label">Browser Favicon</label>
                                    <div class="row g-2 align-items-center mb-2">
                                        <div class="col-auto">
                                            <div style="width: 48px; height: 48px; border-radius: 8px; border: 1px solid var(--cbh-border); background: var(--cbh-neutral-100); display: flex; align-items: center; justify-content: center; overflow: hidden; padding: 4px;">
                                                <img id="favicon_preview_thumb"
                                                     src="{{ $assetPreviewUrl($favicon) }}"
                                                     alt="Favicon Preview"
                                                     style="max-width: 100%; max-height: 100%; object-fit: contain; {{ $favicon === '' ? 'display:none;' : '' }}"
                                                     onerror="this.style.display='none'; document.getElementById('favicon_fallback_icon').style.display='block';">
                                                <i id="favicon_fallback_icon" class="bi bi-app-indicator text-muted" style="font-size: 1.25rem; {{ $favicon !== '' ? 'display:none;' : '' }}"></i>
                                            </div>
                                        </div>
                                        <div class="col">
                                            <div class="input-group">
                                                <input type="text"
                                                       id="favicon"
                                                       name="favicon"
                                                       class="cbh-input font-monospace @error('favicon') is-invalid @enderror"
                                                       value="{{ $favicon }}"
                                                       placeholder="storage/websites/{{ $website->id }}/media/favicon.png"
                                                       oninput="onAssetPathChanged('favicon', this.value)">
                                                @if ($mediaAssets->count() > 0)
                                                    <button type="button" class="cbh-btn cbh-btn-secondary" onclick="openMediaPicker('favicon')">
                                                        <i class="bi bi-images me-1"></i> Library
                                                    </button>
                                                @endif
                                            </div>
                                            @error('favicon') <div class="cbh-form-error">{{ $message }}</div> @enderror
                                        </div>
                                    </div>
                                    <div class="p-3 rounded bg-light border d-flex flex-column gap-2">
                                        <label for="favicon_file" class="cbh-form-label mb-0" style="font-size: 0.82rem;">
                                            <i class="bi bi-cloud-arrow-up me-1"></i> Upload New Favicon (PNG, ICO, SVG, JPG, WEBP, max 2MB)
                                        </label>
                                        <input type="file" id="favicon_file" name="favicon_file" class="form-control form-control-sm @error('favicon_file') is-invalid @enderror" accept="image/png,image/x-icon,image/vnd.microsoft.icon,image/svg+xml,image/jpeg,image/webp" onchange="handleImageFilePreview(this, 'favicon')">
                                        @error('favicon_file') <div class="cbh-form-error">{{ $message }}</div> @enderror
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" value="1" id="remove_favicon" name="remove_favicon">
                                            <label class="form-check-label small text-danger" for="remove_favicon">Remove current favicon on save</label>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        {{-- 4. BUTTONS TAB --}}
                        <div class="tab-pane fade" id="tab-buttons" role="tabpanel">
                            <div class="row g-3">
                                <div class="col-12 col-md-4">
                                    <label for="button_variant" class="cbh-form-label">Button Style Variant</label>
                                    <select id="button_variant" name="button_variant" class="cbh-select @error('button_variant') is-invalid @enderror" onchange="updateLivePreview()">
                                        <option value="solid" {{ $buttonVariant === 'solid' ? 'selected' : '' }}>Solid</option>
                                        <option value="outline" {{ $buttonVariant === 'outline' ? 'selected' : '' }}>Outline</option>
                                        <option value="ghost" {{ $buttonVariant === 'ghost' ? 'selected' : '' }}>Ghost</option>
                                    </select>
                                    @error('button_variant') <div class="cbh-form-error">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-12 col-md-4">
                                    <label for="button_style" class="cbh-form-label">Button Corner Preset</label>
                                    <select id="button_style" name="button_style" class="cbh-select @error('button_style') is-invalid @enderror" onchange="updateLivePreview()">
                                        <option value="pill" {{ $buttonStyle === 'pill' ? 'selected' : '' }}>Pill (9999px)</option>
                                        <option value="rounded" {{ $buttonStyle === 'rounded' ? 'selected' : '' }}>Rounded (10px)</option>
                                        <option value="square" {{ $buttonStyle === 'square' ? 'selected' : '' }}>Square (2px)</option>
                                    </select>
                                    @error('button_style') <div class="cbh-form-error">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-12 col-md-4">
                                    <label for="button_size" class="cbh-form-label">Button Size</label>
                                    <select id="button_size" name="button_size" class="cbh-select @error('button_size') is-invalid @enderror">
                                        <option value="sm" {{ $buttonSize === 'sm' ? 'selected' : '' }}>Small</option>
                                        <option value="md" {{ $buttonSize === 'md' ? 'selected' : '' }}>Medium (Default)</option>
                                        <option value="lg" {{ $buttonSize === 'lg' ? 'selected' : '' }}>Large</option>
                                    </select>
                                    @error('button_size') <div class="cbh-form-error">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-12 col-md-4">
                                    <label for="button_border_radius" class="cbh-form-label">Custom Border Radius</label>
                                    <input type="text" id="button_border_radius" name="button_border_radius" class="cbh-input font-monospace @error('button_border_radius') is-invalid @enderror" value="{{ $buttonBorderRadius }}" placeholder="10px" oninput="updateLivePreview()">
                                    @error('button_border_radius') <div class="cbh-form-error">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-12 col-md-4">
                                    <label for="button_padding" class="cbh-form-label">Button Padding</label>
                                    <input type="text" id="button_padding" name="button_padding" class="cbh-input font-monospace @error('button_padding') is-invalid @enderror" value="{{ $buttonPadding }}" placeholder="0.78rem 1.5rem">
                                    @error('button_padding') <div class="cbh-form-error">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-12 col-md-4">
                                    <label for="button_font_weight" class="cbh-form-label">Button Font Weight</label>
                                    <select id="button_font_weight" name="button_font_weight" class="cbh-select @error('button_font_weight') is-invalid @enderror">
                                        @foreach (['400' => '400', '500' => '500', '600' => '600', '700' => '700', '800' => '800'] as $bw)
                                            <option value="{{ $bw }}" {{ $buttonFontWeight === $bw ? 'selected' : '' }}>{{ $bw }}</option>
                                        @endforeach
                                    </select>
                                    @error('button_font_weight') <div class="cbh-form-error">{{ $message }}</div> @enderror
                                </div>

                                @foreach ([
                                    ['key' => 'button_bg_color', 'label' => 'Button Background Color', 'val' => $buttonBgColor],
                                    ['key' => 'button_text_color', 'label' => 'Button Text Color', 'val' => $buttonTextColor],
                                    ['key' => 'button_border_color', 'label' => 'Button Border Color', 'val' => $buttonBorderColor],
                                    ['key' => 'button_hover_bg_color', 'label' => 'Hover Background Color', 'val' => $buttonHoverBgColor],
                                    ['key' => 'button_hover_text_color', 'label' => 'Hover Text Color', 'val' => $buttonHoverTextColor],
                                ] as $bc)
                                    <div class="col-12 col-md-6">
                                        <label for="{{ $bc['key'] }}" class="cbh-form-label">{{ $bc['label'] }}</label>
                                        <div class="input-group">
                                            <input type="color" class="form-control form-control-color" id="{{ $bc['key'] }}_picker" value="{{ preg_match('/^#[a-fA-F0-9]{6}$/', $bc['val']) ? $bc['val'] : '#2563eb' }}" oninput="syncColorInput('{{ $bc['key'] }}_picker', '{{ $bc['key'] }}')">
                                            <input type="text" id="{{ $bc['key'] }}" name="{{ $bc['key'] }}" class="cbh-input font-monospace @error($bc['key']) is-invalid @enderror" value="{{ $bc['val'] }}" oninput="syncColorPicker('{{ $bc['key'] }}', '{{ $bc['key'] }}_picker')">
                                        </div>
                                        @error($bc['key']) <div class="cbh-form-error">{{ $message }}</div> @enderror
                                    </div>
                                @endforeach
                            </div>
                        </div>

                        {{-- 5. LAYOUT TAB --}}
                        <div class="tab-pane fade" id="tab-layout" role="tabpanel">
                            <div class="row g-3">
                                <div class="col-12 col-md-4">
                                    <label for="layout_mode" class="cbh-form-label">Container Mode</label>
                                    <select id="layout_mode" name="layout_mode" class="cbh-select @error('layout_mode') is-invalid @enderror">
                                        <option value="boxed" {{ $layoutMode === 'boxed' ? 'selected' : '' }}>Boxed</option>
                                        <option value="fluid" {{ $layoutMode === 'fluid' ? 'selected' : '' }}>Fluid</option>
                                        <option value="narrow" {{ $layoutMode === 'narrow' ? 'selected' : '' }}>Narrow</option>
                                    </select>
                                    @error('layout_mode') <div class="cbh-form-error">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-12 col-md-4">
                                    <label for="container_width" class="cbh-form-label">Container Width</label>
                                    <input type="text" id="container_width" name="container_width" class="cbh-input font-monospace @error('container_width') is-invalid @enderror" value="{{ $containerWidth }}" placeholder="1200px">
                                    <div class="cbh-form-hint">640px–1920px</div>
                                    @error('container_width') <div class="cbh-form-error">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-12 col-md-4">
                                    <label for="content_max_width" class="cbh-form-label">Content Max Width</label>
                                    <input type="text" id="content_max_width" name="content_max_width" class="cbh-input font-monospace @error('content_max_width') is-invalid @enderror" value="{{ $contentMaxWidth }}" placeholder="1120px">
                                    <div class="cbh-form-hint">540px–1920px</div>
                                    @error('content_max_width') <div class="cbh-form-error">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-12 col-md-4">
                                    <label for="section_spacing" class="cbh-form-label">Section Spacing</label>
                                    <input type="text" id="section_spacing" name="section_spacing" class="cbh-input font-monospace @error('section_spacing') is-invalid @enderror" value="{{ $sectionSpacing }}" placeholder="4rem">
                                    @error('section_spacing') <div class="cbh-form-error">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-12 col-md-4">
                                    <label for="section_padding" class="cbh-form-label">Section Padding</label>
                                    <input type="text" id="section_padding" name="section_padding" class="cbh-input font-monospace @error('section_padding') is-invalid @enderror" value="{{ $sectionPadding }}" placeholder="2.5rem">
                                    @error('section_padding') <div class="cbh-form-error">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-12 col-md-4">
                                    <label for="header_height" class="cbh-form-label">Header Height</label>
                                    <input type="text" id="header_height" name="header_height" class="cbh-input font-monospace @error('header_height') is-invalid @enderror" value="{{ $headerHeight }}" placeholder="72px">
                                    @error('header_height') <div class="cbh-form-error">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-12 col-md-4">
                                    <label for="content_alignment" class="cbh-form-label">Content Alignment</label>
                                    <select id="content_alignment" name="content_alignment" class="cbh-select @error('content_alignment') is-invalid @enderror">
                                        @foreach (['left' => 'Left', 'center' => 'Center', 'right' => 'Right'] as $caVal => $caLabel)
                                            <option value="{{ $caVal }}" {{ $contentAlignment === $caVal ? 'selected' : '' }}>{{ $caLabel }}</option>
                                        @endforeach
                                    </select>
                                    @error('content_alignment') <div class="cbh-form-error">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-12 col-md-4">
                                    <label for="column_layout" class="cbh-form-label">Grid Column Layout</label>
                                    <select id="column_layout" name="column_layout" class="cbh-select @error('column_layout') is-invalid @enderror">
                                        <option value="auto" {{ $columnLayout === 'auto' ? 'selected' : '' }}>Auto Responsive</option>
                                        <option value="1" {{ $columnLayout === '1' ? 'selected' : '' }}>1 Column</option>
                                        <option value="2" {{ $columnLayout === '2' ? 'selected' : '' }}>2 Columns</option>
                                        <option value="3" {{ $columnLayout === '3' ? 'selected' : '' }}>3 Columns</option>
                                        <option value="4" {{ $columnLayout === '4' ? 'selected' : '' }}>4 Columns</option>
                                    </select>
                                    @error('column_layout') <div class="cbh-form-error">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-12 col-md-4">
                                    <label for="card_radius" class="cbh-form-label">Global Border Radius</label>
                                    <input type="text" id="card_radius" name="card_radius" class="cbh-input font-monospace @error('card_radius') is-invalid @enderror" value="{{ $cardRadius }}" placeholder="12px" oninput="updateLivePreview()">
                                    @error('card_radius') <div class="cbh-form-error">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-12 col-md-4">
                                    <label for="spacing_scale" class="cbh-form-label">Global Spacing Scale</label>
                                    <select id="spacing_scale" name="spacing_scale" class="cbh-select @error('spacing_scale') is-invalid @enderror">
                                        @foreach (['compact' => 'Compact (0.82x)', 'normal' => 'Normal (1.0x)', 'relaxed' => 'Relaxed (1.2x)', 'spacious' => 'Spacious (1.4x)'] as $ssVal => $ssLabel)
                                            <option value="{{ $ssVal }}" {{ $spacingScale === $ssVal ? 'selected' : '' }}>{{ $ssLabel }}</option>
                                        @endforeach
                                    </select>
                                    @error('spacing_scale') <div class="cbh-form-error">{{ $message }}</div> @enderror
                                </div>
                            </div>
                        </div>

                        {{-- 6. NAVBAR TAB --}}
                        <div class="tab-pane fade" id="tab-navbar" role="tabpanel">
                            <div class="row g-3">
                                <div class="col-12 col-md-4">
                                    <label for="navbar_style" class="cbh-form-label">Navbar Style</label>
                                    <select id="navbar_style" name="navbar_style" class="cbh-select @error('navbar_style') is-invalid @enderror">
                                        <option value="sticky" {{ $navbarStyle === 'sticky' ? 'selected' : '' }}>Sticky</option>
                                        <option value="standard" {{ $navbarStyle === 'standard' ? 'selected' : '' }}>Standard</option>
                                        <option value="transparent" {{ $navbarStyle === 'transparent' ? 'selected' : '' }}>Transparent</option>
                                    </select>
                                    @error('navbar_style') <div class="cbh-form-error">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-12 col-md-4">
                                    <label for="navbar_position" class="cbh-form-label">Navbar Position</label>
                                    <select id="navbar_position" name="navbar_position" class="cbh-select @error('navbar_position') is-invalid @enderror">
                                        <option value="sticky" {{ $navbarPosition === 'sticky' ? 'selected' : '' }}>Sticky</option>
                                        <option value="static" {{ $navbarPosition === 'static' ? 'selected' : '' }}>Static</option>
                                        <option value="fixed" {{ $navbarPosition === 'fixed' ? 'selected' : '' }}>Fixed</option>
                                        <option value="relative" {{ $navbarPosition === 'relative' ? 'selected' : '' }}>Relative</option>
                                    </select>
                                    @error('navbar_position') <div class="cbh-form-error">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-12 col-md-4 d-flex align-items-end">
                                    <div class="form-check form-switch mb-2">
                                        <input type="hidden" name="navbar_sticky" value="0">
                                        <input class="form-check-input" type="checkbox" role="switch" id="navbar_sticky" name="navbar_sticky" value="1" {{ in_array($navbarSticky, ['1', 'true', 'on'], true) ? 'checked' : '' }}>
                                        <label class="form-check-label fw-semibold" for="navbar_sticky">Sticky Navbar</label>
                                    </div>
                                </div>

                                <div class="col-12 col-md-4">
                                    <label for="navbar_height" class="cbh-form-label">Navbar Height</label>
                                    <input type="text" id="navbar_height" name="navbar_height" class="cbh-input font-monospace @error('navbar_height') is-invalid @enderror" value="{{ $navbarHeight }}" placeholder="72px">
                                    @error('navbar_height') <div class="cbh-form-error">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-12 col-md-4">
                                    <label for="navbar_border_shadow" class="cbh-form-label">Border &amp; Shadow</label>
                                    <select id="navbar_border_shadow" name="navbar_border_shadow" class="cbh-select @error('navbar_border_shadow') is-invalid @enderror">
                                        <option value="none" {{ $navbarBorderShadow === 'none' ? 'selected' : '' }}>None</option>
                                        <option value="border" {{ $navbarBorderShadow === 'border' ? 'selected' : '' }}>Bottom Border</option>
                                        <option value="shadow" {{ $navbarBorderShadow === 'shadow' ? 'selected' : '' }}>Elevation Shadow</option>
                                        <option value="both" {{ $navbarBorderShadow === 'both' ? 'selected' : '' }}>Border + Shadow</option>
                                    </select>
                                    @error('navbar_border_shadow') <div class="cbh-form-error">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-12 col-md-4">
                                    <label for="mobile_menu_style" class="cbh-form-label">Mobile Menu Appearance</label>
                                    <select id="mobile_menu_style" name="mobile_menu_style" class="cbh-select @error('mobile_menu_style') is-invalid @enderror">
                                        <option value="dropdown" {{ $mobileMenuStyle === 'dropdown' ? 'selected' : '' }}>Dropdown</option>
                                        <option value="drawer" {{ $mobileMenuStyle === 'drawer' ? 'selected' : '' }}>Slide Drawer</option>
                                        <option value="fullscreen" {{ $mobileMenuStyle === 'fullscreen' ? 'selected' : '' }}>Fullscreen Overlay</option>
                                    </select>
                                    @error('mobile_menu_style') <div class="cbh-form-error">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-12 col-md-6">
                                    <label for="logo_alignment" class="cbh-form-label">Logo Alignment</label>
                                    <select id="logo_alignment" name="logo_alignment" class="cbh-select @error('logo_alignment') is-invalid @enderror">
                                        <option value="left" {{ $logoAlignment === 'left' ? 'selected' : '' }}>Left</option>
                                        <option value="center" {{ $logoAlignment === 'center' ? 'selected' : '' }}>Center</option>
                                        <option value="right" {{ $logoAlignment === 'right' ? 'selected' : '' }}>Right</option>
                                    </select>
                                    @error('logo_alignment') <div class="cbh-form-error">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-12 col-md-6">
                                    <label for="nav_alignment" class="cbh-form-label">Navigation Links Alignment</label>
                                    <select id="nav_alignment" name="nav_alignment" class="cbh-select @error('nav_alignment') is-invalid @enderror">
                                        <option value="left" {{ $navAlignment === 'left' ? 'selected' : '' }}>Left</option>
                                        <option value="center" {{ $navAlignment === 'center' ? 'selected' : '' }}>Center</option>
                                        <option value="right" {{ $navAlignment === 'right' ? 'selected' : '' }}>Right</option>
                                    </select>
                                    @error('nav_alignment') <div class="cbh-form-error">{{ $message }}</div> @enderror
                                </div>

                                @foreach ([
                                    ['key' => 'navbar_bg_color', 'label' => 'Navbar Background Color', 'val' => $navbarBgColor],
                                    ['key' => 'navbar_text_color', 'label' => 'Navbar Text Color', 'val' => $navbarTextColor],
                                    ['key' => 'navbar_link_color', 'label' => 'Navbar Link Color', 'val' => $navbarLinkColor],
                                    ['key' => 'navbar_hover_color', 'label' => 'Navbar Hover Color', 'val' => $navbarHoverColor],
                                    ['key' => 'navbar_active_color', 'label' => 'Navbar Active Link Color', 'val' => $navbarActiveColor],
                                ] as $nc)
                                    <div class="col-12 col-md-6">
                                        <label for="{{ $nc['key'] }}" class="cbh-form-label">{{ $nc['label'] }}</label>
                                        <div class="input-group">
                                            <input type="color" class="form-control form-control-color" id="{{ $nc['key'] }}_picker" value="{{ preg_match('/^#[a-fA-F0-9]{6}$/', $nc['val']) ? $nc['val'] : '#ffffff' }}" oninput="syncColorInput('{{ $nc['key'] }}_picker', '{{ $nc['key'] }}')">
                                            <input type="text" id="{{ $nc['key'] }}" name="{{ $nc['key'] }}" class="cbh-input font-monospace @error($nc['key']) is-invalid @enderror" value="{{ $nc['val'] }}" oninput="syncColorPicker('{{ $nc['key'] }}', '{{ $nc['key'] }}_picker')">
                                        </div>
                                        @error($nc['key']) <div class="cbh-form-error">{{ $message }}</div> @enderror
                                    </div>
                                @endforeach
                            </div>
                        </div>

                        {{-- 7. BACKGROUND TAB --}}
                        <div class="tab-pane fade" id="tab-background" role="tabpanel">
                            <div class="row g-3">
                                <div class="col-12">
                                    <label for="background_image" class="cbh-form-label">Global Background Image</label>
                                    <div class="row g-2 align-items-center mb-2">
                                        <div class="col-auto">
                                            <div style="width: 72px; height: 52px; border-radius: 8px; border: 1px solid var(--cbh-border); background: var(--cbh-neutral-100); display: flex; align-items: center; justify-content: center; overflow: hidden;">
                                                <img id="background_image_preview_thumb"
                                                     src="{{ $assetPreviewUrl($backgroundImage) }}"
                                                     alt="Background Preview"
                                                     style="width: 100%; height: 100%; object-fit: cover; {{ $backgroundImage === '' ? 'display:none;' : '' }}"
                                                     onerror="this.style.display='none'; document.getElementById('background_image_fallback_icon').style.display='block';">
                                                <i id="background_image_fallback_icon" class="bi bi-card-image text-muted" style="font-size: 1.4rem; {{ $backgroundImage !== '' ? 'display:none;' : '' }}"></i>
                                            </div>
                                        </div>
                                        <div class="col">
                                            <div class="input-group">
                                                <input type="text" id="background_image" name="background_image" class="cbh-input font-monospace @error('background_image') is-invalid @enderror" value="{{ $backgroundImage }}" placeholder="storage/websites/{{ $website->id }}/media/background.jpg" oninput="onAssetPathChanged('background_image', this.value)">
                                                @if ($mediaAssets->count() > 0)
                                                    <button type="button" class="cbh-btn cbh-btn-secondary" onclick="openMediaPicker('background_image')">
                                                        <i class="bi bi-images me-1"></i> Library
                                                    </button>
                                                @endif
                                            </div>
                                            @error('background_image') <div class="cbh-form-error">{{ $message }}</div> @enderror
                                        </div>
                                    </div>
                                    <div class="p-3 rounded bg-light border d-flex flex-column gap-2">
                                        <label for="background_image_file" class="cbh-form-label mb-0" style="font-size: 0.82rem;">
                                            <i class="bi bi-cloud-arrow-up me-1"></i> Upload Background Image (PNG, JPG, WEBP, GIF, max 8MB)
                                        </label>
                                        <input type="file" id="background_image_file" name="background_image_file" class="form-control form-control-sm @error('background_image_file') is-invalid @enderror" accept="image/png,image/jpeg,image/webp,image/gif" onchange="handleImageFilePreview(this, 'background_image')">
                                        @error('background_image_file') <div class="cbh-form-error">{{ $message }}</div> @enderror
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" value="1" id="remove_background_image" name="remove_background_image">
                                            <label class="form-check-label small text-danger" for="remove_background_image">Remove background image on save</label>
                                        </div>
                                    </div>
                                </div>

                                <div class="col-12 col-md-4">
                                    <label for="background_position" class="cbh-form-label">Background Position</label>
                                    <select id="background_position" name="background_position" class="cbh-select">
                                        @foreach (['center center', 'top center', 'bottom center', 'left center', 'right center', 'top left', 'top right', 'bottom left', 'bottom right'] as $pos)
                                            <option value="{{ $pos }}" {{ $backgroundPosition === $pos ? 'selected' : '' }}>{{ ucwords($pos) }}</option>
                                        @endforeach
                                    </select>
                                </div>

                                <div class="col-12 col-md-4">
                                    <label for="background_size" class="cbh-form-label">Background Size</label>
                                    <select id="background_size" name="background_size" class="cbh-select">
                                        @foreach (['cover' => 'Cover', 'contain' => 'Contain', 'auto' => 'Auto'] as $szVal => $szLabel)
                                            <option value="{{ $szVal }}" {{ $backgroundSize === $szVal ? 'selected' : '' }}>{{ $szLabel }}</option>
                                        @endforeach
                                    </select>
                                </div>

                                <div class="col-12 col-md-4">
                                    <label for="background_repeat" class="cbh-form-label">Background Repeat</label>
                                    <select id="background_repeat" name="background_repeat" class="cbh-select">
                                        @foreach (['no-repeat' => 'No Repeat', 'repeat' => 'Repeat', 'repeat-x' => 'Repeat X', 'repeat-y' => 'Repeat Y'] as $repVal => $repLabel)
                                            <option value="{{ $repVal }}" {{ $backgroundRepeat === $repVal ? 'selected' : '' }}>{{ $repLabel }}</option>
                                        @endforeach
                                    </select>
                                </div>

                                <div class="col-12 col-md-4">
                                    <label for="background_attachment" class="cbh-form-label">Background Attachment</label>
                                    <select id="background_attachment" name="background_attachment" class="cbh-select">
                                        <option value="scroll" {{ $backgroundAttachment === 'scroll' ? 'selected' : '' }}>Scroll</option>
                                        <option value="fixed" {{ $backgroundAttachment === 'fixed' ? 'selected' : '' }}>Fixed (Parallax)</option>
                                    </select>
                                </div>

                                <div class="col-12 col-md-4">
                                    <label for="background_overlay_color" class="cbh-form-label">Overlay Color</label>
                                    <div class="input-group">
                                        <input type="color" class="form-control form-control-color" id="background_overlay_color_picker" value="{{ preg_match('/^#[a-fA-F0-9]{6}$/', $backgroundOverlayColor) ? $backgroundOverlayColor : '#0f172a' }}" oninput="syncColorInput('background_overlay_color_picker', 'background_overlay_color')">
                                        <input type="text" id="background_overlay_color" name="background_overlay_color" class="cbh-input font-monospace" value="{{ $backgroundOverlayColor }}" oninput="syncColorPicker('background_overlay_color', 'background_overlay_color_picker')">
                                    </div>
                                </div>

                                <div class="col-12 col-md-4">
                                    <label for="background_overlay_opacity" class="cbh-form-label">Overlay Opacity (0–1)</label>
                                    <input type="number" step="0.05" min="0" max="1" id="background_overlay_opacity" name="background_overlay_opacity" class="cbh-input font-monospace" value="{{ $backgroundOverlayOpacity }}">
                                </div>
                            </div>
                        </div>

                        {{-- 8. CUSTOM CSS TAB --}}
                        <div class="tab-pane fade" id="tab-css" role="tabpanel">
                            <div class="alert alert-light border small mb-3">
                                <strong>Override Precedence &amp; Isolation:</strong> Custom CSS is loaded after the active theme and template stylesheets exclusively on this website's public pages. It never affects the admin console or other websites. HTML tags, <code>&lt;script&gt;</code>, <code>javascript:</code>, and <code>@import</code> rules are rejected for security.
                            </div>
                            <label for="custom_css" class="cbh-form-label">Custom CSS Overrides (max 20,000 characters)</label>
                            <textarea id="custom_css"
                                      name="custom_css"
                                      class="cbh-input font-monospace @error('custom_css') is-invalid @enderror"
                                      rows="10"
                                      placeholder="/* Example: .cbh-hero-title { text-shadow: 0 2px 12px rgba(0,0,0,0.12); } */">{{ $customCss }}</textarea>
                            @error('custom_css')
                                <div class="cbh-form-error">{{ $message }}</div>
                            @enderror
                        </div>

                    </div>
                </div>

                <div class="cbh-card-footer bg-light border-top p-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <button type="button" class="cbh-btn cbh-btn-secondary" onclick="resetFormToDefaults()">
                        <i class="bi bi-arrow-counterclockwise me-1"></i> Reset to Default
                    </button>
                    <div class="d-flex align-items-center gap-2">
                        <span class="text-muted small d-none d-sm-inline">Changes apply immediately after saving</span>
                        <button type="submit" class="cbh-btn cbh-btn-primary">
                            <i class="bi bi-check-lg me-1"></i> Save Changes
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Media Picker Modal --}}
@if ($mediaAssets->count() > 0)
    <div class="modal fade" id="mediaPickerModal" tabindex="-1" aria-labelledby="mediaPickerModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content" style="border-radius:12px;border-color:var(--cbh-border);">
                <div class="modal-header" style="border-bottom:1px solid var(--cbh-border);padding:1.25rem 1.5rem 1rem;">
                    <h5 class="modal-title" id="mediaPickerModalLabel" style="font-size:1rem;font-weight:700;">
                        <i class="bi bi-images me-1 text-primary"></i>
                        Select Asset from Media Library
                    </h5>
                    <button type="button" class="btn-close btn-sm" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" style="padding:1.25rem 1.5rem;">
                    <p class="text-muted small mb-3">Click an image to apply it to the selected customization field.</p>
                    <div class="row g-3">
                        @foreach ($mediaAssets as $mediaItem)
                            <div class="col-4 col-sm-3 col-md-2">
                                <div class="media-picker-card p-1 rounded border text-center"
                                     style="cursor: pointer; transition: all 0.15s ease;"
                                     onclick="selectMediaAsset('storage/{{ $mediaItem->file_path }}', '{{ route('media.file', $mediaItem) }}')">
                                    <div style="height: 70px; display: flex; align-items: center; justify-content: center; background: var(--cbh-neutral-50); border-radius: 6px; overflow: hidden;">
                                        <img src="{{ route('media.file', $mediaItem) }}" alt="{{ $mediaItem->file_name }}" style="max-height: 100%; max-width: 100%; object-fit: contain;">
                                    </div>
                                    <div class="small font-monospace text-truncate mt-1" style="font-size: 0.7rem;" title="{{ $mediaItem->file_name }}">
                                        {{ $mediaItem->file_name }}
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
                <div class="modal-footer" style="border-top:1px solid var(--cbh-border);padding:0.75rem 1.5rem;">
                    <button type="button" class="cbh-btn cbh-btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
@endif

{{-- Reset to Default Confirmation Modal (Server-side reset) --}}
<div class="modal fade" id="confirmResetModal" tabindex="-1" aria-labelledby="confirmResetModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="border-radius:12px;border-color:var(--cbh-border);">
            <div class="modal-header" style="border-bottom:1px solid var(--cbh-border);padding:1.25rem 1.5rem 1rem;">
                <h5 class="modal-title" id="confirmResetModalLabel" style="font-size:1rem;font-weight:700;color:#b91c1c;display:flex;align-items:center;gap:0.5rem;">
                    <i class="bi bi-arrow-counterclockwise"></i>
                    Reset Stored Theme Settings
                </h5>
                <button type="button" class="btn-close btn-sm" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST" action="{{ route('websites.theme.settings.reset', $website) }}">
                @csrf
                <input type="hidden" name="theme_id" value="{{ $activeTheme?->id ?? ($allThemes->first()?->id ?? 1) }}">
                <div class="modal-body" style="padding:1rem 1.5rem;">
                    <p style="margin:0 0 0.5rem;font-size:0.9rem;">
                        Are you sure you want to reset all stored customization settings for <strong>{{ $website->website_name }}</strong> to theme defaults?
                    </p>
                    <p style="font-size:0.82rem;color:var(--cbh-neutral-500);margin:0;">
                        This will overwrite stored colors, typography, branding, button styles, layout, navbar, background, and custom CSS with default theme values.
                    </p>
                </div>
                <div class="modal-footer" style="border-top:1px solid var(--cbh-border);padding:1rem 1.5rem;gap:0.5rem;">
                    <button type="button" class="cbh-btn cbh-btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="cbh-btn cbh-btn-primary" style="background:#dc2626;border-color:#dc2626;">
                        <i class="bi bi-arrow-counterclockwise me-1"></i>
                        Confirm Reset
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    const defaultSettings = @json($defaultAppearance);
    let activeMediaTarget = 'logo';

    function openMediaPicker(targetKey) {
        activeMediaTarget = targetKey;
        const modalEl = document.getElementById('mediaPickerModal');
        if (modalEl && window.bootstrap) {
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }
    }

    function selectMediaAsset(storagePath, previewUrl) {
        const input = document.getElementById(activeMediaTarget);
        if (input) {
            input.value = storagePath;
            onAssetPathChanged(activeMediaTarget, previewUrl);
        }
        const modalEl = document.getElementById('mediaPickerModal');
        if (modalEl && window.bootstrap) {
            const modal = bootstrap.Modal.getInstance(modalEl);
            if (modal) modal.hide();
        }
    }

    function syncColorInput(pickerId, textId) {
        const picker = document.getElementById(pickerId);
        const text = document.getElementById(textId);
        if (picker && text) {
            text.value = picker.value;
            updateLivePreview();
        }
    }

    function syncColorPicker(textId, pickerId) {
        const text = document.getElementById(textId);
        const picker = document.getElementById(pickerId);
        if (text && picker && /^#([a-fA-F0-9]{6})$/.test(text.value)) {
            picker.value = text.value;
        }
        updateLivePreview();
    }

    function onAssetPathChanged(fieldKey, value) {
        const thumb = document.getElementById(fieldKey + '_preview_thumb');
        const fallback = document.getElementById(fieldKey + '_fallback_icon');
        const url = value && (value.startsWith('http') || value.startsWith('/') || value.startsWith('data:'))
            ? value
            : (value ? '{{ asset('') }}' + value : '');

        if (thumb) {
            if (url) {
                thumb.src = url;
                thumb.style.display = 'block';
                if (fallback) fallback.style.display = 'none';
            } else {
                thumb.style.display = 'none';
                if (fallback) fallback.style.display = 'block';
            }
        }

        if (fieldKey === 'logo') {
            const previewImg = document.getElementById('preview_logo_img');
            const previewFallback = document.getElementById('preview_logo_fallback');
            if (previewImg) {
                if (url) {
                    previewImg.src = url;
                    previewImg.style.display = 'inline-block';
                    if (previewFallback) previewFallback.style.display = 'none';
                } else {
                    previewImg.style.display = 'none';
                    if (previewFallback) previewFallback.style.display = 'inline-flex';
                }
            }
        }
    }

    function handleImageFilePreview(input, fieldKey) {
        if (input.files && input.files[0]) {
            const reader = new FileReader();
            reader.onload = function (e) {
                onAssetPathChanged(fieldKey, e.target.result);
            };
            reader.readAsDataURL(input.files[0]);
        }
    }

    function resetFormToDefaults() {
        if (!defaultSettings) return;

        Object.entries(defaultSettings).forEach(([key, val]) => {
            const input = document.getElementById(key);
            if (input) {
                if (input.type === 'checkbox') {
                    input.checked = val === '1' || val === true;
                } else {
                    input.value = val ?? '';
                }
            }
            const picker = document.getElementById(key + '_picker');
            if (picker && typeof val === 'string' && /^#[a-fA-F0-9]{6}$/.test(val)) {
                picker.value = val;
            }
        });

        ['logo_file', 'favicon_file', 'background_image_file'].forEach((id) => {
            const el = document.getElementById(id);
            if (el) el.value = '';
        });

        onAssetPathChanged('logo', defaultSettings.logo || '');
        onAssetPathChanged('favicon', defaultSettings.favicon || '');
        onAssetPathChanged('background_image', defaultSettings.background_image || '');
        updateLivePreview();

        const banner = document.getElementById('reset-alert-banner');
        if (banner) {
            banner.classList.remove('d-none');
            banner.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
    }

    function updateLivePreview() {
        const val = (id, fallback) => document.getElementById(id)?.value || fallback;

        const primary = val('primary_color', '#2563eb');
        const accent = val('accent_color', '#06b6d4');
        const bg = val('background_color', '#f8fafc');
        const surface = val('surface_color', '#ffffff');
        const text = val('text_color', '#0f172a');
        const muted = val('muted_color', '#475569');
        const border = val('border_color', '#e2e8f0');
        const headingFont = val('heading_font', 'Plus Jakarta Sans');
        const bodyFont = val('body_font', 'Inter');
        const lineHeight = val('line_height', '1.65');
        const cardRadius = val('card_radius', '12px');
        const btnBg = val('button_bg_color', primary);
        const btnText = val('button_text_color', '#ffffff');
        const btnBorder = val('button_border_color', primary);
        const btnVariant = val('button_variant', 'solid');
        const btnStyle = val('button_style', 'rounded');
        const btnRadius = val('button_border_radius', btnStyle === 'pill' ? '9999px' : (btnStyle === 'square' ? '2px' : '10px'));
        const navBg = val('navbar_bg_color', surface);
        const navText = val('navbar_text_color', text);

        const container = document.getElementById('theme_preview_container');
        if (container) {
            container.style.backgroundColor = bg;
            container.style.color = text;
            container.style.fontFamily = `'${bodyFont}', sans-serif`;
            container.style.borderColor = border;
        }

        const panel = document.getElementById('preview_surface_panel');
        if (panel) {
            panel.style.backgroundColor = surface;
            panel.style.borderRadius = cardRadius;
            panel.style.borderColor = border;
        }

        const nav = document.getElementById('preview_navbar');
        if (nav) {
            nav.style.backgroundColor = navBg;
            nav.style.color = navText;
            nav.style.borderColor = border;
        }

        const siteName = document.getElementById('preview_site_name');
        if (siteName) siteName.style.color = navText;

        const heading = document.getElementById('preview_heading');
        if (heading) {
            heading.style.color = text;
            heading.style.fontFamily = `'${headingFont}', serif`;
        }

        const mutedCopy = document.getElementById('preview_muted_copy');
        if (mutedCopy) {
            mutedCopy.style.color = muted;
            mutedCopy.style.lineHeight = lineHeight;
        }

        const badge = document.getElementById('preview_accent_badge');
        if (badge) badge.style.backgroundColor = accent;

        const primaryBtn = document.getElementById('preview_primary_btn');
        if (primaryBtn) {
            primaryBtn.style.borderRadius = btnRadius;
            if (btnVariant === 'solid') {
                primaryBtn.style.background = btnBg;
                primaryBtn.style.color = btnText;
                primaryBtn.style.borderColor = btnBorder;
            } else if (btnVariant === 'outline') {
                primaryBtn.style.background = 'transparent';
                primaryBtn.style.color = btnBg;
                primaryBtn.style.borderColor = btnBorder;
            } else {
                primaryBtn.style.background = 'transparent';
                primaryBtn.style.color = btnBg;
                primaryBtn.style.borderColor = 'transparent';
            }
        }

        const secBtn = document.getElementById('preview_secondary_btn');
        if (secBtn) {
            secBtn.style.borderColor = border;
            secBtn.style.color = text;
            secBtn.style.borderRadius = btnRadius;
        }
    }
</script>
@endsection
