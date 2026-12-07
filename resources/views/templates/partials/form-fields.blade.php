@php
    $blueprintService = app(\App\Services\TemplateBlueprintService::class);
    $sectionRegistry = app(\App\Services\SectionRegistry::class);
    $presets = $presets ?? $blueprintService->catalogPresets();
    $viewPaths = $viewPaths ?? $blueprintService->availableViewPaths();

    $selectedCategory = old('category', isset($template) ? ($template->category ?? $blueprintService->detectCategory($template)) : 'business');
    $selectedViewPath = old('view_path', isset($template) ? ($template->view_path ?? ($presets[$selectedCategory]['view_path'] ?? 'templates.business.layout')) : ($presets[$selectedCategory]['view_path'] ?? 'templates.business.layout'));

    $existingBlueprint = isset($template) && is_array($template->section_blueprint) && ! empty($template->section_blueprint)
        ? $template->section_blueprint
        : $blueprintService->defaultBlueprintForCategory($selectedCategory);

    $blueprintJsonValue = old(
        'blueprint_json',
        json_encode($existingBlueprint, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: ''
    );
@endphp

{{-- Category & Blade View Path --}}
<div class="row mb-3">
    <div class="col-12 col-md-5">
        <label for="category" class="cbh-label">Template Category / Archetype</label>
        <select id="category" name="category" class="cbh-select @error('category') is-invalid @enderror">
            @foreach ($presets as $catKey => $preset)
                <option value="{{ $catKey }}" {{ $selectedCategory === $catKey ? 'selected' : '' }}>
                    {{ $preset['label'] }}
                </option>
            @endforeach
        </select>
        @error('category')
            <div class="cbh-form-error">{{ $message }}</div>
        @enderror
    </div>
    <div class="col-12 col-md-7">
        <label for="view_path" class="cbh-label">Blade Layout View Path</label>
        <select id="view_path" name="view_path" class="cbh-select font-monospace @error('view_path') is-invalid @enderror">
            @foreach ($viewPaths as $pathKey => $pathLabel)
                <option value="{{ $pathKey }}" {{ $selectedViewPath === $pathKey ? 'selected' : '' }}>
                    {{ $pathLabel }}
                </option>
            @endforeach
            @if ($selectedViewPath && ! array_key_exists($selectedViewPath, $viewPaths))
                <option value="{{ $selectedViewPath }}" selected>{{ $selectedViewPath }}</option>
            @endif
        </select>
        <div class="cbh-form-hint">Must reference an existing view under <code>templates.*</code>.</div>
        @error('view_path')
            <div class="cbh-form-error">{{ $message }}</div>
        @enderror
    </div>
</div>

{{-- Preview Image Upload & Legacy URL --}}
<div class="mb-3">
    <label for="image" class="cbh-label">Template Preview Image Upload</label>
    @if (isset($template) && $template->preview_image_url)
        <div class="d-flex align-items-center gap-3 p-2 mb-2 bg-light border rounded">
            <img src="{{ $template->preview_image_url }}"
                 alt="{{ $template->template_name }} Thumbnail"
                 style="width: 84px; height: 56px; object-fit: cover; border-radius: 6px; border: 1px solid var(--cbh-border);">
            <div class="flex-grow-1">
                <div class="fw-semibold" style="font-size: 0.82rem;">Current Preview Image</div>
                <div class="text-muted font-monospace text-truncate" style="font-size: 0.72rem; max-width: 260px;">
                    {{ $template->image_path ?? $template->preview_image }}
                </div>
            </div>
            @if (! empty($template->image_path))
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="remove_image" name="remove_image" value="1">
                    <label class="form-check-label text-danger" style="font-size: 0.8rem;" for="remove_image">Remove image</label>
                </div>
            @endif
        </div>
    @endif
    <input type="file"
           id="image"
           name="image"
           accept="image/jpeg,image/png,image/gif,image/webp"
           class="cbh-input @error('image') is-invalid @enderror">
    <div class="cbh-form-hint">Upload PNG, JPG, GIF, or WebP (max 4MB). Leave empty to keep existing image.</div>
    @error('image')
        <div class="cbh-form-error">{{ $message }}</div>
    @enderror
</div>

<div class="mb-3">
    <label for="preview_image" class="cbh-label">External Preview Image URL (Optional Fallback)</label>
    <input type="text"
           id="preview_image"
           name="preview_image"
           value="{{ old('preview_image', isset($template) ? $template->preview_image : '') }}"
           class="cbh-input @error('preview_image') is-invalid @enderror"
           placeholder="e.g. https://images.unsplash.com/... or /images/templates/business.png">
    @error('preview_image')
        <div class="cbh-form-error">{{ $message }}</div>
    @enderror
</div>

{{-- Customizable Section Blueprint JSON --}}
<div class="mb-4">
    <div class="d-flex justify-content-between align-items-center mb-1 flex-wrap gap-2">
        <label for="blueprint_json" class="cbh-label mb-0">Customizable Section Blueprint (JSON)</label>
        <button type="button" id="loadCategoryBlueprintBtn" class="cbh-btn cbh-btn-secondary cbh-btn-sm">
            <i class="bi bi-magic"></i>
            Load Category Default Blueprint
        </button>
    </div>
    <textarea id="blueprint_json"
              name="blueprint_json"
              class="cbh-textarea font-monospace @error('blueprint_json') is-invalid @enderror"
              rows="13"
              style="font-size: 0.8rem;">{{ $blueprintJsonValue }}</textarea>
    <div class="cbh-form-hint">
        Registered section types:
        <code>{{ implode(', ', array_keys($sectionRegistry->definitions())) }}</code>.
        Updating this blueprint affects new pages initialized from this template while preserving existing pages.
    </div>
    @error('blueprint_json')
        <div class="cbh-form-error">{{ $message }}</div>
    @enderror
    @error('section_blueprint')
        <div class="cbh-form-error">{{ $message }}</div>
    @enderror
</div>

@php
    $categoryBlueprintsMap = collect($presets)->mapWithKeys(fn ($preset, $key) => [
        $key => [
            'view_path' => $preset['view_path'],
            'blueprint' => $blueprintService->defaultBlueprintForCategory($key),
        ],
    ])->all();
@endphp

<script>
document.addEventListener('DOMContentLoaded', function () {
    const categorySelect = document.getElementById('category');
    const viewPathSelect = document.getElementById('view_path');
    const loadBtn = document.getElementById('loadCategoryBlueprintBtn');
    const blueprintTextarea = document.getElementById('blueprint_json');
    if (!categorySelect || !viewPathSelect || !loadBtn || !blueprintTextarea) return;

    const categoryBlueprints = @json($categoryBlueprintsMap);

    loadBtn.addEventListener('click', function () {
        const chosen = categorySelect.value || 'business';
        if (categoryBlueprints[chosen]) {
            viewPathSelect.value = categoryBlueprints[chosen].view_path;
            blueprintTextarea.value = JSON.stringify(categoryBlueprints[chosen].blueprint, null, 4);
        }
    });
});
</script>
