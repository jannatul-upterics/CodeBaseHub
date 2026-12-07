@php
    $componentPrefix = $resolvedTheme['component_prefix'] ?? 'themes.modern.components';
@endphp

<section class="cbh-section" id="contact" data-section-type="{{ $section['type'] ?? 'contact' }}">
    <div class="cbh-container">
        <div class="cbh-section-panel">
            <div class="{{ ! empty($section['show_contact_form']) ? 'cbh-sec-split' : '' }}">
                <div>
                    @if (! empty($section['eyebrow']) || ! empty($section['name']))
                        <span class="cbh-eyebrow">{{ $section['eyebrow'] ?? $section['name'] }}</span>
                    @endif
                    @if (! empty($section['heading']))
                        <h2 style="font-size: 1.85rem; margin-bottom: 0.65rem;">{{ $section['heading'] }}</h2>
                    @endif
                    @if (! empty($section['body']))
                        <p style="color: var(--cbh-theme-muted); margin-bottom: 1.25rem;">{{ strip_tags($section['body']) }}</p>
                    @endif

                    <div style="display: flex; flex-direction: column; gap: 0.6rem; font-size: 0.95rem;">
                        @if (! empty($section['email']))
                            <div><strong>Email:</strong> <a href="mailto:{{ $section['email'] }}" style="color: var(--cbh-theme-primary);">{{ $section['email'] }}</a></div>
                        @endif
                        @if (! empty($section['phone']))
                            <div><strong>Phone:</strong> <a href="tel:{{ $section['phone'] }}" style="color: var(--cbh-theme-text); text-decoration: none;">{{ $section['phone'] }}</a></div>
                        @endif
                        @if (! empty($section['address']))
                            <div><strong>Address:</strong> {{ $section['address'] }}</div>
                        @endif
                        @if (! empty($section['additional_details']))
                            <div style="color: var(--cbh-theme-muted);">{{ $section['additional_details'] }}</div>
                        @endif
                    </div>
                </div>

                @if (! empty($section['show_contact_form']))
                    <form method="POST" action="#contact" onsubmit="event.preventDefault(); this.querySelector('[data-submitted]').style.display='block';" style="display: flex; flex-direction: column; gap: 0.85rem;">
                        <div>
                            <label style="display: block; font-size: 0.85rem; margin-bottom: 0.25rem;">Your Name</label>
                            <input type="text" class="cbh-sec-input" placeholder="Alex Rivera" required>
                        </div>
                        <div>
                            <label style="display: block; font-size: 0.85rem; margin-bottom: 0.25rem;">Email Address</label>
                            <input type="email" class="cbh-sec-input" placeholder="you@example.com" required>
                        </div>
                        <div>
                            <label style="display: block; font-size: 0.85rem; margin-bottom: 0.25rem;">Message</label>
                            <textarea rows="3" class="cbh-sec-input" placeholder="Tell us about your project..." required></textarea>
                        </div>
                        <div>
                            <button type="submit" class="cbh-btn cbh-btn-primary">Send Message</button>
                        </div>
                        <p data-submitted style="display: none; margin: 0; color: var(--cbh-theme-primary); font-size: 0.88rem;">Thank you — message captured for inquiry preview.</p>
                    </form>
                @endif
            </div>
        </div>
    </div>
</section>
