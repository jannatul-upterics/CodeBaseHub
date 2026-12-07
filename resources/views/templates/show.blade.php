@extends('layouts.dashboard')

@section('title', $template->template_name . ' — Template Blueprint')
@section('breadcrumb', 'Templates / ' . $template->template_name)

@section('content')
<div class="cbh-page-header">
    <div class="d-flex align-items-center gap-2">
        <a href="{{ route('templates.index') }}" class="cbh-btn cbh-btn-secondary cbh-btn-icon" title="Back to Templates">
            <i class="bi bi-arrow-left"></i>
        </a>
        <div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <h1 class="cbh-page-title">{{ $template->template_name }}</h1>
                @if ($template->status === 1)
                    <span class="cbh-badge cbh-badge-success">Ready to Deploy</span>
                @else
                    <span class="cbh-badge cbh-badge-neutral">Draft</span>
                @endif
                @if ($template->category)
                    <span class="cbh-badge cbh-badge-primary text-capitalize">{{ $template->category }}</span>
                @endif
                <span class="cbh-badge cbh-badge-neutral font-monospace">v{{ $template->version ?? '1.0.0' }}</span>
            </div>
            <p class="cbh-page-subtitle">Live template Blade layout preview, section blueprint, and catalog specifications.</p>
        </div>
    </div>
    <div class="d-flex align-items-center gap-2">
        <a href="{{ route('templates.preview', ['template' => $template, 'theme_id' => $selectedThemeId]) }}" target="_blank" class="cbh-btn cbh-btn-primary">
            <i class="bi bi-box-arrow-up-right"></i>
            Open Full Preview
        </a>
        <a href="{{ route('templates.edit', $template) }}" class="cbh-btn cbh-btn-secondary">
            <i class="bi bi-pencil"></i>
            Edit Template
        </a>
        <button type="button"
                class="cbh-btn cbh-btn-danger"
                data-bs-toggle="modal"
                data-bs-target="#deleteTemplateModal"
                @if (($template->active_websites_count ?? 0) > 0) title="Assigned to active websites" @endif>
            <i class="bi bi-trash"></i>
            Delete
        </button>
    </div>
</div>

@if (session('error'))
    <div class="cbh-alert cbh-alert-danger mb-4">
        <i class="bi bi-exclamation-octagon-fill cbh-alert-icon"></i>
        <div>{{ session('error') }}</div>
    </div>
@endif

@if ($viewPathMissing)
    <div class="cbh-alert cbh-alert-warning mb-4">
        <i class="bi bi-exclamation-triangle-fill cbh-alert-icon"></i>
        <div>
            Configured view <code>{{ $template->view_path }}</code> was not found on disk. Preview and live rendering gracefully fell back to <code>{{ $resolvedViewPath }}</code>.
        </div>
    </div>
@endif

