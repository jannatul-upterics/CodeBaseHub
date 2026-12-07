<?php

namespace App\Services;

use App\Models\Page;
use App\Models\Website;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\View;
use InvalidArgumentException;

class SectionRegistry
{
    /** @var list<string> */
    public const CANONICAL_TYPES = [
        'header',
        'hero',
        'about',
        'services',
        'features',
        'testimonials',
        'pricing',
        'faq',
        'cta',
        'contact',
        'gallery',
        'text',
        'footer',
    ];

    /** @var array<string, string> */
    public const TYPE_ALIASES = [
        'text_block' => 'text',
        'content' => 'text',
        'custom' => 'text',
        'cards' => 'features',
        'stats' => 'features',
        'newsletter' => 'cta',
    ];

    /**
     * Canonical section definitions shared across themes, templates, blueprints, and pages.
     *
     * @return array<string, array{
     *     label: string,
     *     component: string,
     *     template_component: string,
     *     description: string,
     *     repeater: ?string,
     *     default_content: array<string, mixed>
     * }>
     */
    public function definitions(): array
    {
        return [
            'header' => [
                'label' => 'Header Navigation',
                'component' => 'components.sections.header',
                'template_component' => 'section',
                'description' => 'Site header with logo, brand title, structured navigation links, and header CTA.',
                'repeater' => 'nav_links',
                'default_content' => [
                    'site_title' => 'Brand Studio',
                    'logo' => '',
                    'sticky_header' => true,
                    'button_text' => 'Get Started',
                    'button_url' => '#contact',
                    'nav_links' => [
                        ['label' => 'Home', 'url' => '/', 'sort_order' => 1, 'visible' => true],
                        ['label' => 'Services', 'url' => '#services', 'sort_order' => 2, 'visible' => true],
                        ['label' => 'About', 'url' => '#about', 'sort_order' => 3, 'visible' => true],
                        ['label' => 'Contact', 'url' => '#contact', 'sort_order' => 4, 'visible' => true],
                    ],
                ],
            ],
            'hero' => [
                'label' => 'Hero Banner',
                'component' => 'components.sections.hero',
                'template_component' => 'hero',
                'description' => 'Primary above-the-fold headline, description, background media, and call-to-action buttons.',
                'repeater' => null,
                'default_content' => [
                    'eyebrow' => 'Welcome',
                    'heading' => 'Build High-Impact Digital Experiences',
                    'subheading' => 'Modular architecture designed for clarity, speed, and multi-tenant scale.',
                    'body' => 'Launch structured websites with reusable templates and consistent visual themes.',
                    'background_image' => '',
                    'alignment' => 'left',
                    'layout_variant' => 'standard',
                    'button_text' => 'Get Started',
                    'button_url' => '#contact',
                    'secondary_button_text' => 'Learn More',
                    'secondary_button_url' => '#about',
                ],
            ],
            'about' => [
                'label' => 'About Section',
                'component' => 'components.sections.about',
                'template_component' => 'section',
                'description' => 'Organization story with headline, editorial overview, imagery, and supporting CTA.',
                'repeater' => null,
                'default_content' => [
                    'eyebrow' => 'Our Story',
                    'heading' => 'Craftsmanship Meets Engineering Discipline',
                    'body' => 'We combine human-centered design systems with reliable backend foundations.',
                    'additional_content' => 'Trusted across global product, retail, and enterprise teams.',
                    'image' => '',
                    'button_text' => 'Explore Capabilities',
                    'button_url' => '#services',
                ],
            ],
            'services' => [
                'label' => 'Services Grid',
                'component' => 'components.sections.services',
                'template_component' => 'cards',
                'description' => 'Repeatable service offerings with descriptions, icons/images, and optional links.',
                'repeater' => 'items',
                'default_content' => [
                    'eyebrow' => 'Services',
                    'heading' => 'What We Deliver',
                    'subheading' => 'Tailored solutions from advisory through managed execution.',
                    'items' => [
                        ['title' => 'Brand Architecture', 'description' => 'Positioning, typography, and cohesive design tokens.', 'icon' => 'bi-compass', 'image' => '', 'link_url' => '#contact'],
                        ['title' => 'Platform Engineering', 'description' => 'Scalable web systems and multi-tenant workflows.', 'icon' => 'bi-cpu', 'image' => '', 'link_url' => '#contact'],
                        ['title' => 'Growth Optimization', 'description' => 'Conversion-focused landing systems and analytics.', 'icon' => 'bi-graph-up', 'image' => '', 'link_url' => '#contact'],
                    ],
                ],
            ],
            'features' => [
                'label' => 'Features Grid',
                'component' => 'components.sections.features',
                'template_component' => 'cards',
                'description' => 'Multi-column highlight cards showcasing product or platform capabilities.',
                'repeater' => 'items',
                'default_content' => [
                    'eyebrow' => 'Highlights',
                    'heading' => 'Core Capabilities',
                    'subheading' => 'Built to adapt seamlessly across devices and visual themes.',
                    'items' => [
                        ['title' => 'Unified Design Tokens', 'description' => 'Swap themes without touching underlying page markup.', 'icon' => 'bi-palette', 'image' => ''],
                        ['title' => 'Tenant Isolation', 'description' => 'Strict domain and database boundaries per website.', 'icon' => 'bi-shield-check', 'image' => ''],
                        ['title' => 'Modular Sections', 'description' => 'Reorder, toggle, and customize structured blocks cleanly.', 'icon' => 'bi-layers', 'image' => ''],
                    ],
                ],
            ],
            'testimonials' => [
                'label' => 'Testimonials',
                'component' => 'components.sections.testimonials',
                'template_component' => 'cards',
                'description' => 'Customer quotes with author name, designation, optional portrait, and star rating.',
                'repeater' => 'items',
                'default_content' => [
                    'eyebrow' => 'Client Voices',
                    'heading' => 'Trusted by Ambitious Teams',
                    'items' => [
                        ['name' => 'Elena Vance', 'designation' => 'VP Digital, Northstar', 'content' => 'Transitioning our sites cut launch timelines in half.', 'image' => '', 'rating' => 5],
                        ['name' => 'Marcus Sterling', 'designation' => 'Founder, Studio V', 'content' => 'Clean theme separation lets designers iterate freely.', 'image' => '', 'rating' => 5],
                    ],
                ],
            ],
            'pricing' => [
                'label' => 'Pricing Plans',
                'component' => 'components.sections.pricing',
                'template_component' => 'cards',
                'description' => 'Comparison plans with price, billing period, feature checklist, highlight badge, and CTA.',
                'repeater' => 'items',
                'default_content' => [
                    'eyebrow' => 'Pricing',
                    'heading' => 'Transparent Plans for Every Stage',
                    'items' => [
                        ['name' => 'Starter', 'price' => '$29', 'billing_period' => 'per month', 'description' => 'Ideal for single-brand launches.', 'features' => ['Custom Domain', '4 Visual Themes', 'Standard Support'], 'button_text' => 'Start Starter', 'button_url' => '#contact', 'highlighted' => false],
                        ['name' => 'Growth', 'price' => '$79', 'billing_period' => 'per month', 'description' => 'Built for scaling teams.', 'features' => ['Unlimited Sections', 'Custom Templates', 'Priority Support'], 'button_text' => 'Choose Growth', 'button_url' => '#contact', 'highlighted' => true],
                    ],
                ],
            ],
            'faq' => [
                'label' => 'FAQ Accordion',
                'component' => 'components.sections.faq',
                'template_component' => 'section',
                'description' => 'Structured question-and-answer disclosures.',
                'repeater' => 'items',
                'default_content' => [
                    'eyebrow' => 'Support',
                    'heading' => 'Frequently Asked Questions',
                    'items' => [
                        ['question' => 'Can we switch templates without losing content?', 'answer' => 'Yes. Page content and sections remain preserved when switching templates.'],
                        ['question' => 'Are sections synchronized to tenant databases?', 'answer' => 'Yes. Approved updates propagate cleanly to isolated tenant schemas.'],
                    ],
                ],
            ],
            'cta' => [
                'label' => 'Call to Action',
                'component' => 'components.sections.cta',
                'template_component' => 'section',
                'description' => 'Focused conversion banner with headline, summary, background style, and primary action button.',
                'repeater' => null,
                'default_content' => [
                    'eyebrow' => 'Ready to Launch',
                    'heading' => 'Bring Your Website Vision Online Today',
                    'body' => 'Configure domains, apply your preferred theme, and publish in minutes.',
                    'button_text' => 'Start Free Trial',
                    'button_url' => '#contact',
                    'background_style' => 'accent',
                ],
            ],
            'contact' => [
                'label' => 'Contact Section',
                'component' => 'components.sections.contact',
                'template_component' => 'section',
                'description' => 'Structured contact details (email, phone, address) and optional inquiry form.',
                'repeater' => null,
                'default_content' => [
                    'eyebrow' => 'Get in Touch',
                    'heading' => 'Contact Our Team',
                    'body' => 'Reach out for project inquiries, partnership opportunities, or support.',
                    'email' => 'hello@example.com',
                    'phone' => '+1 (555) 010-2000',
                    'address' => '250 Meridian Ave, Suite 400',
                    'show_contact_form' => true,
                    'additional_details' => 'Monday – Friday, 9:00 AM – 6:00 PM',
                ],
            ],
            'gallery' => [
                'label' => 'Media Gallery',
                'component' => 'components.sections.gallery',
                'template_component' => 'cards',
                'description' => 'Responsive showcase grid for portfolio imagery, captions, and optional links.',
                'repeater' => 'items',
                'default_content' => [
                    'eyebrow' => 'Gallery',
                    'heading' => 'Selected Visual Works',
                    'subheading' => 'Highlights from recent installations and digital projects.',
                    'items' => [
                        ['title' => 'Editorial Monograph', 'description' => 'Art direction and web typography.', 'image' => '', 'link_url' => '#'],
                        ['title' => 'Architecture Archive', 'description' => 'Minimal digital exhibition.', 'image' => '', 'link_url' => '#'],
                    ],
                ],
            ],
            'text' => [
                'label' => 'Rich Text Block',
                'component' => 'components.sections.text',
                'template_component' => 'section',
                'description' => 'Sanitized rich text editorial block with alignment and background settings.',
                'repeater' => null,
                'default_content' => [
                    'eyebrow' => 'Editorial',
                    'heading' => 'Structured Editorial Content',
                    'body' => '<p>Share detailed narrative copy, announcements, or policy documentation formatted cleanly with theme typography.</p>',
                    'alignment' => 'left',
                    'background_style' => 'surface',
                ],
            ],
            'footer' => [
                'label' => 'Site Footer',
                'component' => 'components.sections.footer',
                'template_component' => 'section',
                'description' => 'Footer band with brand logo, summary, navigation links, social channels, contact details, and copyright.',
                'repeater' => 'nav_links',
                'default_content' => [
                    'logo' => '',
                    'body' => 'Crafted with structured templates and isolated multi-tenant publishing.',
                    'copyright_text' => '© 2026 All rights reserved.',
                    'email' => 'hello@example.com',
                    'phone' => '',
                    'address' => '',
                    'nav_links' => [
                        ['label' => 'Privacy Policy', 'url' => '/privacy', 'sort_order' => 1, 'visible' => true],
                        ['label' => 'Terms of Service', 'url' => '/terms', 'sort_order' => 2, 'visible' => true],
                    ],
                    'social_links' => [
                        ['platform' => 'LinkedIn', 'url' => 'https://linkedin.com', 'visible' => true],
                        ['platform' => 'GitHub', 'url' => 'https://github.com', 'visible' => true],
                    ],
                ],
            ],
        ];
    }

