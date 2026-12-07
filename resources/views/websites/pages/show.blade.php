@extends('layouts.dashboard')

@section('title', $page->title . ' — Sections & Content')
@section('breadcrumb', $page->title)

@section('content')
@include('websites._header', ['activeTab' => 'pages'])

@if ($errors->any())
    <div class="cbh-alert cbh-alert-danger mb-4">
        <i class="bi bi-exclamation-octagon-fill cbh-alert-icon"></i>
        <div>
            <strong>Section validation failed:</strong>
            <ul class="mb-0 mt-1 ps-3">
                @foreach ($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    </div>
@endif

{{-- Page Summary Header --}}
<div class="cbh-card mb-4">
    <div class="cbh-card-body p-4">
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-3">
            <div>
                <div class="d-flex align-items-center gap-2 mb-1 flex-wrap">
                    <h2 class="cbh-card-title mb-0" style="font-size:1.25rem;">{{ $page->title }}</h2>
                    <span class="font-monospace text-muted" style="font-size:0.85rem;">/{{ $page->slug }}</span>
                    @if ($page->is_homepage)
                        <span class="cbh-badge cbh-badge-primary">
                            <i class="bi bi-house-door-fill me-1" style="font-size:0.4rem;"></i>
                            Homepage
                        </span>
                    @endif
                    @if ($page->status === 1)
                        <span class="cbh-badge cbh-badge-success">Published</span>
                    @else
                        <span class="cbh-badge cbh-badge-neutral">Draft</span>
                    @endif
                    <span class="cbh-badge cbh-badge-neutral text-capitalize">{{ $page->page_type }}</span>
                    @if ($page->template)
                        <span class="cbh-badge cbh-badge-primary">{{ $page->template->template_name }}</span>
                    @endif
                </div>
                <div class="text-muted" style="font-size:0.8rem;">
                    Created {{ $page->created_at?->format('M j, Y') ?? '—' }} &middot;
                    Contains {{ $page->sections->count() }} {{ Str::plural('section', $page->sections->count()) }}
                </div>
            </div>

            <div class="d-flex align-items-center gap-2 flex-wrap">
                @if ($page->status === 1)
                    <a href="{{ route('websites.pages.preview', [$website, $page]) }}" target="_blank" class="cbh-btn cbh-btn-secondary">
                        <i class="bi bi-eye"></i>
                        Preview Page
                    </a>
                @endif
                <button type="button" class="cbh-btn cbh-btn-primary" data-bs-toggle="modal" data-bs-target="#addSectionModal">
                    <i class="bi bi-plus-lg"></i>
                    Add Section
                </button>
                <a href="{{ route('websites.pages.edit', [$website, $page]) }}" class="cbh-btn cbh-btn-secondary">
                    <i class="bi bi-pencil"></i>
                    Edit Page
                </a>
                <a href="{{ route('websites.seo.index', ['website' => $website, 'page_id' => $page->id]) }}" class="cbh-btn cbh-btn-secondary">
                    <i class="bi bi-search-heart"></i>
                    Page SEO
                </a>
                <a href="{{ route('websites.pages.index', $website) }}" class="cbh-btn cbh-btn-secondary">
                    <i class="bi bi-arrow-left"></i>
                    Back to Pages
                </a>
            </div>
        </div>
    </div>
</div>

{{-- Page Sections List --}}
<div class="cbh-card">
    <div class="cbh-card-header">
        <div>
            <h3 class="cbh-card-title">Content Sections (All 13 Section Types)</h3>
            <p class="cbh-card-subtitle">Manage, reorder, duplicate, toggle visibility, edit structured repeaters or raw JSON</p>
        </div>
        <button type="button" class="cbh-btn cbh-btn-secondary cbh-btn-sm" data-bs-toggle="modal" data-bs-target="#addSectionModal">
            <i class="bi bi-plus-lg"></i>
            Add Section
        </button>
    </div>

    @if ($page->sections->count() > 0)
        <div class="list-group list-group-flush">
            @foreach ($page->sections as $index => $section)
                @php $content = is_array($section->content) ? $section->content : []; @endphp
                <div class="list-group-item p-3 border-bottom">
                    <div class="d-flex align-items-start justify-content-between gap-3 flex-wrap">
                        <div class="d-flex align-items-center gap-3">
                            {{-- Reorder Controls --}}
                            <div class="d-flex flex-column align-items-center gap-1">
                                <form method="POST" action="{{ route('websites.pages.sections.reorder', [$website, $page]) }}" class="m-0">
                                    @csrf
                                    <input type="hidden" name="section_id" value="{{ $section->id }}">
                                    <input type="hidden" name="direction" value="up">
                                    <button type="submit"
                                            class="btn btn-sm btn-light border p-0 d-flex align-items-center justify-content-center"
                                            style="width:24px;height:22px;"
                                            title="Move Section Up"
                                            {{ $index === 0 ? 'disabled' : '' }}>
                                        <i class="bi bi-chevron-up" style="font-size:0.75rem;"></i>
                                    </button>
                                </form>
                                <span class="font-monospace text-muted small" style="font-size:0.7rem;">#{{ $section->sort_order }}</span>
                                <form method="POST" action="{{ route('websites.pages.sections.reorder', [$website, $page]) }}" class="m-0">
                                    @csrf
                                    <input type="hidden" name="section_id" value="{{ $section->id }}">
                                    <input type="hidden" name="direction" value="down">
                                    <button type="submit"
                                            class="btn btn-sm btn-light border p-0 d-flex align-items-center justify-content-center"
                                            style="width:24px;height:22px;"
                                            title="Move Section Down"
                                            {{ $index === $page->sections->count() - 1 ? 'disabled' : '' }}>
                                        <i class="bi bi-chevron-down" style="font-size:0.75rem;"></i>
                                    </button>
                                </form>
                            </div>

                            {{-- Section Summary --}}
                            <div>
                                <div class="d-flex align-items-center gap-2 mb-1 flex-wrap">
                                    <h4 class="fw-bold text-dark mb-0" style="font-size:0.95rem;">{{ $section->section_name }}</h4>
                                    <span class="cbh-badge cbh-badge-neutral text-capitalize">{{ $section->section_type }}</span>
                                    @if ($section->status === 1)
                                        <span class="badge bg-success-subtle text-success border border-success-subtle" style="font-size:0.68rem;">Active</span>
                                    @else
                                        <span class="badge bg-light text-muted border" style="font-size:0.68rem;">Hidden</span>
                                    @endif
                                </div>

                                <div style="font-size:0.82rem; color:var(--cbh-text-muted);">
                                    @if (!empty($content['site_title']))
                                        <div><strong class="text-secondary">Site Title:</strong> {{ $content['site_title'] }}</div>
                                    @endif
                                    @if (!empty($content['heading']))
                                        <div><strong class="text-secondary">Heading:</strong> {{ $content['heading'] }}</div>
                                    @endif
                                    @if (!empty($content['subheading']))
                                        <div><strong class="text-secondary">Subheading:</strong> {{ $content['subheading'] }}</div>
                                    @endif
                                    @if (!empty($content['body']))
                                        <div class="text-truncate" style="max-width:550px;"><strong class="text-secondary">Body:</strong> {{ Str::limit(strip_tags((string)$content['body']), 90) }}</div>
                                    @endif
                                    @if (!empty($content['email']))
                                        <div><strong class="text-secondary">Email:</strong> {{ $content['email'] }}</div>
                                    @endif
                                    @if (!empty($content['items']) && is_array($content['items']))
                                        <div><strong class="text-secondary">Items:</strong> {{ count($content['items']) }} repeater {{ Str::plural('entry', count($content['items'])) }}</div>
                                    @endif
                                    @if (!empty($content['nav_links']) && is_array($content['nav_links']))
                                        <div><strong class="text-secondary">Links:</strong> {{ count($content['nav_links']) }} navigation {{ Str::plural('link', count($content['nav_links'])) }}</div>
                                    @endif
                                    @if (empty($content))
                                        <em class="text-muted">No content parameters defined.</em>
                                    @endif
                                </div>
                            </div>
                        </div>

                        {{-- Section Actions --}}
                        <div class="d-flex gap-1 flex-wrap">
                            <form method="POST" action="{{ route('websites.pages.sections.toggle', [$website, $page, $section]) }}" class="m-0">
                                @csrf
                                @method('PATCH')
                                <button type="submit" class="cbh-btn cbh-btn-secondary cbh-btn-sm" title="{{ $section->status === 1 ? 'Hide Section' : 'Enable Section' }}">
                                    <i class="bi {{ $section->status === 1 ? 'bi-eye-slash' : 'bi-eye' }}"></i>
                                    {{ $section->status === 1 ? 'Hide' : 'Enable' }}
                                </button>
                            </form>

                            <form method="POST" action="{{ route('websites.pages.sections.duplicate', [$website, $page, $section]) }}" class="m-0">
                                @csrf
                                <button type="submit" class="cbh-btn cbh-btn-secondary cbh-btn-sm" title="Duplicate Section">
                                    <i class="bi bi-copy"></i>
                                    Duplicate
                                </button>
                            </form>

                            <form method="POST" action="{{ route('websites.pages.sections.restore_default', [$website, $page, $section]) }}" class="m-0">
                                @csrf
                                <button type="submit" class="cbh-btn cbh-btn-secondary cbh-btn-sm" title="Restore Section Type Defaults">
                                    <i class="bi bi-arrow-counterclockwise"></i>
                                </button>
                            </form>

                            <button type="button"
                                    class="cbh-btn cbh-btn-secondary cbh-btn-sm"
                                    data-bs-toggle="modal"
                                    data-bs-target="#editSectionModal-{{ $section->id }}">
                                <i class="bi bi-pencil"></i>
                                Edit
                            </button>

                            <button type="button"
                                    class="cbh-btn cbh-btn-danger cbh-btn-sm"
                                    data-bs-toggle="modal"
                                    data-bs-target="#deleteSectionModal-{{ $section->id }}">
                                <i class="bi bi-trash"></i>
                            </button>
                        </div>
                    </div>

                    {{-- Edit Section Modal --}}
                    <div class="modal fade" id="editSectionModal-{{ $section->id }}" tabindex="-1" aria-hidden="true">
                        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
                            <div class="modal-content" style="border-radius:12px;">
                                <div class="modal-header border-bottom">
                                    <h5 class="modal-title fw-bold">Edit Section: {{ $section->section_name }}</h5>
                                    <button type="button" class="btn-close btn-sm" data-bs-dismiss="modal"></button>
                                </div>
                                <form method="POST" action="{{ route('websites.pages.sections.update', [$website, $page, $section]) }}" enctype="multipart/form-data">
                                    @csrf
                                    @method('PUT')
                                    <div class="modal-body p-4">
                                        @include('websites.pages._section_form', [
                                            'section' => $section,
                                            'website' => $website,
                                            'page' => $page,
                                            'sectionCatalog' => $sectionCatalog ?? null,
                                        ])
                                    </div>
                                    <div class="modal-footer border-top">
                                        <button type="button" class="cbh-btn cbh-btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                        <button type="submit" class="cbh-btn cbh-btn-primary">
                                            <i class="bi bi-check-lg"></i>
                                            Save Changes
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>

                    {{-- Delete Section Modal --}}
                    <div class="modal fade" id="deleteSectionModal-{{ $section->id }}" tabindex="-1" aria-hidden="true">
                        <div class="modal-dialog modal-dialog-centered">
                            <div class="modal-content" style="border-radius:12px;">
                                <div class="modal-header border-bottom">
                                    <h5 class="modal-title fw-bold text-danger">
                                        <i class="bi bi-exclamation-triangle-fill me-1"></i>
                                        Delete Section
                                    </h5>
                                    <button type="button" class="btn-close btn-sm" data-bs-dismiss="modal"></button>
                                </div>
                                <form method="POST" action="{{ route('websites.pages.sections.destroy', [$website, $page, $section]) }}">
                                    @csrf
                                    @method('DELETE')
                                    <div class="modal-body py-3">
                                        Are you sure you want to delete section <strong>{{ $section->section_name }}</strong>?
                                    </div>
                                    <div class="modal-footer border-top">
                                        <button type="button" class="cbh-btn cbh-btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                        <button type="submit" class="cbh-btn cbh-btn-primary" style="background:#dc2626;border-color:#dc2626;">
                                            <i class="bi bi-trash"></i>
                                            Delete Section
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @else
        <div class="p-4">
            <x-empty-state
                icon="bi-layers"
                title="No sections on this page"
                description="Build this page using any of the 13 structured section types."
            >
                <button type="button" class="cbh-btn cbh-btn-primary mt-2" data-bs-toggle="modal" data-bs-target="#addSectionModal">
                    <i class="bi bi-plus-lg"></i>
                    Add First Section
                </button>
            </x-empty-state>
        </div>
    @endif
</div>

{{-- Add Section Modal --}}
<div class="modal fade" id="addSectionModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content" style="border-radius:12px;">
            <div class="modal-header border-bottom">
                <h5 class="modal-title fw-bold">Add Section to {{ $page->title }}</h5>
                <button type="button" class="btn-close btn-sm" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="{{ route('websites.pages.sections.store', [$website, $page]) }}" enctype="multipart/form-data">
                @csrf
                <div class="modal-body p-4">
                    @include('websites.pages._section_form', [
                        'section' => null,
                        'website' => $website,
                        'page' => $page,
                        'sectionCatalog' => $sectionCatalog ?? null,
                    ])
                </div>
                <div class="modal-footer border-top">
                    <button type="button" class="cbh-btn cbh-btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="cbh-btn cbh-btn-primary">
                        <i class="bi bi-plus-lg"></i>
                        Add Section
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

@push('scripts')
@php
    $sectionDefaultsMap = collect($sectionCatalog ?? app(\App\Services\SectionRegistry::class)->catalogForPage($page))
        ->mapWithKeys(fn ($meta, $key) => [$key => $meta['default_content'] ?? []])
        ->all();
@endphp
<script>
(function () {
    const defaultsByType = @json($sectionDefaultsMap);

    function esc(val) {
        return String(val ?? '')
            .replace(/&/g, '&amp;')
            .replace(/"/g, '&quot;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;');
    }

    function renderEditorFields(root, type, data) {
        const container = root.querySelector('[data-role="structured-container"]');
        if (!container) return;

        let html = '';
        const textField = (label, name, val, col = 'col-12 col-md-6', typeAttr = 'text') =>
            `<div class="${col}"><label class="cbh-form-label">${label}</label><input type="${typeAttr}" name="${name}" class="cbh-input" value="${esc(val)}"></div>`;
        const textareaField = (label, name, val, rows = 3) =>
            `<div class="col-12"><label class="cbh-form-label">${label}</label><textarea name="${name}" rows="${rows}" class="cbh-textarea">${esc(val)}</textarea></div>`;

        if (type === 'header') {
            html += textField('Site Title', 'site_title', data.site_title || '');
            html += textField('Logo URL / Path', 'logo', data.logo || '');
            html += `<div class="col-12 col-md-6"><label class="cbh-form-label">Upload Logo File</label><input type="file" name="logo_file" class="cbh-input" accept="image/*"></div>`;
            html += `<div class="col-12 col-md-6 d-flex align-items-end"><div class="form-check form-switch"><input type="hidden" name="sticky_header" value="0"><input class="form-check-input" type="checkbox" name="sticky_header" value="1" ${data.sticky_header ? 'checked' : ''}><label class="form-check-label">Sticky Header</label></div></div>`;
            html += textField('Header CTA Text', 'button_text', data.button_text || '');
            html += textField('Header CTA URL', 'button_url', data.button_url || '');
            html += renderNavLinksRepeater(data.nav_links || []);
        } else if (type === 'hero') {
            html += textField('Eyebrow', 'eyebrow', data.eyebrow || '', 'col-12 col-md-4');
            html += textField('Heading', 'heading', data.heading || '', 'col-12 col-md-8');
            html += textField('Subheading', 'subheading', data.subheading || '', 'col-12');
            html += textareaField('Description', 'body', data.body || '', 3);
            html += textField('Background Image URL', 'background_image', data.background_image || '', 'col-12 col-md-6');
            html += `<div class="col-12 col-md-6"><label class="cbh-form-label">Upload Background Image</label><input type="file" name="image_file" class="cbh-input" accept="image/*"></div>`;
            html += `<div class="col-12 col-md-4"><label class="cbh-form-label">Alignment</label><select name="alignment" class="cbh-select"><option value="left" ${data.alignment === 'left' ? 'selected' : ''}>Left</option><option value="center" ${data.alignment === 'center' ? 'selected' : ''}>Center</option><option value="right" ${data.alignment === 'right' ? 'selected' : ''}>Right</option></select></div>`;
            html += textField('Main CTA Text', 'button_text', data.button_text || '', 'col-12 col-md-4');
            html += textField('Main CTA URL', 'button_url', data.button_url || '', 'col-12 col-md-4');
            html += textField('Secondary CTA Text', 'secondary_button_text', data.secondary_button_text || '', 'col-12 col-md-6');
            html += textField('Secondary CTA URL', 'secondary_button_url', data.secondary_button_url || '', 'col-12 col-md-6');
        } else if (type === 'about') {
            html += textField('Eyebrow', 'eyebrow', data.eyebrow || '', 'col-12 col-md-4');
            html += textField('Section Heading', 'heading', data.heading || '', 'col-12 col-md-8');
            html += textareaField('Description', 'body', data.body || data.description || '', 3);
            html += textareaField('Additional Content', 'additional_content', data.additional_content || '', 2);
            html += textField('Image URL', 'image', data.image || '', 'col-12 col-md-6');
            html += `<div class="col-12 col-md-6"><label class="cbh-form-label">Upload Image</label><input type="file" name="image_file" class="cbh-input" accept="image/*"></div>`;
            html += textField('CTA Text', 'button_text', data.button_text || '');
            html += textField('CTA URL', 'button_url', data.button_url || '');
        } else if (type === 'cta') {
            html += textField('Eyebrow', 'eyebrow', data.eyebrow || '', 'col-12 col-md-4');
            html += textField('Heading', 'heading', data.heading || '', 'col-12 col-md-8');
            html += textareaField('Description', 'body', data.body || '', 3);
            html += textField('Button Text', 'button_text', data.button_text || '', 'col-12 col-md-4');
            html += textField('Button URL', 'button_url', data.button_url || '', 'col-12 col-md-4');
            html += `<div class="col-12 col-md-4"><label class="cbh-form-label">Background</label><select name="background_style" class="cbh-select"><option value="surface" ${data.background_style === 'surface' ? 'selected' : ''}>Surface</option><option value="accent" ${data.background_style === 'accent' ? 'selected' : ''}>Accent</option><option value="subtle" ${data.background_style === 'subtle' ? 'selected' : ''}>Subtle</option><option value="dark" ${data.background_style === 'dark' ? 'selected' : ''}>Dark</option></select></div>`;
        } else if (type === 'contact') {
            html += textField('Eyebrow', 'eyebrow', data.eyebrow || '', 'col-12 col-md-4');
            html += textField('Section Heading', 'heading', data.heading || '', 'col-12 col-md-8');
            html += textareaField('Description', 'body', data.body || '', 2);
            html += textField('Email Address', 'email', data.email || '', 'col-12 col-md-4', 'email');
            html += textField('Phone', 'phone', data.phone || '', 'col-12 col-md-4');
            html += textField('Address', 'address', data.address || '', 'col-12 col-md-4');
            html += textareaField('Additional Details', 'additional_details', data.additional_details || '', 2);
            html += `<div class="col-12"><div class="form-check form-switch"><input type="hidden" name="show_contact_form" value="0"><input class="form-check-input" type="checkbox" name="show_contact_form" value="1" ${data.show_contact_form ? 'checked' : ''}><label class="form-check-label">Show Contact Inquiry Form</label></div></div>`;
        } else if (type === 'text') {
            html += textField('Eyebrow', 'eyebrow', data.eyebrow || '', 'col-12 col-md-4');
            html += textField('Heading', 'heading', data.heading || '', 'col-12 col-md-8');
            html += textareaField('Rich Text Content', 'body', data.body || '', 5);
            html += `<div class="col-12 col-md-6"><label class="cbh-form-label">Alignment</label><select name="alignment" class="cbh-select"><option value="left" ${data.alignment === 'left' ? 'selected' : ''}>Left</option><option value="center" ${data.alignment === 'center' ? 'selected' : ''}>Center</option><option value="right" ${data.alignment === 'right' ? 'selected' : ''}>Right</option></select></div>`;
            html += `<div class="col-12 col-md-6"><label class="cbh-form-label">Background</label><select name="background_style" class="cbh-select"><option value="surface" ${data.background_style === 'surface' ? 'selected' : ''}>Surface</option><option value="subtle" ${data.background_style === 'subtle' ? 'selected' : ''}>Subtle</option><option value="accent" ${data.background_style === 'accent' ? 'selected' : ''}>Accent</option><option value="dark" ${data.background_style === 'dark' ? 'selected' : ''}>Dark</option></select></div>`;
        } else if (type === 'footer') {
            html += textField('Logo URL / Path', 'logo', data.logo || '');
            html += `<div class="col-12 col-md-6"><label class="cbh-form-label">Upload Logo File</label><input type="file" name="logo_file" class="cbh-input" accept="image/*"></div>`;
            html += textareaField('Footer Description', 'body', data.body || '', 2);
            html += textField('Copyright Text', 'copyright_text', data.copyright_text || '', 'col-12 col-md-6');
            html += textField('Contact Email', 'email', data.email || '', 'col-12 col-md-6', 'email');
            html += textField('Contact Phone', 'phone', data.phone || '');
            html += textField('Contact Address', 'address', data.address || '');
            html += renderNavLinksRepeater(data.nav_links || []);
            html += renderSocialLinksRepeater(data.social_links || []);
        } else {
            // Repeater section types: services, features, testimonials, pricing, faq, gallery
            html += textField('Eyebrow', 'eyebrow', data.eyebrow || '', 'col-12 col-md-4');
            html += textField('Section Heading', 'heading', data.heading || '', 'col-12 col-md-8');
            if (['services', 'features', 'gallery'].includes(type)) {
                html += textField('Section Description', 'subheading', data.subheading || '', 'col-12');
            }
            html += renderItemsRepeater(type, data.items || []);
        }

        container.innerHTML = html;
        bindRepeaterEvents(root, type);
    }

    function renderNavLinksRepeater(links) {
        const rows = (Array.isArray(links) ? links : []).map((l, i) => navRowHtml(i, l)).join('');
        return `<div class="col-12 mt-2" data-repeater="nav_links">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <label class="cbh-form-label mb-0">Navigation Links</label>
                <button type="button" class="btn btn-sm btn-outline-primary" data-add-row="nav_links">+ Add Link</button>
            </div>
            <div class="d-flex flex-column gap-2" data-rows>${rows}</div>
        </div>`;
    }

    function navRowHtml(i, l = {}) {
        return `<div class="border rounded p-2 bg-light row g-2 align-items-center" data-row>
            <div class="col-12 col-md-4"><input type="text" name="nav_links[${i}][label]" class="cbh-input" placeholder="Link Label" value="${esc(l.label || '')}"></div>
            <div class="col-12 col-md-4"><input type="text" name="nav_links[${i}][url]" class="cbh-input font-monospace" placeholder="/about or https://..." value="${esc(l.url || '')}"></div>
            <div class="col-4 col-md-1"><input type="number" name="nav_links[${i}][sort_order]" class="cbh-input" value="${esc(l.sort_order ?? (i + 1))}"></div>
            <div class="col-4 col-md-2"><select name="nav_links[${i}][visible]" class="cbh-select"><option value="1" ${l.visible === false ? '' : 'selected'}>Visible</option><option value="0" ${l.visible === false ? 'selected' : ''}>Hidden</option></select></div>
            <div class="col-4 col-md-1 text-end"><button type="button" class="btn btn-sm btn-outline-danger" data-remove-row>&times;</button></div>
        </div>`;
    }

    function renderSocialLinksRepeater(links) {
        const rows = (Array.isArray(links) ? links : []).map((s, i) => socialRowHtml(i, s)).join('');
        return `<div class="col-12 mt-2" data-repeater="social_links">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <label class="cbh-form-label mb-0">Social Media Links</label>
                <button type="button" class="btn btn-sm btn-outline-primary" data-add-row="social_links">+ Add Social</button>
            </div>
            <div class="d-flex flex-column gap-2" data-rows>${rows}</div>
        </div>`;
    }

    function socialRowHtml(i, s = {}) {
        return `<div class="border rounded p-2 bg-light row g-2 align-items-center" data-row>
            <div class="col-12 col-md-4"><input type="text" name="social_links[${i}][platform]" class="cbh-input" placeholder="Platform (e.g. LinkedIn)" value="${esc(s.platform || '')}"></div>
            <div class="col-12 col-md-5"><input type="text" name="social_links[${i}][url]" class="cbh-input font-monospace" placeholder="https://..." value="${esc(s.url || '')}"></div>
            <div class="col-8 col-md-2"><select name="social_links[${i}][visible]" class="cbh-select"><option value="1" ${s.visible === false ? '' : 'selected'}>Visible</option><option value="0" ${s.visible === false ? 'selected' : ''}>Hidden</option></select></div>
            <div class="col-4 col-md-1 text-end"><button type="button" class="btn btn-sm btn-outline-danger" data-remove-row>&times;</button></div>
        </div>`;
    }

    function renderItemsRepeater(type, items) {
        const rows = (Array.isArray(items) ? items : []).map((it, i) => itemRowHtml(type, i, it)).join('');
        return `<div class="col-12 mt-2" data-repeater="items">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <label class="cbh-form-label mb-0 text-capitalize">${type} Repeater Items</label>
                <button type="button" class="btn btn-sm btn-outline-primary" data-add-row="items">+ Add Item</button>
            </div>
            <div class="d-flex flex-column gap-2" data-rows>${rows}</div>
        </div>`;
    }

    function itemRowHtml(type, i, item = {}) {
        let fields = '';
        if (type === 'testimonials') {
            fields = `
                <div class="col-12 col-md-4"><input type="text" name="items[${i}][name]" class="cbh-input" placeholder="Customer Name" value="${esc(item.name || item.title || '')}"></div>
                <div class="col-12 col-md-4"><input type="text" name="items[${i}][designation]" class="cbh-input" placeholder="Designation" value="${esc(item.designation || '')}"></div>
                <div class="col-12 col-md-2"><input type="number" min="1" max="5" name="items[${i}][rating]" class="cbh-input" value="${esc(item.rating ?? 5)}"></div>
                <div class="col-12 col-md-2 text-end"><button type="button" class="btn btn-sm btn-outline-secondary" data-move-up>&uarr;</button> <button type="button" class="btn btn-sm btn-outline-secondary" data-move-down>&darr;</button> <button type="button" class="btn btn-sm btn-outline-danger" data-remove-row>&times;</button></div>
                <div class="col-12 col-md-8"><textarea name="items[${i}][content]" rows="2" class="cbh-textarea" placeholder="Testimonial quote">${esc(item.content || item.description || '')}</textarea></div>
                <div class="col-12 col-md-4"><input type="text" name="items[${i}][image]" class="cbh-input" placeholder="Portrait URL" value="${esc(item.image || '')}"></div>`;
        } else if (type === 'pricing') {
            const featText = Array.isArray(item.features) ? item.features.join('\n') : (item.features_text || '');
            fields = `
                <div class="col-12 col-md-4"><input type="text" name="items[${i}][name]" class="cbh-input" placeholder="Plan Name" value="${esc(item.name || '')}"></div>
                <div class="col-6 col-md-3"><input type="text" name="items[${i}][price]" class="cbh-input" placeholder="Price ($49)" value="${esc(item.price || '')}"></div>
                <div class="col-6 col-md-3"><input type="text" name="items[${i}][billing_period]" class="cbh-input" placeholder="Billing Period" value="${esc(item.billing_period || 'per month')}"></div>
                <div class="col-12 col-md-2 text-end"><button type="button" class="btn btn-sm btn-outline-danger" data-remove-row>&times;</button></div>
                <div class="col-12 col-md-6"><input type="text" name="items[${i}][description]" class="cbh-input" placeholder="Plan Summary" value="${esc(item.description || '')}"></div>
                <div class="col-12 col-md-3"><input type="text" name="items[${i}][button_text]" class="cbh-input" placeholder="CTA Text" value="${esc(item.button_text || '')}"></div>
                <div class="col-12 col-md-3"><input type="text" name="items[${i}][button_url]" class="cbh-input" placeholder="CTA URL" value="${esc(item.button_url || '')}"></div>
                <div class="col-12 col-md-8"><textarea name="items[${i}][features_text]" rows="2" class="cbh-textarea" placeholder="Features (one per line)">${esc(featText)}</textarea></div>
                <div class="col-12 col-md-4 d-flex align-items-center"><div class="form-check"><input type="hidden" name="items[${i}][highlighted]" value="0"><input class="form-check-input" type="checkbox" name="items[${i}][highlighted]" value="1" ${item.highlighted ? 'checked' : ''}><label class="form-check-label">Highlighted Plan</label></div></div>`;
        } else if (type === 'faq') {
            fields = `
                <div class="col-12 col-md-10"><input type="text" name="items[${i}][question]" class="cbh-input" placeholder="Question" value="${esc(item.question || item.title || '')}"></div>
                <div class="col-12 col-md-2 text-end"><button type="button" class="btn btn-sm btn-outline-secondary" data-move-up>&uarr;</button> <button type="button" class="btn btn-sm btn-outline-secondary" data-move-down>&darr;</button> <button type="button" class="btn btn-sm btn-outline-danger" data-remove-row>&times;</button></div>
                <div class="col-12"><textarea name="items[${i}][answer]" rows="2" class="cbh-textarea" placeholder="Answer">${esc(item.answer || item.description || '')}</textarea></div>`;
        } else {
            fields = `
                <div class="col-12 col-md-5"><input type="text" name="items[${i}][title]" class="cbh-input" placeholder="Item Title" value="${esc(item.title || '')}"></div>
                <div class="col-12 col-md-5"><input type="text" name="items[${i}][icon]" class="cbh-input" placeholder="Icon (e.g. bi-stars) or leave blank" value="${esc(item.icon || '')}"></div>
                <div class="col-12 col-md-2 text-end"><button type="button" class="btn btn-sm btn-outline-secondary" data-move-up>&uarr;</button> <button type="button" class="btn btn-sm btn-outline-secondary" data-move-down>&darr;</button> <button type="button" class="btn btn-sm btn-outline-danger" data-remove-row>&times;</button></div>
                <div class="col-12"><textarea name="items[${i}][description]" rows="2" class="cbh-textarea" placeholder="Description">${esc(item.description || '')}</textarea></div>
                <div class="col-12 col-md-6"><input type="text" name="items[${i}][image]" class="cbh-input" placeholder="Image URL" value="${esc(item.image || '')}"></div>
                <div class="col-12 col-md-6"><input type="text" name="items[${i}][link_url]" class="cbh-input" placeholder="Optional Link URL" value="${esc(item.link_url || '')}"></div>`;
        }

        return `<div class="border rounded p-2 bg-light row g-2 align-items-center" data-row>${fields}</div>`;
    }

    function reindexRepeater(repeater) {
        const key = repeater.dataset.repeater;
        repeater.querySelectorAll('[data-row]').forEach((row, idx) => {
            row.querySelectorAll('input, textarea, select').forEach(el => {
                if (el.name) {
                    el.name = el.name.replace(new RegExp(`^${key}\\[\\d+\\]`), `${key}[${idx}]`);
                }
            });
        });
    }

    function bindRepeaterEvents(root, type) {
        root.querySelectorAll('[data-add-row]').forEach(btn => {
            btn.addEventListener('click', () => {
                const key = btn.dataset.addRow;
                const repeater = root.querySelector(`[data-repeater="${key}"] [data-rows]`);
                const nextIdx = repeater.querySelectorAll('[data-row]').length;
                const html = key === 'nav_links'
                    ? navRowHtml(nextIdx, {})
                    : (key === 'social_links' ? socialRowHtml(nextIdx, {}) : itemRowHtml(type, nextIdx, {}));
                repeater.insertAdjacentHTML('beforeend', html);
                bindRowControls(repeater.parentElement);
            });
        });
        root.querySelectorAll('[data-repeater]').forEach(rep => bindRowControls(rep));
    }

    function bindRowControls(rep) {
        rep.querySelectorAll('[data-remove-row]').forEach(btn => {
            btn.onclick = () => {
                btn.closest('[data-row]').remove();
                reindexRepeater(rep);
            };
        });
        rep.querySelectorAll('[data-move-up]').forEach(btn => {
            btn.onclick = () => {
                const row = btn.closest('[data-row]');
                if (row.previousElementSibling) {
                    row.parentElement.insertBefore(row, row.previousElementSibling);
                    reindexRepeater(rep);
                }
            };
        });
        rep.querySelectorAll('[data-move-down]').forEach(btn => {
            btn.onclick = () => {
                const row = btn.closest('[data-row]');
                if (row.nextElementSibling) {
                    row.parentElement.insertBefore(row.nextElementSibling, row);
                    reindexRepeater(rep);
                }
            };
        });
    }

    function serializeFieldsToJson(root) {
        const container = root.querySelector('[data-role="structured-container"]');
        const jsonArea = root.querySelector('[data-role="json-textarea"]');
        if (!container || !jsonArea) return;

        let base = {};
        try {
            const parsed = JSON.parse(jsonArea.value || '{}');
            if (parsed && typeof parsed === 'object' && !Array.isArray(parsed)) base = parsed;
        } catch (e) {}

        const formData = {};
        container.querySelectorAll('input, textarea, select').forEach(el => {
            if (!el.name || el.type === 'file') return;
            const match = el.name.match(/^([^\[]+)\[(\d+)\]\[([^\]]+)\]$/);
            const val = el.type === 'checkbox' ? (el.checked ? true : false) : el.value;
            if (match) {
                const [, group, idx, key] = match;
                formData[group] = formData[group] || [];
                formData[group][Number(idx)] = formData[group][Number(idx)] || {};
                formData[group][Number(idx)][key] = val;
            } else {
                formData[el.name] = val;
            }
        });

        ['items', 'nav_links', 'social_links'].forEach(arrKey => {
            if (Array.isArray(formData[arrKey])) {
                formData[arrKey] = formData[arrKey].filter(Boolean);
            }
        });

        jsonArea.value = JSON.stringify({ ...base, ...formData }, null, 4);
    }

    document.addEventListener('DOMContentLoaded', () => {
        document.querySelectorAll('.cbh-section-editor-root').forEach(root => {
            const typeSelect = root.querySelector('[data-role="type-select"]');
            const jsonArea = root.querySelector('[data-role="json-textarea"]');
            const fieldsPane = root.querySelector('[data-role="fields-pane"]');
            const jsonPane = root.querySelector('[data-role="json-pane"]');
            const tabFields = root.querySelector('[data-role="tab-fields"]');
            const tabJson = root.querySelector('[data-role="tab-json"]');
            const formatInput = root.querySelector('[data-role="format-input"]');
            const loadDefaultsBtn = root.querySelector('[data-role="load-defaults-btn"]');

            const hydrateFromJson = () => {
                let parsed = {};
                try {
                    parsed = JSON.parse(jsonArea.value || '{}');
                } catch (e) {
                    parsed = defaultsByType[typeSelect.value] || {};
                }
                renderEditorFields(root, typeSelect.value, parsed);
            };

            hydrateFromJson();

            typeSelect.addEventListener('change', () => {
                const defaults = defaultsByType[typeSelect.value] || {};
                if (!jsonArea.value.trim() || jsonArea.value.trim() === '{}' || root.dataset.editorId === 'add-new') {
                    jsonArea.value = JSON.stringify(defaults, null, 4);
                }
                hydrateFromJson();
            });

            loadDefaultsBtn.addEventListener('click', () => {
                const defaults = defaultsByType[typeSelect.value] || {};
                jsonArea.value = JSON.stringify(defaults, null, 4);
                hydrateFromJson();
            });

            tabJson.addEventListener('click', () => {
                serializeFieldsToJson(root);
                formatInput.value = 'json';
                fieldsPane.style.display = 'none';
                jsonPane.style.display = 'block';
                tabJson.className = 'btn btn-primary';
                tabFields.className = 'btn btn-outline-secondary';
            });

            tabFields.addEventListener('click', () => {
                hydrateFromJson();
                formatInput.value = 'fields';
                jsonPane.style.display = 'none';
                fieldsPane.style.display = 'block';
                tabFields.className = 'btn btn-primary';
                tabJson.className = 'btn btn-outline-secondary';
            });
        });
    });
})();
</script>
@endpush
@endsection
