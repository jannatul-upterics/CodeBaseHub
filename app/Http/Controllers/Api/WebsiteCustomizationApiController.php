<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Website;
use App\Services\DomainResolutionService;
use App\Services\StyleResolverService;
use Illuminate\Http\JsonResponse;

class WebsiteCustomizationApiController extends Controller
{
    public function __construct(
        protected DomainResolutionService $domainResolution,
        protected StyleResolverService $styleResolver
    ) {}

    /**
     * Retrieve public website customization settings resolved for a domain.
     *
     * GET /api/public/websites/{domain}/customization
     */
    public function customization(string $domain): JsonResponse
    {
        $website = $this->resolvePublicWebsite($domain);

        if (! $website) {
            return response()->json([
                'success' => false,
                'message' => 'Website not found or inactive.',
            ], 404);
        }

        $resolved = $this->styleResolver->resolveForWebsite($website);

        return response()->json([
            'success' => true,
            'data' => $this->formatPublicPayload($website, $resolved, includeAppearanceExtras: false),
        ]);
    }

    /**
     * Retrieve resolved public website theme & appearance configuration for a domain.
     *
     * GET /api/public/websites/{domain}/appearance
     */
    public function appearance(string $domain): JsonResponse
    {
        $website = $this->resolvePublicWebsite($domain);

        if (! $website) {
            return response()->json([
                'success' => false,
                'message' => 'Website not found or inactive.',
            ], 404);
        }

        $resolved = $this->styleResolver->resolveForWebsite($website);

        return response()->json([
            'success' => true,
            'data' => $this->formatPublicPayload($website, $resolved, includeAppearanceExtras: true),
        ]);
    }

    protected function resolvePublicWebsite(string $domain): ?Website
    {
        $website = $this->domainResolution->resolveActiveWebsite($domain);

        if (! $website || (int) $website->status !== 1) {
            return null;
        }

        return $website;
    }

    /**
     * Build a strictly public, sanitized customization/appearance response payload.
     *
     * @param  array<string, mixed>  $resolved
     * @return array<string, mixed>
     */
    protected function formatPublicPayload(Website $website, array $resolved, bool $includeAppearanceExtras): array
    {
        $payload = [
            'website' => [
                'id' => $website->id,
                'name' => $website->website_name,
                'domain' => $website->domain,
                'protocol' => $website->protocol,
                'url' => $website->url,
                'status' => (int) $website->status,
            ],
            'theme' => [
                'id' => $resolved['theme_id'],
                'name' => $resolved['theme_name'],
                'slug' => $resolved['theme_slug'],
                'type' => $resolved['theme_type'],
                'version' => $resolved['theme_version'] ?? '1.0.0',
            ],
            'colors' => [
                'primary' => $resolved['palette']['primary'] ?? null,
                'secondary' => $resolved['palette']['secondary'] ?? null,
                'accent' => $resolved['palette']['accent'] ?? null,
                'background' => $resolved['palette']['background'] ?? null,
                'surface' => $resolved['palette']['surface'] ?? null,
                'text' => $resolved['palette']['text'] ?? null,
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
            'branding' => [
                'logo_url' => $resolved['branding']['logo_url'] ?? null,
                'favicon_url' => $resolved['branding']['favicon_url'] ?? null,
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
                'font_weight' => $resolved['components']['button_font_weight'] ?? null,
                'hover_background_color' => $resolved['components']['button_hover_bg_color'] ?? null,
                'hover_text_color' => $resolved['components']['button_hover_text_color'] ?? null,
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
                'border_radius' => $resolved['components']['card_radius'] ?? null,
                'spacing_scale' => $resolved['layout']['spacing_scale'] ?? null,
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
            'background' => [
                'image_url' => $resolved['background']['image_url'] ?? null,
                'position' => $resolved['background']['position'] ?? null,
                'size' => $resolved['background']['size'] ?? null,
                'repeat' => $resolved['background']['repeat'] ?? null,
                'attachment' => $resolved['background']['attachment'] ?? null,
                'overlay_color' => $resolved['background']['overlay_color'] ?? null,
                'overlay_opacity' => isset($resolved['background']['overlay_opacity']) ? (float) $resolved['background']['overlay_opacity'] : 0.35,
            ],
            'custom_css' => (string) ($resolved['custom_css'] ?? ''),
            'css_tokens' => $resolved['tokens'] ?? [],
        ];

        if ($includeAppearanceExtras) {
            $payload['stylesheet_url'] = asset((string) ($resolved['stylesheet'] ?? 'css/themes/modern.css'));
            $payload['palette_key'] = $resolved['palette_key'] ?? null;
            $payload['inline_css'] = $resolved['inline_css'] ?? '';
        }

        return $payload;
    }
}