    /**
     * Resolve canonical section type from an input type or legacy alias.
     */
    public function canonicalType(string $sectionType): string
    {
        $normalized = strtolower(trim($sectionType));

        return self::TYPE_ALIASES[$normalized] ?? $normalized;
    }

    /**
     * Check whether a section type (canonical or alias) is registered.
     */
    public function isValidType(string $sectionType): bool
    {
        $canonical = $this->canonicalType($sectionType);

        return in_array($canonical, self::CANONICAL_TYPES, true);
    }

    /**
     * Return all permitted section types including legacy blueprint aliases.
     *
     * @return list<string>
     */
    public function allowedTypes(): array
    {
        return array_values(array_unique(array_merge(self::CANONICAL_TYPES, array_keys(self::TYPE_ALIASES))));
    }

    /**
     * Resolve a safe Blade view path for the given section type, failing safely for unknown types.
     */
    public function resolveComponentView(string $sectionType): string
    {
        $canonical = $this->canonicalType($sectionType);
        $definitions = $this->definitions();

        if (isset($definitions[$canonical])) {
            $viewPath = $definitions[$canonical]['component'];
            if (View::exists($viewPath)) {
                return $viewPath;
            }
        }

        return 'components.sections.fallback';
    }

    /**
     * Return structured default content array for a given section type.
     *
     * @return array<string, mixed>
     */
    public function defaultContent(string $sectionType): array
    {
        $canonical = $this->canonicalType($sectionType);
        $definitions = $this->definitions();

        return $definitions[$canonical]['default_content'] ?? [
            'heading' => 'New Section',
            'body' => 'Enter section content here.',
        ];
    }

