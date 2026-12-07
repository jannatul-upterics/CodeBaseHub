<?php

namespace App\Services;

use App\Http\Middleware\TenantConnection;
use App\Models\Metadata;
use App\Models\Setting;
use App\Models\Website;
use Illuminate\Support\Facades\Cache;

class PublicSitePayloadService
{
    public function __construct(
        protected StyleResolverService $styleResolver
    ) {}

    /**
     * Build and cache the complete public site payload for a verified active website.
     *
     * @return array<string, mixed>
     */
    public function buildSitePayload(Website $website): array
    {
        $cacheKey = $this->cacheKey((int) $website->id, 'site');

        return Cache::remember($cacheKey, now()->addMinutes(10), function () use ($website): array {
            $resolved = $this->styleResolver->resolveForWebsite($website);
            $theme = $this->buildThemePayload($resolved);
            $settings = $this->buildSettingsPayload($website);
            $seo = $this->buildSeoPayload($website, $resolved);

            return [
                'website' => [
                    'name' => $website->website_name,
                    'description' => $website->description,
                    'domain' => $website->domain,
                    'protocol' => $website->protocol,
                    'url' => $website->url,
                ],
                'theme' => $theme,
                'settings' => $settings,
                'seo' => $seo,
                'assets' => [
                    'logo' => $resolved['branding']['logo_url'] ?? null,
                    'favicon' => $resolved['branding']['favicon_url'] ?? null,
                ],
            ];
        });
    }

    /**
     * Build and cache the public theme configuration payload for a website.
     *
     * @return array<string, mixed>
     */
    public function getThemePayload(Website $website): array
    {
        $sitePayload = $this->buildSitePayload($website);

        return (array) ($sitePayload['theme'] ?? []);
    }

    /**
     * Build and cache the public settings payload (with website/SEO/assets context).
     *
     * @return array<string, mixed>
     */
    public function getSettingsPayload(Website $website): array
    {
        $sitePayload = $this->buildSitePayload($website);

        return [
            'website' => $sitePayload['website'] ?? [],
            'settings' => $sitePayload['settings'] ?? [],
            'seo' => $sitePayload['seo'] ?? [],
            'assets' => $sitePayload['assets'] ?? [],
        ];
    }

    /**
     * Invalidate all cached public API responses for a website.
     */
    public function invalidateWebsiteCache(?int $websiteId): void
    {
        if (! $websiteId) {
            return;
        }

        $versionKey = $this->versionKey($websiteId);
        $currentVersion = (int) Cache::get($versionKey, 1);
        Cache::put($versionKey, $currentVersion + 1, now()->addDay());
    }

    /**
     * Cast a persisted setting string to its declared runtime PHP type.
     */
    public function castSettingValue(?string $value, ?string $type): mixed
    {
        $normalizedType = strtolower(trim((string) ($type ?: 'string')));

        if ($value === null || $normalizedType === 'null') {
            return null;
        }

        return match ($normalizedType) {
            'boolean', 'bool' => in_array(strtolower(trim($value)), ['1', 'true', 'yes', 'on'], true),
            'integer', 'int' => (int) $value,
            'float', 'double', 'number' => (float) $value,
            'json', 'array' => $this->decodeJsonSetting($value),
            default => $value,
        };
    }

    /**
     * Determine whether a setting key is strictly internal/sensitive and must never be publicly exposed.
     */
    public function isSensitiveSettingKey(string $key): bool
    {
        if ($key === 'provisioning_error' || str_starts_with($key, 'sync_') || str_starts_with($key, 'private_')) {
            return true;
        }

        return (bool) preg_match('/(secret|token|password|private_key|api_key|webhook)/i', $key);
    }

