@php
    $styleResolver = app(\App\Services\StyleResolverService::class);
    $presets = $styleResolver->presets();
    $currentThemeType = old('theme_type', isset($theme) ? $styleResolver->detectThemeType($theme) : 'modern');

    $existingAppearanceJson = '';
    if (isset($theme) && is_array($theme->appearance) && ! empty($theme->appearance)) {
        $existingAppearanceJson = json_encode($theme->appearance, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '';
    }
    $appearanceJsonValue = old('appearance_json', $existingAppearanceJson);
@endphp

<div class="mb-3">
    <label for="theme_type" class="cbh-label">Design System Archetype</label>
    <div class="d-flex flex-wrap gap-2 align-items-center">
        <select id="theme_type" name="theme_type" class="cbh-select @error('theme_type') is-invalid @enderror" style="max-width: 280px;">
            <option value="">Auto-detect / Keep Existing</option>
            @foreach ($presets as $typeKey => $presetConfig)
                <option value="{{ $typeKey }}" {{ $currentThemeType === $typeKey ? 'selected' : '' }}>
                    {{ $presetConfig['theme_name'] }}
                </option>
            @endforeach
        </select>
        <button type="button" id="loadPresetAppearanceBtn" class="cbh-btn cbh-btn-secondary cbh-btn-sm">
            <i class="bi bi-magic"></i>
            Load Archetype Preset JSON
        </button>
    </div>
    <div class="cbh-form-hint">Choose Gothic, Modern, Elegant, or Minimal layout &amp; CSS system.</div>
    @error('theme_type')
        <div class="cbh-form-error">{{ $message }}</div>
    @enderror
</div>

<div class="mb-4">
    <label for="appearance_json" class="cbh-label">Appearance Design Tokens (JSON)</label>
    <textarea id="appearance_json"
              name="appearance_json"
              class="cbh-textarea font-monospace @error('appearance_json') is-invalid @enderror"
              rows="12"
              style="font-size: 0.82rem;"
              placeholder='{"theme_type":"modern","palette":{"primary":"#2563eb","accent":"#06b6d4"}}'>{{ $appearanceJsonValue }}</textarea>
    <div class="cbh-form-hint">
        Validated JSON containing <code>theme_type</code>, <code>palette</code> hex tokens, <code>typography</code>, <code>layout</code>, and <code>components</code>. Leave blank when creating to auto-seed archetype defaults, or keep unchanged on edit to preserve settings.
    </div>
    @error('appearance_json')
        <div class="cbh-form-error">{{ $message }}</div>
    @enderror
    @error('appearance')
        <div class="cbh-form-error">{{ $message }}</div>
    @enderror
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const typeSelect = document.getElementById('theme_type');
    const loadBtn = document.getElementById('loadPresetAppearanceBtn');
    const jsonTextarea = document.getElementById('appearance_json');
    if (!typeSelect || !loadBtn || !jsonTextarea) return;

    const presets = @json(collect($presets)->mapWithKeys(fn ($preset, $key) => [
        $key => app(\App\Services\StyleResolverService::class)->defaultStructuredAppearance($key)
    ])->all());

    loadBtn.addEventListener('click', function () {
        const chosen = typeSelect.value || 'modern';
        if (presets[chosen]) {
            jsonTextarea.value = JSON.stringify(presets[chosen], null, 4);
        }
    });
});
</script>