<div class="row g-4">
    {{-- Live Rendered Blade Preview --}}
    <div class="col-12 col-lg-8">
        <div class="cbh-card mb-4">
            <div class="cbh-card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <h2 class="cbh-card-title mb-0">Live Layout &amp; Blueprint Preview</h2>
                    <span class="font-monospace text-muted" style="font-size: 0.75rem;">Rendered from {{ $resolvedViewPath }}</span>
                </div>
                @if ($themes->isNotEmpty())
                    <form method="GET" action="{{ route('templates.show', $template) }}" class="d-flex align-items-center gap-2">
                        <label for="preview_theme_id" class="text-muted mb-0" style="font-size: 0.78rem;">Theme:</label>
                        <select id="preview_theme_id" name="theme_id" class="cbh-select cbh-select-sm" style="width: auto; min-width: 150px;" onchange="this.form.submit()">
                            @foreach ($themes as $themeOption)
                                <option value="{{ $themeOption->id }}" {{ (string) $selectedThemeId === (string) $themeOption->id ? 'selected' : '' }}>
                                    {{ $themeOption->theme_name }}
                                </option>
                            @endforeach
                        </select>
                    </form>
                @endif
            </div>
            <div class="cbh-card-body p-0">
                <div style="background: #f1f5f9; border-bottom-left-radius: 10px; border-bottom-right-radius: 10px; overflow: hidden;">
                    <iframe
                        src="{{ route('templates.preview', ['template' => $template, 'theme_id' => $selectedThemeId]) }}"
                        title="{{ $template->template_name }} Live Preview"
                        style="width: 100%; height: 640px; border: 0; display: block; background: #ffffff;">
                    </iframe>
                </div>
            </div>
        </div>

        {{-- Section Blueprint Structure --}}
        <div class="cbh-card">
            <div class="cbh-card-header">
                <h2 class="cbh-card-title">Configured Section Blueprint ({{ count($previewSections) }})</h2>
            </div>
            <div class="list-group list-group-flush">
                @forelse ($previewSections as $section)
                    <div class="list-group-item d-flex justify-content-between align-items-center py-2 px-3">
                        <div>
                            <strong style="font-size: 0.88rem;">{{ $section['name'] }}</strong>
                            @if (! empty($section['heading']))
                                <div class="text-muted" style="font-size: 0.78rem;">{{ $section['heading'] }}</div>
                            @endif
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            <span class="cbh-badge cbh-badge-neutral text-capitalize">{{ $section['type'] }}</span>
                            <span class="font-monospace text-muted" style="font-size: 0.72rem;">#{{ $section['sort_order'] }}</span>
                        </div>
                    </div>
                @empty
                    <div class="p-3 text-muted" style="font-size: 0.85rem;">No default sections enabled in this blueprint.</div>
                @endforelse
            </div>
        </div>
    </div>

    {{-- Template Metadata & Preview Image --}}
    <div class="col-12 col-lg-4">
        <div class="cbh-card mb-4">
            <div class="cbh-card-header">
                <h2 class="cbh-card-title">Catalog Specifications</h2>
            </div>
            <div class="cbh-card-body">
                @if ($template->preview_image_url)
                    <div class="mb-3" style="border-radius: 8px; overflow: hidden; border: 1px solid var(--cbh-border); max-height: 220px; background: #f8fafc;">
                        <img src="{{ $template->preview_image_url }}"
                             alt="{{ $template->template_name }} Preview Image"
                             style="width: 100%; height: auto; object-fit: cover;"
                             onerror="this.onerror=null; this.parentElement.style.display='none';">
                    </div>
                @endif

                <div class="d-flex flex-column gap-3">
                    <div>
                        <div class="text-muted" style="font-size: 0.75rem; text-transform: uppercase; font-weight: 600;">Blueprint Name</div>
                        <div class="fw-bold" style="font-size: 0.95rem;">{{ $template->template_name }}</div>
                    </div>
                    <div>
                        <div class="text-muted" style="font-size: 0.75rem; text-transform: uppercase; font-weight: 600;">System Slug</div>
                        <div class="font-monospace text-secondary" style="font-size: 0.85rem;">{{ $template->slug }}</div>
                    </div>
                    <div>
                        <div class="text-muted" style="font-size: 0.75rem; text-transform: uppercase; font-weight: 600;">Blade View Path</div>
                        <div class="font-monospace text-secondary" style="font-size: 0.82rem;">{{ $template->view_path ?? $resolvedViewPath }}</div>
                    </div>
                    <div>
                        <div class="text-muted" style="font-size: 0.75rem; text-transform: uppercase; font-weight: 600;">Deployment Version</div>
                        <span class="cbh-badge cbh-badge-neutral font-monospace">v{{ $template->version ?? '1.0.0' }}</span>
                    </div>
                    <div>
                        <div class="text-muted" style="font-size: 0.75rem; text-transform: uppercase; font-weight: 600;">Usage</div>
                        <div style="font-size: 0.84rem;">
                            <strong>{{ $template->active_websites_count ?? 0 }}</strong> active {{ Str::plural('website', $template->active_websites_count ?? 0) }} ·
                            <strong>{{ $template->pages_count ?? 0 }}</strong> {{ Str::plural('page', $template->pages_count ?? 0) }}
                        </div>
                    </div>
                    <div>
                        <div class="text-muted" style="font-size: 0.75rem; text-transform: uppercase; font-weight: 600;">Description</div>
                        <p class="text-muted mb-0" style="font-size: 0.84rem; line-height: 1.5;">
                            {{ $template->description ?? 'No layout description specified for this template.' }}
                        </p>
                    </div>

                    <div class="border-top pt-2">
                        <div class="d-flex justify-content-between text-muted" style="font-size: 0.785rem;">
                            <span>Created:</span>
                            <span>{{ $template->created_at?->format('M d, Y') ?? 'N/A' }}</span>
                        </div>
                        <div class="d-flex justify-content-between text-muted mt-1" style="font-size: 0.785rem;">
                            <span>Last Updated:</span>
                            <span>{{ $template->updated_at?->diffForHumans() ?? 'N/A' }}</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- Delete Confirmation Modal --}}
<div class="modal fade" id="deleteTemplateModal" tabindex="-1" aria-labelledby="deleteTemplateModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="border-radius:12px;border-color:var(--cbh-border);">
            <div class="modal-header" style="border-bottom:1px solid var(--cbh-border);padding:1.25rem 1.5rem 1rem;">
                <h5 class="modal-title" id="deleteTemplateModalLabel" style="font-size:1rem;font-weight:700;color:#b91c1c;display:flex;align-items:center;gap:0.5rem;">
                    <i class="bi bi-exclamation-triangle-fill"></i>
                    Confirm Template Deletion
                </h5>
                <button type="button" class="btn-close btn-sm" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST" action="{{ route('templates.destroy', $template) }}">
                @csrf
                @method('DELETE')
                <div class="modal-body" style="padding:1rem 1.5rem;">
                    @if (($template->active_websites_count ?? 0) > 0)
                        <div class="cbh-alert cbh-alert-danger mb-2">
                            <i class="bi bi-shield-lock-fill cbh-alert-icon"></i>
                            <div style="font-size: 0.84rem;">
                                Deletion is blocked because <strong>{{ $template->active_websites_count }}</strong> active {{ Str::plural('website', $template->active_websites_count) }} currently use this template.
                            </div>
                        </div>
                    @endif
                    <p style="margin:0 0 0.5rem;font-size:0.9rem;">
                        Are you sure you want to delete template <strong>{{ $template->template_name }}</strong>?
                    </p>
                    <p style="font-size:0.82rem;color:var(--cbh-neutral-500);margin:0;">
                        Templates assigned to active websites cannot be removed until reassigned.
                    </p>
                </div>
                <div class="modal-footer" style="border-top:1px solid var(--cbh-border);padding:1rem 1.5rem;gap:0.5rem;">
                    <button type="button" class="cbh-btn cbh-btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="cbh-btn cbh-btn-danger">
                        <i class="bi bi-trash"></i>
                        Delete Template
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
