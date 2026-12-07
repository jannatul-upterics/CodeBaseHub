@php
    $registry = app(\App\Services\SectionRegistry::class);
    $catalog = $sectionCatalog ?? $registry->catalogForPage($page);
    $isEdit = isset($section) && $section !== null;
    $formUid = $isEdit ? 'edit-'.$section->id : 'add-new';
    $currentType = old('section_type', $isEdit ? $registry->canonicalType((string) $section->section_type) : 'hero');
    if (! array_key_exists($currentType, $catalog)) {
        $currentType = 'text';
    }
    $rawContent = $isEdit && is_array($section->content) ? $section->content : $registry->defaultContent($currentType);
    $jsonString = old('content_json', json_encode($rawContent, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '{}');
    $currentFormat = old('content_format', 'fields');
@endphp

<div class="cbh-section-editor-root" data-editor-id="{{ $formUid }}" data-initial-type="{{ $currentType }}">
    <div class="row g-3 mb-3">
        <div class="col-12 col-md-5">
            <label class="cbh-form-label">Section Name <span class="text-danger">*</span></label>
            <input type="text"
                   name="section_name"
                   class="cbh-input"
                   value="{{ old('section_name', $isEdit ? $section->section_name : '') }}"
                   placeholder="e.g. Hero Banner"
                   required>
        </div>
        <div class="col-12 col-md-4">
            <label class="cbh-form-label">Section Type <span class="text-danger">*</span></label>
            <select name="section_type" class="cbh-select" data-role="type-select" required>
                @foreach ($catalog as $typeKey => $meta)
                    <option value="{{ $typeKey }}" {{ $currentType === $typeKey ? 'selected' : '' }}>
                        {{ ! empty($meta['recommended_by_template']) ? '★ ' : '' }}{{ $meta['label'] }} ({{ $typeKey }})
                    </option>
                @endforeach
            </select>
        </div>
        <div class="col-12 col-md-3">
            <label class="cbh-form-label">Visibility</label>
            <select name="status" class="cbh-select">
                <option value="1" {{ (string) old('status', $isEdit ? $section->status : 1) === '1' ? 'selected' : '' }}>Active (Visible)</option>
                <option value="0" {{ (string) old('status', $isEdit ? $section->status : 1) === '0' ? 'selected' : '' }}>Hidden (Draft)</option>
            </select>
        </div>
    </div>

    {{-- Mode Switcher: Structured Form Builder vs Raw JSON Editor --}}
    <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom flex-wrap gap-2">
        <div class="btn-group btn-group-sm" role="group" aria-label="Editor format switch">
            <button type="button"
                    class="btn {{ $currentFormat === 'fields' ? 'btn-primary' : 'btn-outline-secondary' }}"
                    data-role="tab-fields">
                <i class="bi bi-ui-checks-grid me-1"></i> Structured Form
            </button>
            <button type="button"
                    class="btn {{ $currentFormat === 'json' ? 'btn-primary' : 'btn-outline-secondary' }}"
                    data-role="tab-json">
                <i class="bi bi-code-slash me-1"></i> Raw JSON
            </button>
        </div>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-role="load-defaults-btn">
            <i class="bi bi-arrow-counterclockwise me-1"></i> Load Type Defaults
        </button>
        <input type="hidden" name="content_format" value="{{ $currentFormat }}" data-role="format-input">
    </div>

    {{-- Structured Form Container (populated dynamically by JS per section_type, and server-side safe via synced JSON) --}}
    <div data-role="fields-pane" style="{{ $currentFormat === 'json' ? 'display:none;' : '' }}">
        <div data-role="structured-container" class="row g-3"></div>
    </div>

    {{-- Raw JSON Editor Pane --}}
    <div data-role="json-pane" style="{{ $currentFormat === 'fields' ? 'display:none;' : '' }}">
        <label class="cbh-form-label">Section Content JSON</label>
        <textarea name="content_json"
                  rows="12"
                  class="cbh-textarea font-monospace"
                  style="font-size: 0.8rem;"
                  data-role="json-textarea">{{ $jsonString }}</textarea>
        <div class="cbh-form-hint mt-1">
            Valid JSON object synchronized automatically with the structured editor. Invalid JSON is rejected without overwriting existing content.
        </div>
    </div>
</div>
