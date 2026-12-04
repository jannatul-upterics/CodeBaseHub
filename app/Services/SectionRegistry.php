<?php

namespace App\Services;

use Illuminate\Support\Collection;

class SectionRegistry
{
    /**
     * Canonical section definitions shared across themes, templates, and pages.
     *
     * @return array<string, array{label: string, component: string, description: string}>
     */
    public function definitions(): array
    {
        return [
            'hero' => [
                'label' => 'Hero Banner',
                'component' => 'hero',
                'description' => 'Primary above-the-fold headline, summary, and action buttons.',
            ],
            'features' => [
                'label' => 'Features Grid',
                'component' => 'cards',
                'description' => 'Multi-column highlight cards showcasing capabilities.',
            ],
            'cards' => [
                'label' => 'Cards Showcase',
                'component' => 'cards',
                'description' => 'Structured card collection with titles and descriptions.',
            ],
            'stats' => [
                'label' => 'Metrics & Stats',
                'component' => 'cards',
                'description' => 'Key metrics or social proof callout blocks.',
            ],
            'testimonials' => [
                'label' => 'Testimonials',
                'component' => 'cards',
                'description' => 'Customer quotes and editorial endorsements.',
            ],
            'pricing' => [
                'label' => 'Pricing Tiers',
                'component' => 'cards',
                'description' => 'Comparison plans and call-to-action links.',
            ],
            'cta' => [
                'label' => 'Call to Action',
                'component' => 'section',
                'description' => 'Focused conversion banner with supporting action button.',
            ],
            'faq' => [
                'label' => 'Frequently Asked Questions',
                'component' => 'section',
                'description' => 'Structured question-and-answer disclosures.',
            ],
            'text_block' => [
                'label' => 'Rich Text Block',
                'component' => 'section',
                'description' => 'Editorial prose section for articles and details.',
            ],
            'content' => [
                'label' => 'Content Section',
                'component' => 'section',
                'description' => 'General-purpose structured content section.',
            ],
            'gallery' => [
                'label' => 'Showcase Gallery',
                'component' => 'cards',
                'description' => 'Visual showcase grid for media and portfolio items.',
            ],
            'newsletter' => [
                'label' => 'Newsletter Signup',
                'component' => 'section',
                'description' => 'Subscription invitation banner.',
            ],
        ];
    }

    /**
     * Normalize an iterable of PageSection models, stdClass tenant rows, or arrays
     * into a uniform list ready for any theme layout.
     *
     * @param  iterable<int, mixed>  $sections
     * @return list<array{
     *     name: string,
     *     type: string,
     *     component: string,
     *     sort_order: int,
     *     heading: ?string,
     *     subheading: ?string,
     *     eyebrow: ?string,
     *     body: ?string,
     *     button_text: ?string,
     *     button_url: string,
     *     secondary_button_text: ?string,
     *     secondary_button_url: string,
     *     items: list<array{title: string, description: string, badge: ?string, meta: ?string}>
     * }>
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

            $type = is_array($section)
                ? (string) ($section['section_type'] ?? 'content')
                : (string) ($section->section_type ?? 'content');
            $type = strtolower(trim($type)) ?: 'content';

            $name = is_array($section)
                ? (string) ($section['section_name'] ?? ucfirst($type))
                : (string) ($section->section_name ?? ucfirst($type));

            $sortOrder = is_array($section)
                ? (int) ($section['sort_order'] ?? 0)
                : (int) ($section->sort_order ?? 0);

            $rawContent = is_array($section)
                ? ($section['content'] ?? [])
                : ($section->content ?? []);

            $content = $this->decodeContent($rawContent);

            $items = [];
            if (! empty($content['items']) && is_array($content['items'])) {
                foreach ($content['items'] as $item) {
                    if (is_array($item)) {
                        $items[] = [
                            'title' => (string) ($item['title'] ?? $item['label'] ?? $item['question'] ?? ''),
                            'description' => (string) ($item['description'] ?? $item['body'] ?? $item['answer'] ?? $item['text'] ?? ''),
                            'badge' => isset($item['badge']) ? (string) $item['badge'] : null,
                            'meta' => isset($item['meta']) ? (string) $item['meta'] : null,
                        ];
                    } else {
                        $items[] = [
                            'title' => (string) $item,
                            'description' => '',
                            'badge' => null,
                            'meta' => null,
                        ];
                    }
                }
            }

            $component = $definitions[$type]['component'] ?? 'section';

            $normalized[] = [
                'name' => $name,
                'type' => $type,
                'component' => $component,
                'sort_order' => $sortOrder,
                'eyebrow' => $this->nullableString($content['eyebrow'] ?? null),
                'heading' => $this->nullableString($content['heading'] ?? $content['title'] ?? null),
                'subheading' => $this->nullableString($content['subheading'] ?? $content['subtitle'] ?? null),
                'body' => $this->nullableString($content['body'] ?? $content['text'] ?? $content['description'] ?? null),
                'button_text' => $this->nullableString($content['button_text'] ?? $content['cta_text'] ?? null),
                'button_url' => $this->sanitizeUrl((string) ($content['button_url'] ?? $content['cta_url'] ?? '#')),
                'secondary_button_text' => $this->nullableString($content['secondary_button_text'] ?? null),
                'secondary_button_url' => $this->sanitizeUrl((string) ($content['secondary_button_url'] ?? '#')),
                'items' => $items,
            ];
        }

        usort($normalized, static fn (array $a, array $b): int => $a['sort_order'] <=> $b['sort_order']);

        return $normalized;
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

    /**
     * Allow safe relative paths, hash anchors, and HTTP(S) URLs only.
     */
    protected function sanitizeUrl(string $url): string
    {
        $trimmed = trim($url);
        if ($trimmed === '' || str_starts_with($trimmed, '#') || str_starts_with($trimmed, '/')) {
            return $trimmed === '' ? '#' : $trimmed;
        }

        if (preg_match('/^https?:\/\//i', $trimmed) === 1) {
            return $trimmed;
        }

        return '#';
    }
}
