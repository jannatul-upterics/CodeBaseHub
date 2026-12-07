<?php

namespace App\Services;

use App\Models\Page;
use App\Models\Template;
use App\Models\Website;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;
use InvalidArgumentException;

class TemplateBlueprintService
{
    public const VIEW_PREFIX = 'templates.';

    public const DEFAULT_CATEGORY = 'business';

    /**
     * Available template archetypes, Blade view paths, and default section blueprints.
     *
     * @return array<string, array{
     *     label: string,
     *     view_path: string,
     *     description: string,
     *     sections: list<array<string, mixed>>
     * }>
     */
    public function catalogPresets(): array
    {
        return [
            'business' => [
                'label' => 'Corporate Business',
                'view_path' => 'templates.business.layout',
                'description' => 'Multi-band corporate layout with hero stage, capability grid, social proof, FAQ, and conversion CTA.',
                'sections' => [
                    [
                        'section_name' => 'Executive Hero',
                        'section_type' => 'hero',
                        'required' => true,
                        'repeatable' => false,
                        'default_included' => true,
                        'sort_order' => 1,
                        'default_content' => [
                            'eyebrow' => 'Enterprise Solutions',
                            'heading' => 'Scalable Foundations for Growing Organizations',
                            'subheading' => 'Structured architecture, measurable outcomes, and resilient multi-team delivery.',
                            'button_text' => 'Request Consultation',
                            'button_url' => '#contact',
                            'secondary_button_text' => 'Explore Services',
                            'secondary_button_url' => '#sections',
                        ],
                    ],
                    [
                        'section_name' => 'Core Services',
                        'section_type' => 'features',
                        'required' => false,
                        'repeatable' => true,
                        'default_included' => true,
                        'sort_order' => 2,
                        'default_content' => [
                            'eyebrow' => 'Capabilities',
                            'heading' => 'Advisory, Engineering & Managed Operations',
                            'items' => [
                                ['badge' => '01', 'title' => 'Platform Strategy', 'description' => 'Roadmaps aligned with commercial growth targets.'],
                                ['badge' => '02', 'title' => 'Systems Integration', 'description' => 'Reliable multi-tenant API and workflow automation.'],
                                ['badge' => '03', 'title' => 'Managed Reliability', 'description' => 'Continuous monitoring and resilient infrastructure.'],
                            ],
                        ],
                    ],
                    [
                        'section_name' => 'Client Proof',
                        'section_type' => 'testimonials',
                        'required' => false,
                        'repeatable' => false,
                        'default_included' => true,
                        'sort_order' => 3,
                        'default_content' => [
                            'eyebrow' => 'Trusted Partners',
                            'heading' => 'Proven Across High-Growth Teams',
                            'items' => [
                                ['title' => 'Northstar Logistics', 'description' => 'Reduced provisioning lead time by 68% within one quarter.', 'meta' => 'VP Operations'],
                                ['title' => 'Vanguard Health', 'description' => 'Unified 40 regional properties onto one structured template engine.', 'meta' => 'Digital Director'],
                            ],
                        ],
                    ],
                    [
                        'section_name' => 'Consultation CTA',
                        'section_type' => 'cta',
                        'required' => false,
                        'repeatable' => false,
                        'default_included' => true,
                        'sort_order' => 4,
                        'default_content' => [
                            'eyebrow' => 'Next Step',
                            'heading' => 'Ready to Launch Your Digital Flagship?',
                            'body' => 'Connect your custom domain and customize branding tokens in minutes.',
                            'button_text' => 'Get Started',
                            'button_url' => '#contact',
                        ],
                    ],
                ],
            ],
            'portfolio' => [
                'label' => 'Creative Portfolio',
                'view_path' => 'templates.portfolio.layout',
                'description' => 'Visual showcase structure prioritizing gallery grids, studio narrative, and curated commissions.',
                'sections' => [
                    [
                        'section_name' => 'Studio Introduction',
                        'section_type' => 'hero',
                        'required' => true,
                        'repeatable' => false,
                        'default_included' => true,
                        'sort_order' => 1,
                        'default_content' => [
                            'eyebrow' => 'Selected Works',
                            'heading' => 'Crafted Digital Identities & Editorial Systems',
                            'subheading' => 'Independent direction bridging brand architecture, motion, and typography.',
                            'button_text' => 'View Commissions',
                            'button_url' => '#sections',
                        ],
                    ],
                    [
                        'section_name' => 'Project Gallery',
                        'section_type' => 'gallery',
                        'required' => false,
                        'repeatable' => true,
                        'default_included' => true,
                        'sort_order' => 2,
                        'default_content' => [
                            'eyebrow' => 'Portfolio Index',
                            'heading' => 'Featured Case Studies',
                            'items' => [
                                ['badge' => 'Identity', 'title' => 'Kanso Architecture', 'description' => 'Monochrome digital monograph and archive.', 'meta' => '2026'],
                                ['badge' => 'Commerce', 'title' => 'Atelier Botanica', 'description' => 'Editorial storefront with bespoke lookbooks.', 'meta' => '2026'],
                                ['badge' => 'Interactive', 'title' => 'Meridian Press', 'description' => 'Modular publishing system for long-form essays.', 'meta' => '2025'],
                            ],
                        ],
                    ],
                    [
                        'section_name' => 'Practice Statement',
                        'section_type' => 'text_block',
                        'required' => false,
                        'repeatable' => true,
                        'default_included' => true,
                        'sort_order' => 3,
                        'default_content' => [
                            'eyebrow' => 'Approach',
                            'heading' => 'Disciplined Form, Expressive Detail',
                            'body' => 'Every commission pairs reusable layout grids with dedicated visual themes tailored to each client house.',
                        ],
                    ],
                ],
            ],
            'agency' => [
                'label' => 'Digital Agency',
                'view_path' => 'templates.agency.layout',
                'description' => 'Split narrative agency blueprint with sticky overview rail, outcome metrics, and service cards.',
                'sections' => [
                    [
                        'section_name' => 'Agency Hero',
                        'section_type' => 'hero',
                        'required' => true,
                        'repeatable' => false,
                        'default_included' => true,
                        'sort_order' => 1,
                        'default_content' => [
                            'eyebrow' => 'Full-Service Studio',
                            'heading' => 'Engineering Brand Momentum at Enterprise Scale',
                            'subheading' => 'Strategy, interface architecture, and multi-tenant web delivery under one roof.',
                            'button_text' => 'Start a Brief',
                            'button_url' => '#contact',
                        ],
                    ],
                    [
                        'section_name' => 'Impact Metrics',
                        'section_type' => 'stats',
                        'required' => false,
                        'repeatable' => false,
                        'default_included' => true,
                        'sort_order' => 2,
                        'default_content' => [
                            'eyebrow' => 'Benchmarks',
                            'heading' => 'Measured Client Performance',
                            'items' => [
                                ['title' => '140+', 'description' => 'Multi-region websites shipped cleanly.'],
                                ['title' => '99.98%', 'description' => 'Tenant runtime availability across clusters.'],
                                ['title' => '3.2x', 'description' => 'Average conversion lift post-redesign.'],
                            ],
                        ],
                    ],
                    [
                        'section_name' => 'Studio Services',
                        'section_type' => 'cards',
                        'required' => false,
                        'repeatable' => true,
                        'default_included' => true,
                        'sort_order' => 3,
                        'default_content' => [
                            'eyebrow' => 'Disciplines',
                            'heading' => 'End-to-End Execution',
                            'items' => [
                                ['title' => 'Design Systems', 'description' => 'Tokenized typography, spacing, and accessible UI kits.'],
                                ['title' => 'Custom Engineering', 'description' => 'Full-stack Laravel and headless storefront builds.'],
                            ],
                        ],
                    ],
                ],
            ],
            'saas' => [
                'label' => 'SaaS Product',
                'view_path' => 'templates.saas.layout',
                'description' => 'Conversion-focused SaaS blueprint featuring product hero, modular capability matrix, pricing, and FAQ.',
                'sections' => [
                    [
                        'section_name' => 'Product Hero',
                        'section_type' => 'hero',
                        'required' => true,
                        'repeatable' => false,
                        'default_included' => true,
                        'sort_order' => 1,
                        'default_content' => [
                            'eyebrow' => 'Cloud Platform',
                            'heading' => 'Automate Multi-Tenant Operations in Minutes',
                            'subheading' => 'Provision domains, databases, templates, and design themes from one unified control plane.',
                            'button_text' => 'Start Free Trial',
                            'button_url' => '#pricing',
                            'secondary_button_text' => 'Read Docs',
                            'secondary_button_url' => '#sections',
                        ],
                    ],
                    [
                        'section_name' => 'Product Capabilities',
                        'section_type' => 'features',
                        'required' => false,
                        'repeatable' => true,
                        'default_included' => true,
                        'sort_order' => 2,
                        'default_content' => [
                            'eyebrow' => 'Architecture',
                            'heading' => 'Built for Speed and Isolation',
                            'items' => [
                                ['title' => 'Zero-Touch Provisioning', 'description' => 'Isolated databases spun up automatically per tenant.'],
                                ['title' => 'Composable Blueprints', 'description' => 'Reusable page sections without vendor lock-in.'],
                                ['title' => 'Instant Theme Switching', 'description' => 'Apply visual palettes without rewriting markup.'],
                            ],
                        ],
                    ],
                    [
                        'section_name' => 'Pricing Plans',
                        'section_type' => 'pricing',
                        'required' => false,
                        'repeatable' => false,
                        'default_included' => true,
                        'sort_order' => 3,
                        'default_content' => [
                            'eyebrow' => 'Transparent Pricing',
                            'heading' => 'Flexible Tiers for Every Stage',
                            'items' => [
                                ['badge' => 'Starter', 'title' => '$29 / mo', 'description' => 'Up to 5 websites, custom domains, core templates.'],
                                ['badge' => 'Growth', 'title' => '$99 / mo', 'description' => '25 tenant websites, dedicated databases, custom themes.'],
                                ['badge' => 'Enterprise', 'title' => 'Custom', 'description' => 'Unlimited properties, SLA support, bespoke blueprints.'],
                            ],
                        ],
                    ],
                    [
                        'section_name' => 'Product FAQ',
                        'section_type' => 'faq',
                        'required' => false,
                        'repeatable' => false,
                        'default_included' => true,
                        'sort_order' => 4,
                        'default_content' => [
                            'eyebrow' => 'Questions',
                            'heading' => 'Frequently Asked Questions',
                            'items' => [
                                ['title' => 'Can we switch themes later?', 'description' => 'Yes. Page content and template structure stay intact when switching themes.'],
                                ['title' => 'Are tenant databases isolated?', 'description' => 'Each website connects securely to its configured tenant schema.'],
                            ],
                        ],
                    ],
                ],
            ],
            'ecommerce' => [
                'label' => 'eCommerce Storefront',
                'view_path' => 'templates.ecommerce.layout',
                'description' => 'Merchant storefront structure highlighting promotional hero, collection cards, guarantees, and newsletter.',
                'sections' => [
                    [
                        'section_name' => 'Storefront Banner',
                        'section_type' => 'hero',
                        'required' => true,
                        'repeatable' => false,
                        'default_included' => true,
                        'sort_order' => 1,
                        'default_content' => [
                            'eyebrow' => 'Seasonal Collection',
                            'heading' => 'Curated Goods Built for Everyday Utility',
                            'subheading' => 'Direct-to-consumer essentials with worldwide dispatch.',
                            'button_text' => 'Browse Catalog',
                            'button_url' => '#sections',
                        ],
                    ],
                    [
                        'section_name' => 'Featured Collections',
                        'section_type' => 'cards',
                        'required' => false,
                        'repeatable' => true,
                        'default_included' => true,
                        'sort_order' => 2,
                        'default_content' => [
                            'eyebrow' => 'Collections',
                            'heading' => 'Shop by Department',
                            'items' => [
                                ['badge' => 'New', 'title' => 'Studio Essentials', 'description' => 'Precision workspace tools and leather accessories.', 'meta' => 'From $48'],
                                ['badge' => 'Bestseller', 'title' => 'Home Objects', 'description' => 'Architectural ceramics and minimalist lighting.', 'meta' => 'From $85'],
                                ['badge' => 'Limited', 'title' => 'Travel Goods', 'description' => 'Weatherproof canvas packs engineered for transit.', 'meta' => 'From $140'],
                            ],
                        ],
                    ],
                    [
                        'section_name' => 'Subscriber Club',
                        'section_type' => 'newsletter',
                        'required' => false,
                        'repeatable' => false,
                        'default_included' => true,
                        'sort_order' => 3,
                        'default_content' => [
                            'eyebrow' => 'Early Access',
                            'heading' => 'Join Private Releases & Seasonal Archives',
                            'body' => 'Receive launch previews before general public availability.',
                            'button_text' => 'Subscribe Now',
                            'button_url' => '#contact',
                        ],
                    ],
                ],
            ],
            'editorial' => [
                'label' => 'Editorial & Hospitality',
                'view_path' => 'templates.editorial.layout',
                'description' => 'Structured long-form layout suited for hospitality, healthcare portals, and publishing magazines.',
                'sections' => [
                    [
                        'section_name' => 'Editorial Header',
                        'section_type' => 'hero',
                        'required' => true,
                        'repeatable' => false,
                        'default_included' => true,
                        'sort_order' => 1,
                        'default_content' => [
                            'eyebrow' => 'Feature Issue',
                            'heading' => 'Clarity, Care & Purposeful Architecture',
                            'subheading' => 'Readable long-form storytelling paired with structured information blocks.',
                            'button_text' => 'Continue Reading',
                            'button_url' => '#sections',
                        ],
                    ],
                    [
                        'section_name' => 'Editorial Article',
                        'section_type' => 'text_block',
                        'required' => false,
                        'repeatable' => true,
                        'default_included' => true,
                        'sort_order' => 2,
                        'default_content' => [
                            'eyebrow' => 'Perspective',
                            'heading' => 'Structured Content Without Clutter',
                            'body' => 'Designed for patient guides, seasonal menus, hospitality concierges, and editorial publications.',
                        ],
                    ],
                    [
                        'section_name' => 'Booking & Contact',
                        'section_type' => 'cta',
                        'required' => false,
                        'repeatable' => false,
                        'default_included' => true,
                        'sort_order' => 3,
                        'default_content' => [
                            'eyebrow' => 'Reservations',
                            'heading' => 'Schedule Your Visit',
                            'button_text' => 'Book Appointment',
                            'button_url' => '#contact',
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * Permitted safe Blade template view options mapped for dropdowns & validation.
     *
     * @return array<string, string>
     */
    public function availableViewPaths(): array
    {
        $options = [];
        foreach ($this->catalogPresets() as $preset) {
            $options[$preset['view_path']] = $preset['label'].' ('.$preset['view_path'].')';
        }

        return $options;
    }

    /**
     * Detect canonical template category from explicit field, slug, or view path.
     */
    public function detectCategory(?Template $template): string
    {
        if (! $template) {
            return self::DEFAULT_CATEGORY;
        }

        $category = strtolower(trim((string) $template->category));
        if ($category !== '' && array_key_exists($category, $this->catalogPresets())) {
            return $category;
        }

        $haystack = strtolower(trim($template->slug.' '.$template->template_name.' '.$template->view_path));

        if (Str::contains($haystack, ['portfolio', 'creative'])) {
            return 'portfolio';
        }
        if (Str::contains($haystack, ['agency', 'studio'])) {
            return 'agency';
        }
        if (Str::contains($haystack, ['saas', 'startup', 'software'])) {
            return 'saas';
        }
        if (Str::contains($haystack, ['store', 'shop', 'ecommerce', 'commerce'])) {
            return 'ecommerce';
        }
        if (Str::contains($haystack, ['health', 'clinic', 'dining', 'hospitality', 'editorial', 'blog'])) {
            return 'editorial';
        }

        return self::DEFAULT_CATEGORY;
    }

    /**
     * Validate that a submitted view_path is a safe Blade identifier under templates.* and actually exists.
     *
     * @throws InvalidArgumentException
     */
    public function validateViewPath(string $viewPath): string
    {
        $normalized = trim($viewPath);

        if ($normalized === '') {
            throw new InvalidArgumentException('The template view path cannot be empty.');
        }

        if (
            str_contains($normalized, '..')
            || str_contains($normalized, '/')
            || str_contains($normalized, '\\')
            || preg_match('/^templates\.[a-z0-9\-]+(?:\.[a-z0-9\-_]+)*$/', $normalized) !== 1
        ) {
            throw new InvalidArgumentException('The view path must be a safe Blade view under templates.* (e.g. templates.business.layout).');
        }

        if (! View::exists($normalized)) {
            throw new InvalidArgumentException("The specified Blade template view '{$normalized}' does not exist.");
        }

        return $normalized;
    }

    /**
     * Resolve an existing Blade layout view path for a template, with graceful fallback.
     *
     * @param  array<string, mixed>|null  $resolvedTheme
     */
    public function resolveViewPath(?Template $template, ?array $resolvedTheme = null): string
    {
        if ($template && ! empty($template->view_path)) {
            $candidate = trim((string) $template->view_path);
            if (
                preg_match('/^templates\.[a-z0-9\-]+(?:\.[a-z0-9\-_]+)*$/', $candidate) === 1
                && View::exists($candidate)
            ) {
                return $candidate;
            }
        }

        if ($template) {
            $category = $this->detectCategory($template);
            $presetView = $this->catalogPresets()[$category]['view_path'] ?? null;
            if ($presetView && View::exists($presetView)) {
                return $presetView;
            }
        }

        if (! empty($resolvedTheme['layout_view']) && View::exists((string) $resolvedTheme['layout_view'])) {
            return (string) $resolvedTheme['layout_view'];
        }

        return 'templates.business.layout';
    }

    /**
     * Return default structured blueprint JSON array for a category.
     *
     * @return array<string, mixed>
     */
    public function defaultBlueprintForCategory(string $category): array
    {
        $key = array_key_exists($category, $this->catalogPresets()) ? $category : self::DEFAULT_CATEGORY;
        $preset = $this->catalogPresets()[$key];

        return [
            'layout_variant' => $key,
            'sections' => $preset['sections'],
        ];
    }

    /**
     * Parse and validate a template section blueprint JSON/array against SectionRegistry.
     *
     * @return array<string, mixed>
     *
     * @throws InvalidArgumentException
     */
    public function parseAndValidateBlueprint(mixed $input): array
    {
        $decoded = $input;

        if (is_string($input)) {
            $trimmed = trim($input);
            if ($trimmed === '') {
                return $this->defaultBlueprintForCategory(self::DEFAULT_CATEGORY);
            }

            $parsed = json_decode($trimmed, true);
            if (json_last_error() !== JSON_ERROR_NONE || ! is_array($parsed)) {
                throw new InvalidArgumentException('Section blueprint must be valid JSON: '.json_last_error_msg());
            }
            $decoded = $parsed;
        }

        if (! is_array($decoded)) {
            throw new InvalidArgumentException('Section blueprint must be a structured JSON object.');
        }

        $sections = $decoded['sections'] ?? null;
        if (! is_array($sections)) {
            throw new InvalidArgumentException('Section blueprint must define a "sections" array.');
        }

        $allowedTypes = $this->allowedSectionTypes();
        $normalizedSections = [];

        foreach ($sections as $index => $section) {
            if (! is_array($section)) {
                throw new InvalidArgumentException("Blueprint section at index {$index} must be an object.");
            }

            $rawType = strtolower(trim((string) ($section['section_type'] ?? '')));
            if ($rawType === '' || ! in_array($rawType, $allowedTypes, true)) {
                throw new InvalidArgumentException(
                    "Invalid section_type '{$rawType}' at section #{$index}. Must be registered in SectionRegistry."
                );
            }

            $sectionName = trim((string) ($section['section_name'] ?? ucfirst($rawType)));
            if ($sectionName === '') {
                throw new InvalidArgumentException("Section name is required for section #{$index}.");
            }

            $defaultContent = $section['default_content'] ?? [];
            if (! is_array($defaultContent)) {
                throw new InvalidArgumentException("Section '{$sectionName}' default_content must be a JSON object.");
            }

            $normalizedSections[] = [
                'section_name' => $sectionName,
                'section_type' => $rawType,
                'required' => (bool) ($section['required'] ?? false),
                'repeatable' => (bool) ($section['repeatable'] ?? false),
                'default_included' => array_key_exists('default_included', $section)
                    ? (bool) $section['default_included']
                    : true,
                'sort_order' => (int) ($section['sort_order'] ?? ($index + 1)),
                'default_content' => $defaultContent,
                'config' => is_array($section['config'] ?? null) ? $section['config'] : [],
            ];
        }

        usort($normalizedSections, static fn (array $a, array $b): int => $a['sort_order'] <=> $b['sort_order']);

        return [
            'layout_variant' => isset($decoded['layout_variant']) ? (string) $decoded['layout_variant'] : null,
            'sections' => $normalizedSections,
        ];
    }

    /**
     * Attach validation errors on StoreTemplateRequest / UpdateTemplateRequest cleanly without duplicating rules.
     */
    public function attachRequestValidationErrors(
        Validator $validator,
        mixed $viewPath,
        mixed $blueprintJson,
        mixed $blueprintArray
    ): void {
        if ($viewPath !== null && trim((string) $viewPath) !== '') {
            try {
                $this->validateViewPath((string) $viewPath);
            } catch (InvalidArgumentException $e) {
                $validator->errors()->add('view_path', $e->getMessage());
            }
        }

        if ($blueprintJson !== null && trim((string) $blueprintJson) !== '') {
            try {
                $this->parseAndValidateBlueprint((string) $blueprintJson);
            } catch (InvalidArgumentException $e) {
                $validator->errors()->add('blueprint_json', $e->getMessage());
            }
        }

        if (is_array($blueprintArray) && ! empty($blueprintArray)) {
            try {
                $this->parseAndValidateBlueprint($blueprintArray);
            } catch (InvalidArgumentException $e) {
                $validator->errors()->add('section_blueprint', $e->getMessage());
            }
        }
    }

    /**
     * Resolve persisted blueprint on template store/update while preserving existing configuration on unrelated edits.
     *
     * @param  array<string, mixed>|null  $existingBlueprint
     * @return array<string, mixed>
     */
    public function buildBlueprintForPersistence(
        bool $hasBlueprintJson,
        ?string $blueprintJson,
        ?array $blueprintArray,
        string $category,
        ?array $existingBlueprint = null
    ): array {
        if ($hasBlueprintJson && $blueprintJson !== null && trim($blueprintJson) !== '') {
            $parsed = $this->parseAndValidateBlueprint($blueprintJson);
            $parsed['layout_variant'] = $parsed['layout_variant'] ?: $category;

            return $parsed;
        }

        if (is_array($blueprintArray) && ! empty($blueprintArray)) {
            $parsed = $this->parseAndValidateBlueprint($blueprintArray);
            $parsed['layout_variant'] = $parsed['layout_variant'] ?: $category;

            return $parsed;
        }

        if (is_array($existingBlueprint) && ! empty($existingBlueprint['sections'])) {
            return $existingBlueprint;
        }

        return $this->defaultBlueprintForCategory($category);
    }

    /**
     * Handle template image upload, replacement, preservation, and safe cleanup of unused files.
     */
    public function syncTemplateImage(
        ?UploadedFile $uploadedFile,
        bool $removeImage,
        ?string $existingImagePath,
        ?int $templateId = null
    ): ?string {
        if ($uploadedFile instanceof UploadedFile) {
            $storedPath = $uploadedFile->store('templates/images', 'public');
            $this->deleteStoredImageIfUnused($existingImagePath, $templateId);

            return $storedPath;
        }

        if ($removeImage) {
            $this->deleteStoredImageIfUnused($existingImagePath, $templateId);

            return null;
        }

        return $existingImagePath;
    }

    /**
     * Delete a template's stored image only if no other Template row references it.
     */
    public function deleteStoredImageIfUnused(?string $imagePath, ?int $ignoringTemplateId): void
    {
        if (empty($imagePath)) {
            return;
        }

        $stillInUse = Template::where('image_path', $imagePath)
            ->when($ignoringTemplateId !== null, fn ($q) => $q->where('id', '!=', $ignoringTemplateId))
            ->exists();

        if (! $stillInUse && Storage::disk('public')->exists($imagePath)) {
            Storage::disk('public')->delete($imagePath);
        }
    }

    /**
     * Return blueprint sections normalized via SectionRegistry for live template previews.
     *
     * @return list<array<string, mixed>>
     */
    public function resolvePreviewSections(Template $template): array
    {
        $blueprint = is_array($template->section_blueprint) && ! empty($template->section_blueprint['sections'])
            ? $template->section_blueprint
            : $this->defaultBlueprintForCategory($this->detectCategory($template));

        $rawSections = [];
        foreach ($blueprint['sections'] as $index => $entry) {
            if (array_key_exists('default_included', $entry) && ! $entry['default_included']) {
                continue;
            }

            $rawSections[] = [
                'section_name' => $entry['section_name'] ?? 'Section',
                'section_type' => $entry['section_type'] ?? 'content',
                'sort_order' => (int) ($entry['sort_order'] ?? ($index + 1)),
                'status' => 1,
                'content' => $entry['default_content'] ?? [],
            ];
        }

        return app(SectionRegistry::class)->normalizeSections($rawSections);
    }

    /**
     * Initialize PageSection records on a newly created Page using the template's current blueprint.
     * Existing pages are never touched when blueprints change later.
     */
    public function initializeSectionsForPage(Page $page, ?Template $template): void
    {
        if (! $template || $page->sections()->exists()) {
            return;
        }

        $blueprint = is_array($template->section_blueprint) && ! empty($template->section_blueprint['sections'])
            ? $template->section_blueprint
            : $this->defaultBlueprintForCategory($this->detectCategory($template));

        $allowedTypes = $this->allowedSectionTypes();

        foreach ($blueprint['sections'] as $index => $entry) {
            if (array_key_exists('default_included', $entry) && ! $entry['default_included']) {
                continue;
            }

            $sectionType = strtolower(trim((string) ($entry['section_type'] ?? 'content')));
            if (! in_array($sectionType, $allowedTypes, true)) {
                continue;
            }

            $page->sections()->create([
                'section_name' => (string) ($entry['section_name'] ?? ucfirst($sectionType)),
                'section_type' => $sectionType,
                'content' => is_array($entry['default_content'] ?? null) ? $entry['default_content'] : [],
                'sort_order' => (int) ($entry['sort_order'] ?? ($index + 1)),
                'status' => 1,
            ]);
        }
    }

    /**
     * Retrieve templates permitted for assignment on a specific website (active templates plus
     * any already-attached template on the website or page).
     *
     * @return Collection<int, Template>
     */
    public function permittedTemplatesFor(Website $website, ?Page $page = null): Collection
    {
        return Template::query()
            ->where(function ($query) use ($website, $page): void {
                $query->where('status', 1);

                if ($website->template_id) {
                    $query->orWhere('id', $website->template_id);
                }

                if ($page && $page->template_id && (int) $page->website_id === (int) $website->id) {
                    $query->orWhere('id', $page->template_id);
                }
            })
            ->orderBy('template_name')
            ->get();
    }

    /**
     * Validate that a submitted template_id is active or permitted on the target website/page.
     */
    public function attachPermittedTemplateValidationError(
        Validator $validator,
        mixed $templateId,
        ?Website $website,
        ?Page $page = null
    ): void {
        if ($templateId === null || $templateId === '') {
            return;
        }

        if (! $website) {
            $validator->errors()->add('template_id', 'Website context is required to assign a template.');

            return;
        }

        $parsedId = (int) $templateId;
        $isPermitted = Template::query()
            ->whereKey($parsedId)
            ->where(function ($query) use ($website, $page): void {
                $query->where('status', 1);

                if ($website->template_id) {
                    $query->orWhere('id', $website->template_id);
                }

                if ($page && $page->template_id && (int) $page->website_id === (int) $website->id) {
                    $query->orWhere('id', $page->template_id);
                }
            })
            ->exists();

        if (! $isPermitted) {
            $validator->errors()->add('template_id', 'The selected template is not active or permitted for this website.');
        }
    }

    /**
     * Allowed section types sourced directly from SectionRegistry plus legacy UI aliases.
     *
     * @return list<string>
     */
    protected function allowedSectionTypes(): array
    {
        $registryKeys = array_keys(app(SectionRegistry::class)->definitions());

        return array_values(array_unique(array_merge($registryKeys, ['text', 'custom'])));
    }
}
