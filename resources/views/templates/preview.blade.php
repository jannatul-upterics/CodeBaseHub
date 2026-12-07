@extends($resolvedTemplateView, [
    'resolvedTheme' => $resolvedTheme,
    'template' => $template,
    'normalizedSections' => $normalizedSections,
    'pageTitle' => $template->template_name.' — Live Template Preview',
    'metaDescription' => $template->description ?? 'Live interactive template blueprint preview',
    'brandName' => $template->template_name,
    'website' => null,
    'navPages' => collect(),
])

@section('preview-bar')
    <div style="background: #0f172a; color: #f8fafc; padding: 0.65rem 1.25rem; border-bottom: 1px solid rgba(255,255,255,0.14); font-family: system-ui, sans-serif; font-size: 0.84rem;">
        <div style="max-width: 1200px; margin: 0 auto; display: flex; align-items: center; justify-content: space-between; gap: 1rem; flex-wrap: wrap;">
            <div style="display: flex; align-items: center; gap: 0.75rem; flex-wrap: wrap;">
                <span style="font-weight: 700;">{{ $template->template_name }}</span>
                <span style="padding: 0.15rem 0.55rem; border-radius: 999px; background: rgba(255,255,255,0.14); font-size: 0.72rem; font-family: ui-monospace, monospace;">
                    {{ $resolvedTemplateView }}
                </span>
                @if ($availableThemes->isNotEmpty())
                    <span style="opacity: 0.75;">Preview Theme:</span>
                    @foreach ($availableThemes as $themeOption)
                        <a href="{{ route('templates.preview', ['template' => $template, 'theme_id' => $themeOption->id]) }}"
                           style="padding: 0.2rem 0.6rem; border-radius: 999px; text-decoration: none; color: #f8fafc; font-size: 0.76rem; border: 1px solid {{ ($activeThemeModel?->id === $themeOption->id) ? '#38bdf8' : 'rgba(255,255,255,0.22)' }}; background: {{ ($activeThemeModel?->id === $themeOption->id) ? 'rgba(56,189,248,0.2)' : 'transparent' }};">
                            {{ $themeOption->theme_name }}
                        </a>
                    @endforeach
                @endif
            </div>
            <div style="display: flex; align-items: center; gap: 0.75rem;">
                <a href="{{ route('templates.edit', $template) }}" style="color: #93c5fd; text-decoration: none;">Edit Blueprint</a>
                <a href="{{ route('templates.show', $template) }}" style="color: #f8fafc; text-decoration: none; padding: 0.25rem 0.7rem; border: 1px solid rgba(255,255,255,0.25); border-radius: 6px;">Back to Details</a>
            </div>
        </div>
    </div>
@endsection

@section('content')
    @include('templates.shared.section-renderer', [
        'page' => $page,
        'normalizedSections' => $normalizedSections,
        'resolvedTheme' => $resolvedTheme,
        'website' => null,
    ])
@endsection