    /**
     * Return all 13 section definitions formatted cleanly for Page management UI, highlighting template blueprint types.
     *
     * @return array<string, array<string, mixed>>
     */
    public function catalogForPage(?Page $page = null): array
    {
        $definitions = $this->definitions();
        $blueprintTypes = [];

        $template = $page?->template ?? $page?->website?->template;
        if ($template && is_array($template->section_blueprint['sections'] ?? null)) {
            foreach ($template->section_blueprint['sections'] as $entry) {
                $t = $this->canonicalType((string) ($entry['section_type'] ?? ''));
                if ($t !== '') {
                    $blueprintTypes[] = $t;
                }
            }
        }

        $catalog = [];
        foreach ($definitions as $type => $def) {
            $catalog[$type] = array_merge($def, [
                'type' => $type,
                'recommended_by_template' => in_array($type, $blueprintTypes, true),
            ]);
        }

        return $catalog;
    }

    /**
     * Parse and validate raw JSON string for a section type without overwriting existing data on error.
     *
     * @return array<string, mixed>
     *
     * @throws InvalidArgumentException
     */
    public function parseAndValidateJson(string $sectionType, string $rawJson): array
    {
        $decoded = json_decode($rawJson, true);
        if (json_last_error() !== JSON_ERROR_NONE || ! is_array($decoded)) {
            throw new InvalidArgumentException('Section content JSON must be a valid JSON object: '.json_last_error_msg());
        }

        return $this->validateStructuredContent($sectionType, $decoded);
    }

