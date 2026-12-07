@php
    $items = $section['items'] ?? [];
@endphp

<section class="cbh-section" id="faq" data-section-type="{{ $section['type'] ?? 'faq' }}">
    <div class="cbh-container">
        <div class="cbh-section-panel">
            @if (! empty($section['eyebrow']) || ! empty($section['name']))
                <span class="cbh-eyebrow">{{ $section['eyebrow'] ?? $section['name'] }}</span>
            @endif
            @if (! empty($section['heading']))
                <h2 style="font-size: 1.85rem; margin-bottom: 1rem;">{{ $section['heading'] }}</h2>
            @endif

            @if (! empty($items))
                <div>
                    @foreach ($items as $faq)
                        <details class="cbh-sec-faq-item">
                            <summary>{{ $faq['title'] }}</summary>
                            @if (! empty($faq['description']))
                                <p>{{ $faq['description'] }}</p>
                            @endif
                        </details>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</section>