    /**
     * Build sanitized theme structure from resolved tokens and component styles.
     *
     * @param  array<string, mixed>  $resolved
     * @return array<string, mixed>
     */
    protected function buildThemePayload(array $resolved): array
    {
        $rawCustomCss = (string) ($resolved['custom_css'] ?? '');
        $safeCustomCss = ($rawCustomCss !== '' && $this->styleResolver->isSafeCustomCss($rawCustomCss))
            ? $rawCustomCss
            : '';

        return [
            'id' => $resolved['theme_id'] ?? null,
            'name' => $resolved['theme_name'] ?? 'Modern',
            'slug' => $resolved['theme_slug'] ?? 'modern',
            'type' => $resolved['theme_type'] ?? 'modern',
            'version' => $resolved['theme_version'] ?? '1.0.0',
            'stylesheet_url' => asset((string) ($resolved['stylesheet'] ?? 'css/themes/modern.css')),
            'colors' => [
                'primary' => $resolved['palette']['primary'] ?? null,
                'secondary' => $resolved['palette']['secondary'] ?? null,
                'accent' => $resolved['palette']['accent'] ?? null,
                'background' => $resolved['palette']['background'] ?? null,
                'surface' => $resolved['palette']['surface'] ?? null,
                'text' => $resolved['palette']['text'] ?? null,
                'heading' => $resolved['palette']['text'] ?? null,
                'muted' => $resolved['palette']['muted'] ?? null,
                'border' => $resolved['palette']['border'] ?? null,
            ],
            'typography' => [
                'heading_font' => $resolved['typography']['heading_font'] ?? null,
                'body_font' => $resolved['typography']['body_font'] ?? null,
                'base_font_size' => $resolved['typography']['base_font_size'] ?? null,
                'heading_font_size' => $resolved['typography']['heading_font_size'] ?? null,
                'font_weight' => $resolved['typography']['font_weight'] ?? null,
                'heading_weight' => $resolved['typography']['heading_weight'] ?? null,
                'line_height' => $resolved['typography']['line_height'] ?? null,
                'letter_spacing' => $resolved['typography']['letter_spacing'] ?? null,
                'text_alignment' => $resolved['typography']['text_alignment'] ?? null,
                'google_fonts_url' => $resolved['typography']['google_fonts_url'] ?? null,
            ],
            'buttons' => [
                'style' => $resolved['components']['button_style'] ?? null,
                'variant' => $resolved['components']['button_variant'] ?? null,
                'background_color' => $resolved['components']['button_bg_color'] ?? null,
                'text_color' => $resolved['components']['button_text_color'] ?? null,
                'border_color' => $resolved['components']['button_border_color'] ?? null,
                'border_radius' => $resolved['components']['button_radius'] ?? null,
                'size' => $resolved['components']['button_size'] ?? null,
                'padding' => $resolved['components']['button_padding'] ?? null,
                'font_size' => $resolved['components']['button_font_size'] ?? null,
                'font_weight' => $resolved['components']['button_font_weight'] ?? null,
                'hover_background_color' => $resolved['components']['button_hover_bg_color'] ?? null,
                'hover_text_color' => $resolved['components']['button_hover_text_color'] ?? null,
            ],
            'navbar' => [
                'style' => $resolved['navbar']['style'] ?? null,
                'sticky' => (bool) ($resolved['navbar']['sticky'] ?? false),
                'position' => $resolved['navbar']['position'] ?? null,
                'background_color' => $resolved['navbar']['background_color'] ?: ($resolved['palette']['surface'] ?? null),
                'text_color' => $resolved['navbar']['text_color'] ?: ($resolved['palette']['text'] ?? null),
                'link_color' => $resolved['navbar']['link_color'] ?: ($resolved['palette']['muted'] ?? null),
                'hover_color' => $resolved['navbar']['hover_color'] ?: ($resolved['palette']['primary'] ?? null),
                'active_color' => $resolved['navbar']['active_color'] ?: ($resolved['palette']['primary'] ?? null),
                'height' => $resolved['navbar']['height'] ?? null,
                'border_shadow' => $resolved['navbar']['border_shadow'] ?? null,
                'logo_alignment' => $resolved['navbar']['logo_alignment'] ?? null,
                'nav_alignment' => $resolved['navbar']['nav_alignment'] ?? null,
                'mobile_menu_style' => $resolved['navbar']['mobile_menu_style'] ?? null,
            ],
            'layout' => [
                'mode' => $resolved['layout']['layout_mode'] ?? null,
                'container_width' => $resolved['layout']['container_width'] ?? null,
                'content_max_width' => $resolved['layout']['content_max_width'] ?? null,
                'section_spacing' => $resolved['layout']['section_spacing'] ?? null,
                'section_padding' => $resolved['layout']['section_padding'] ?? null,
                'header_height' => $resolved['layout']['header_height'] ?? null,
                'content_alignment' => $resolved['layout']['content_alignment'] ?? null,
                'column_layout' => $resolved['layout']['column_layout'] ?? null,
                'spacing_scale' => $resolved['layout']['spacing_scale'] ?? null,
            ],
            'background' => [
                'image_url' => $resolved['background']['image_url'] ?? null,
                'position' => $resolved['background']['position'] ?? null,
                'size' => $resolved['background']['size'] ?? null,
                'repeat' => $resolved['background']['repeat'] ?? null,
                'attachment' => $resolved['background']['attachment'] ?? null,
                'overlay_color' => $resolved['background']['overlay_color'] ?? null,
                'overlay_opacity' => isset($resolved['background']['overlay_opacity']) ? (float) $resolved['background']['overlay_opacity'] : 0.35,
            ],
            'custom_css' => $safeCustomCss,
            'css_tokens' => $resolved['tokens'] ?? [],
        ];
    }

    /**
     * Build public-only settings map for the website.
     *
     * @return array<string, mixed>
     */
    protected function buildSettingsPayload(Website $website): array
    {
        $centralConn = TenantConnection::getCentralConnection();

        $rows = Setting::on($centralConn)
            ->where('website_id', $website->id)
            ->where('is_public', true)
            ->orderBy('setting_key')
            ->get(['setting_key', 'setting_value', 'type', 'is_public']);

        $result = [];
        foreach ($rows as $row) {
            $key = (string) $row->setting_key;
            if ($key === '' || $this->isSensitiveSettingKey($key)) {
                continue;
            }

            $result[$key] = $this->castSettingValue($row->setting_value, $row->type);
        }

        return $result;
    }

    /**
     * Build website-level public SEO metadata.
     *
     * @param  array<string, mixed>  $resolved
     * @return array<string, mixed>
     */
    protected function buildSeoPayload(Website $website, array $resolved): array
    {
        $centralConn = TenantConnection::getCentralConnection();

        $meta = Metadata::on($centralConn)
            ->where('website_id', $website->id)
            ->whereNull('page_id')
            ->first();

        return [
            'meta_title' => $meta?->meta_title ?: $website->website_name,
            'meta_description' => $meta?->meta_description ?: $website->description,
            'canonical_url' => $meta?->canonical_url ?: $website->url,
            'robots' => $meta?->robots ?: 'index, follow',
            'og_image' => $this->styleResolver->resolvePublicAssetUrl($meta?->og_image ?: ($resolved['branding']['logo_url'] ?? null)),
        ];
    }

    protected function decodeJsonSetting(string $value): mixed
    {
        $decoded = json_decode($value, true);

        return json_last_error() === JSON_ERROR_NONE ? $decoded : $value;
    }

    protected function versionKey(int $websiteId): string
    {
        return "public_site_api_version_w{$websiteId}";
    }

    protected function cacheKey(int $websiteId, string $section): string
    {
        $version = (int) Cache::get($this->versionKey($websiteId), 1);

        return "public_site_api_{$section}_w{$websiteId}_v{$version}";
    }
}