    /**
     * Build structured content from form request inputs & repeaters, preserving existing media paths unless replaced.
     *
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>|null  $existingContent
     * @param  array<string, mixed>  $uploadedFiles
     * @return array<string, mixed>
     */
    public function buildContentFromStructuredInput(
        string $sectionType,
        array $input,
        ?array $existingContent = null,
        ?Website $website = null,
        array $uploadedFiles = []
    ): array {
        $canonical = $this->canonicalType($sectionType);
        $existing = $existingContent ?? [];
        $content = $existing;

        // Clear/replace standard scalar text & media fields cleanly
        $scalarMappings = [
            'eyebrow' => 'eyebrow',
            'heading' => 'heading',
            'subheading' => 'subheading',
            'body' => 'body',
            'description' => 'body',
            'additional_content' => 'additional_content',
            'button_text' => 'button_text',
            'button_url' => 'button_url',
            'secondary_button_text' => 'secondary_button_text',
            'secondary_button_url' => 'secondary_button_url',
            'site_title' => 'site_title',
            'alignment' => 'alignment',
            'layout_variant' => 'layout_variant',
            'background_style' => 'background_style',
            'email' => 'email',
            'phone' => 'phone',
            'address' => 'address',
            'additional_details' => 'additional_details',
            'copyright_text' => 'copyright_text',
        ];

        foreach ($scalarMappings as $inputKey => $targetKey) {
            if (array_key_exists($inputKey, $input)) {
                $val = $input[$inputKey];
                if ($val === null || $val === '') {
                    unset($content[$targetKey]);
                } elseif (in_array($targetKey, ['body', 'additional_content'], true)) {
                    $content[$targetKey] = $canonical === 'text' || $targetKey === 'body'
                        ? $this->sanitizeRichText((string) $val)
                        : trim(strip_tags((string) $val));
                } else {
                    $content[$targetKey] = trim(strip_tags((string) $val));
                }
            }
        }

        if ($canonical === 'about' && array_key_exists('description', $input) && ! array_key_exists('body', $input)) {
            $content['description'] = $content['body'] ?? '';
        }

        // Boolean section flags
        if (array_key_exists('sticky_header', $input) || $canonical === 'header') {
            if (array_key_exists('sticky_header', $input)) {
                $content['sticky_header'] = filter_var($input['sticky_header'], FILTER_VALIDATE_BOOLEAN);
            }
        }
        if (array_key_exists('show_contact_form', $input) || $canonical === 'contact') {
            if (array_key_exists('show_contact_form', $input)) {
                $content['show_contact_form'] = filter_var($input['show_contact_form'], FILTER_VALIDATE_BOOLEAN);
            }
        }

        // Media fields (uploaded file takes precedence, else explicit URL, else preserve existing)
        $mediaFolder = $website ? "websites/{$website->id}/sections" : 'sections';
        if (isset($uploadedFiles['logo_file']) && $uploadedFiles['logo_file'] instanceof UploadedFile) {
            $content['logo'] = 'storage/'.$uploadedFiles['logo_file']->store($mediaFolder, 'public');
        } elseif (array_key_exists('logo', $input)) {
            $content['logo'] = trim((string) $input['logo']);
        }

        if (isset($uploadedFiles['image_file']) && $uploadedFiles['image_file'] instanceof UploadedFile) {
            $stored = 'storage/'.$uploadedFiles['image_file']->store($mediaFolder, 'public');
            $content[$canonical === 'hero' ? 'background_image' : 'image'] = $stored;
        } elseif (array_key_exists('image', $input)) {
            $content['image'] = trim((string) $input['image']);
        } elseif (array_key_exists('background_image', $input)) {
            $content['background_image'] = trim((string) $input['background_image']);
        }

        // Navigation links repeater (Header / Footer)
        if (array_key_exists('nav_links', $input)) {
            $rawNav = is_array($input['nav_links']) ? $input['nav_links'] : [];
            $navLinks = [];
            foreach ($rawNav as $idx => $link) {
                if (! is_array($link)) {
                    continue;
                }
                $label = trim(strip_tags((string) ($link['label'] ?? '')));
                $url = trim((string) ($link['url'] ?? ''));
                if ($label === '' && $url === '') {
                    continue;
                }
                $navLinks[] = [
                    'label' => $label ?: 'Link',
                    'url' => $url ?: '#',
                    'sort_order' => (int) ($link['sort_order'] ?? ($idx + 1)),
                    'visible' => array_key_exists('visible', $link)
                        ? filter_var($link['visible'], FILTER_VALIDATE_BOOLEAN)
                        : true,
                ];
            }
            usort($navLinks, static fn (array $a, array $b): int => $a['sort_order'] <=> $b['sort_order']);
            $content['nav_links'] = $navLinks;
        }

        // Social links repeater (Footer)
        if (array_key_exists('social_links', $input)) {
            $rawSocial = is_array($input['social_links']) ? $input['social_links'] : [];
            $socialLinks = [];
            foreach ($rawSocial as $social) {
                if (! is_array($social)) {
                    continue;
                }
                $platform = trim(strip_tags((string) ($social['platform'] ?? '')));
                $url = trim((string) ($social['url'] ?? ''));
                if ($platform === '' && $url === '') {
                    continue;
                }
                $socialLinks[] = [
                    'platform' => $platform ?: 'Website',
                    'url' => $url ?: '#',
                    'visible' => array_key_exists('visible', $social)
                        ? filter_var($social['visible'], FILTER_VALIDATE_BOOLEAN)
                        : true,
                ];
            }
            $content['social_links'] = $socialLinks;
        }

        // Generic structured items repeater (Services, Features, Testimonials, Pricing, FAQ, Gallery)
        if (array_key_exists('items', $input)) {
            $rawItems = is_array($input['items']) ? $input['items'] : [];
            $items = [];
            $itemImages = is_array($uploadedFiles['item_images'] ?? null) ? $uploadedFiles['item_images'] : [];

            foreach ($rawItems as $idx => $row) {
                if (! is_array($row)) {
                    continue;
                }

                $uploadedItemImg = $itemImages[$idx] ?? null;
                $resolvedItemImage = $uploadedItemImg instanceof UploadedFile
                    ? 'storage/'.$uploadedItemImg->store($mediaFolder, 'public')
                    : trim((string) ($row['image'] ?? ''));

                if ($canonical === 'testimonials') {
                    $name = trim(strip_tags((string) ($row['name'] ?? $row['title'] ?? '')));
                    $quote = trim(strip_tags((string) ($row['content'] ?? $row['description'] ?? '')));
                    if ($name === '' && $quote === '') {
                        continue;
                    }
                    $items[] = [
                        'name' => $name,
                        'designation' => trim(strip_tags((string) ($row['designation'] ?? $row['meta'] ?? ''))),
                        'content' => $quote,
                        'image' => $resolvedItemImage,
                        'rating' => max(1, min(5, (int) ($row['rating'] ?? 5))),
                    ];
                } elseif ($canonical === 'pricing') {
                    $planName = trim(strip_tags((string) ($row['name'] ?? $row['title'] ?? '')));
                    $price = trim(strip_tags((string) ($row['price'] ?? '')));
                    if ($planName === '' && $price === '') {
                        continue;
                    }
                    $featuresList = [];
                    if (is_array($row['features'] ?? null)) {
                        $featuresList = array_values(array_filter(array_map('trim', array_map('strip_tags', $row['features']))));
                    } elseif (! empty($row['features_text'])) {
                        $featuresList = array_values(array_filter(array_map('trim', explode("\n", strip_tags((string) $row['features_text'])))));
                    }
                    $items[] = [
                        'name' => $planName,
                        'price' => $price,
                        'billing_period' => trim(strip_tags((string) ($row['billing_period'] ?? 'per month'))),
                        'description' => trim(strip_tags((string) ($row['description'] ?? ''))),
                        'features' => $featuresList,
                        'button_text' => trim(strip_tags((string) ($row['button_text'] ?? 'Choose Plan'))),
                        'button_url' => trim((string) ($row['button_url'] ?? '#')),
                        'highlighted' => filter_var($row['highlighted'] ?? false, FILTER_VALIDATE_BOOLEAN),
                    ];
                } elseif ($canonical === 'faq') {
                    $q = trim(strip_tags((string) ($row['question'] ?? $row['title'] ?? '')));
                    $a = trim(strip_tags((string) ($row['answer'] ?? $row['description'] ?? '')));
                    if ($q === '' && $a === '') {
                        continue;
                    }
                    $items[] = [
                        'question' => $q,
                        'answer' => $a,
                    ];
                } else {
                    // services, features, gallery
                    $title = trim(strip_tags((string) ($row['title'] ?? $row['name'] ?? '')));
                    $desc = trim(strip_tags((string) ($row['description'] ?? $row['body'] ?? '')));
                    if ($title === '' && $desc === '' && $resolvedItemImage === '') {
                        continue;
                    }
                    $items[] = [
                        'title' => $title,
                        'description' => $desc,
                        'icon' => trim(strip_tags((string) ($row['icon'] ?? ''))),
                        'image' => $resolvedItemImage,
                        'link_url' => trim((string) ($row['link_url'] ?? '')),
                    ];
                }
            }
            $content['items'] = $items;
        }

        return $this->validateStructuredContent($sectionType, $content);
    }

    /**
     * Validate content structure rules cleanly per section type (emails, URLs, ratings, repeaters, sanitization).
     *
     * @param  array<string, mixed>  $content
     * @return array<string, mixed>
     *
     * @throws InvalidArgumentException
     */
    public function validateStructuredContent(string $sectionType, array $content): array
    {
        $canonical = $this->canonicalType($sectionType);

        if (! $this->isValidType($sectionType)) {
            throw new InvalidArgumentException("Unsupported section type '{$sectionType}'.");
        }

        // Validate email fields cleanly if supplied
        if (! empty($content['email']) && filter_var((string) $content['email'], FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('Contact email address must be a valid email.');
        }

        // Validate URL safety across buttons, navigation, and social links
        foreach (['button_url', 'secondary_button_url'] as $urlKey) {
            if (! empty($content[$urlKey]) && ! $this->isPermittedUrl((string) $content[$urlKey])) {
                throw new InvalidArgumentException("URL '{$urlKey}' must start with '/', '#', or http(s)://.");
            }
        }

        if (isset($content['nav_links'])) {
            if (! is_array($content['nav_links'])) {
                throw new InvalidArgumentException('Navigation links must be an array.');
            }
            foreach ($content['nav_links'] as $idx => $link) {
                if (! is_array($link)) {
                    throw new InvalidArgumentException("Navigation link at index {$idx} must be an object.");
                }
                $url = (string) ($link['url'] ?? '#');
                if ($url !== '' && ! $this->isPermittedUrl($url)) {
                    throw new InvalidArgumentException("Navigation link #{$idx} URL is invalid or unsafe.");
                }
            }
        }

        if (isset($content['social_links'])) {
            if (! is_array($content['social_links'])) {
                throw new InvalidArgumentException('Social links must be an array.');
            }
            foreach ($content['social_links'] as $idx => $social) {
                if (! is_array($social)) {
                    throw new InvalidArgumentException("Social link at index {$idx} must be an object.");
                }
                $url = (string) ($social['url'] ?? '#');
                if ($url !== '' && ! $this->isPermittedUrl($url)) {
                    throw new InvalidArgumentException("Social link #{$idx} URL is invalid or unsafe.");
                }
            }
        }

        if (isset($content['items'])) {
            if (! is_array($content['items'])) {
                throw new InvalidArgumentException('Section repeater items must be an array.');
            }

            foreach ($content['items'] as $idx => $item) {
                if (! is_array($item)) {
                    continue;
                }
                if ($canonical === 'testimonials' && isset($item['rating'])) {
                    $rating = (int) $item['rating'];
                    if ($rating < 1 || $rating > 5) {
                        throw new InvalidArgumentException("Testimonial #{$idx} rating must be between 1 and 5.");
                    }
                }
                foreach (['button_url', 'link_url'] as $itemUrlKey) {
                    if (! empty($item[$itemUrlKey]) && ! $this->isPermittedUrl((string) $item[$itemUrlKey])) {
                        throw new InvalidArgumentException("Repeater item #{$idx} URL is invalid or unsafe.");
                    }
                }
            }
        }

        // Sanitize rich text body safely while keeping custom keys intact
        if (isset($content['body']) && is_string($content['body'])) {
            $content['body'] = $this->sanitizeRichText($content['body']);
        }

        return $content;
    }

    /**
     * Normalize an iterable of PageSection models, stdClass tenant rows, or arrays
     * into a uniform list ready for dedicated section Blade components and theme layouts.
     *
     * @param  iterable<int, mixed>  $sections
     * @return list<array<string, mixed>>
     */
    public function normalizeSections(iterable $sections): array
    {
        $definitions = $this->definitions();
        $normalized = [];

        $collection = $sections instanceof Collection ? $sections : collect($sections);

        foreach ($collection as $section) {
            $status = is_array($section)
                ? (int) ($section['status'] ?? 1)
                : (int) ($section->status ?? 1);

            if ($status !== 1) {
                continue;
            }

            $rawType = is_array($section)
                ? (string) ($section['section_type'] ?? 'text')
                : (string) ($section->section_type ?? 'text');
            $rawType = strtolower(trim($rawType)) ?: 'text';
            $canonicalType = $this->canonicalType($rawType);

            $name = is_array($section)
                ? (string) ($section['section_name'] ?? ucfirst($canonicalType))
                : (string) ($section->section_name ?? ucfirst($canonicalType));

            $sortOrder = is_array($section)
                ? (int) ($section['sort_order'] ?? 0)
                : (int) ($section->sort_order ?? 0);

            $rawContent = is_array($section)
                ? ($section['content'] ?? [])
                : ($section->content ?? []);

            $content = $this->decodeContent($rawContent);

            // Normalize generic repeater items consistently across all schemas
            $items = [];
            if (! empty($content['items']) && is_array($content['items'])) {
                foreach ($content['items'] as $item) {
                    if (is_array($item)) {
                        $items[] = [
                            'title' => (string) ($item['title'] ?? $item['name'] ?? $item['label'] ?? $item['question'] ?? ''),
                            'name' => (string) ($item['name'] ?? $item['title'] ?? ''),
                            'description' => (string) ($item['description'] ?? $item['content'] ?? $item['body'] ?? $item['answer'] ?? $item['text'] ?? ''),
                            'designation' => $this->nullableString($item['designation'] ?? null),
                            'rating' => isset($item['rating']) ? max(1, min(5, (int) $item['rating'])) : 5,
                            'price' => $this->nullableString($item['price'] ?? null),
                            'billing_period' => $this->nullableString($item['billing_period'] ?? null),
                            'features' => is_array($item['features'] ?? null) ? $item['features'] : [],
                            'highlighted' => (bool) ($item['highlighted'] ?? false),
                            'button_text' => $this->nullableString($item['button_text'] ?? null),
                            'button_url' => $this->sanitizeUrl((string) ($item['button_url'] ?? $item['link_url'] ?? '#')),
                            'link_url' => $this->nullableString($item['link_url'] ?? null) ? $this->sanitizeUrl((string) $item['link_url']) : null,
                            'icon' => $this->nullableString($item['icon'] ?? null),
                            'image' => $this->nullableString($item['image'] ?? null),
                            'badge' => isset($item['badge']) ? (string) $item['badge'] : null,
                            'meta' => isset($item['meta']) ? (string) $item['meta'] : null,
                        ];
                    } else {
                        $items[] = [
                            'title' => (string) $item,
                            'name' => (string) $item,
                            'description' => '',
                            'designation' => null,
                            'rating' => 5,
                            'price' => null,
                            'billing_period' => null,
                            'features' => [],
                            'highlighted' => false,
                            'button_text' => null,
                            'button_url' => '#',
                            'link_url' => null,
                            'icon' => null,
                            'image' => null,
                            'badge' => null,
                            'meta' => null,
                        ];
                    }
                }
            }

            $navLinks = [];
            if (! empty($content['nav_links']) && is_array($content['nav_links'])) {
                foreach ($content['nav_links'] as $idx => $link) {
                    if (! is_array($link)) {
                        continue;
                    }
                    if (array_key_exists('visible', $link) && ! filter_var($link['visible'], FILTER_VALIDATE_BOOLEAN)) {
                        continue;
                    }
                    $navLinks[] = [
                        'label' => trim((string) ($link['label'] ?? 'Link')),
                        'url' => $this->sanitizeUrl((string) ($link['url'] ?? '#')),
                        'sort_order' => (int) ($link['sort_order'] ?? ($idx + 1)),
                    ];
                }
                usort($navLinks, static fn (array $a, array $b): int => $a['sort_order'] <=> $b['sort_order']);
            }

            $socialLinks = [];
            if (! empty($content['social_links']) && is_array($content['social_links'])) {
                foreach ($content['social_links'] as $social) {
                    if (! is_array($social)) {
                        continue;
                    }
                    if (array_key_exists('visible', $social) && ! filter_var($social['visible'], FILTER_VALIDATE_BOOLEAN)) {
                        continue;
                    }
                    $socialLinks[] = [
                        'platform' => trim((string) ($social['platform'] ?? 'Social')),
                        'url' => $this->sanitizeUrl((string) ($social['url'] ?? '#')),
                    ];
                }
            }

            $bodyValue = $this->nullableString($content['body'] ?? $content['text'] ?? $content['description'] ?? null);
            $safeBodyHtml = $bodyValue !== null ? $this->sanitizeRichText($bodyValue) : null;

            $componentView = $this->resolveComponentView($rawType);
            $templateComponent = $definitions[$canonicalType]['template_component'] ?? 'section';

            $normalized[] = [
                'name' => $name,
                'type' => $rawType,
                'canonical_type' => $canonicalType,
                'component' => $templateComponent,
                'component_view' => $componentView,
                'sort_order' => $sortOrder,
                'eyebrow' => $this->nullableString($content['eyebrow'] ?? null),
                'heading' => $this->nullableString($content['heading'] ?? $content['title'] ?? null),
                'subheading' => $this->nullableString($content['subheading'] ?? $content['subtitle'] ?? null),
                'body' => $bodyValue,
                'safe_body_html' => $safeBodyHtml,
                'additional_content' => $this->nullableString($content['additional_content'] ?? null),
                'site_title' => $this->nullableString($content['site_title'] ?? null),
                'logo' => $this->nullableString($content['logo'] ?? null),
                'image' => $this->nullableString($content['image'] ?? null),
                'background_image' => $this->nullableString($content['background_image'] ?? null),
                'sticky_header' => (bool) ($content['sticky_header'] ?? false),
                'alignment' => in_array($content['alignment'] ?? '', ['left', 'center', 'right'], true) ? $content['alignment'] : 'left',
                'background_style' => in_array($content['background_style'] ?? '', ['surface', 'accent', 'subtle', 'dark'], true) ? $content['background_style'] : 'surface',
                'email' => $this->nullableString($content['email'] ?? null),
                'phone' => $this->nullableString($content['phone'] ?? null),
                'address' => $this->nullableString($content['address'] ?? null),
                'additional_details' => $this->nullableString($content['additional_details'] ?? null),
                'show_contact_form' => (bool) ($content['show_contact_form'] ?? false),
                'copyright_text' => $this->nullableString($content['copyright_text'] ?? null),
                'button_text' => $this->nullableString($content['button_text'] ?? $content['cta_text'] ?? null),
                'button_url' => $this->sanitizeUrl((string) ($content['button_url'] ?? $content['cta_url'] ?? '#')),
                'secondary_button_text' => $this->nullableString($content['secondary_button_text'] ?? null),
                'secondary_button_url' => $this->sanitizeUrl((string) ($content['secondary_button_url'] ?? '#')),
                'nav_links' => $navLinks,
                'social_links' => $socialLinks,
                'items' => $items,
                'raw' => $content,
            ];
        }

        usort($normalized, static fn (array $a, array $b): int => $a['sort_order'] <=> $b['sort_order']);

        return $normalized;
    }

    /**
     * Strip dangerous HTML tags, event attributes, and scriptable URIs while preserving safe formatting HTML.
     */
    public function sanitizeRichText(string $html): string
    {
        $clean = preg_replace('/<script\b[^>]*>.*?<\/script>/is', '', $html) ?? $html;
        $clean = preg_replace('/<(iframe|object|embed|style|form|input|button|textarea|select|meta|link)\b[^>]*>.*?<\/\1>/is', '', $clean) ?? $clean;
        $clean = preg_replace('/<(iframe|object|embed|meta|link|input)\b[^>]*\/?>/is', '', $clean) ?? $clean;
        $clean = strip_tags($clean, '<p><br><strong><b><em><i><u><ul><ol><li><a><h2><h3><h4><blockquote><code>');
        $clean = preg_replace('/\s+on[a-z]+\s*=\s*(["\']).*?\1/is', '', $clean) ?? $clean;
        $clean = preg_replace('/\s+on[a-z]+\s*=[^\s>]+/is', '', $clean) ?? $clean;
        $clean = preg_replace('/href\s*=\s*(["\'])\s*(?:javascript|vbscript|data):.*?\1/is', 'href="#"', $clean) ?? $clean;

        return trim($clean);
    }

    /**
     * Decode section content whether supplied as array, JSON string, or plain text.
     *
     * @return array<string, mixed>
     */
    protected function decodeContent(mixed $rawContent): array
    {
        if (is_array($rawContent)) {
            return $rawContent;
        }

        if (is_string($rawContent) && trim($rawContent) !== '') {
            $decoded = json_decode($rawContent, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                return $decoded;
            }

            return ['body' => $rawContent];
        }

        return [];
    }

    protected function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    protected function isPermittedUrl(string $url): bool
    {
        $trimmed = trim($url);
        if ($trimmed === '' || $trimmed === '#' || str_starts_with($trimmed, '/') || str_starts_with($trimmed, '#')) {
            return ! preg_match('/^(?:javascript|vbscript|data):/i', $trimmed);
        }

        if (preg_match('/^mailto:[a-zA-Z0-9._%+\-]+@[a-zA-Z0-9.\-]+\.[a-zA-Z]{2,}$/i', $trimmed) === 1) {
            return true;
        }

        if (preg_match('/^tel:[+0-9\-()\s]{3,30}$/i', $trimmed) === 1) {
            return true;
        }

        return filter_var($trimmed, FILTER_VALIDATE_URL) !== false
            && preg_match('/^https?:\/\//i', $trimmed) === 1;
    }

    /**
     * Allow safe relative paths, hash anchors, mailto/tel, and HTTP(S) URLs only.
     */
    protected function sanitizeUrl(string $url): string
    {
        $trimmed = trim($url);
        if ($this->isPermittedUrl($trimmed)) {
            return $trimmed === '' ? '#' : $trimmed;
        }

        return '#';
    }
}
