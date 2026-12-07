<?php

namespace App\Http\Requests;

use App\Models\Website;
use App\Services\StyleResolverService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateWebsiteThemeSettingsRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $website = $this->route('website');

        return $website instanceof Website && Gate::allows('update', $website);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $hexRule = ['nullable', 'string', 'regex:/^#([a-fA-F0-9]{3}){1,2}$/'];
        $supportedFonts = array_keys(StyleResolverService::SUPPORTED_FONTS);

        return [
            'theme_id' => ['required', 'integer', 'exists:themes,id'],

            // 1. Colors
            'primary_color' => $hexRule,
            'secondary_color' => $hexRule,
            'accent_color' => $hexRule,
            'background_color' => $hexRule,
            'surface_color' => $hexRule,
            'text_color' => $hexRule,
            'muted_color' => $hexRule,
            'border_color' => $hexRule,

            // 2. Typography
            'heading_font' => ['nullable', 'string', Rule::in($supportedFonts)],
            'body_font' => ['nullable', 'string', Rule::in($supportedFonts)],
            'font_family' => ['nullable', 'string', Rule::in($supportedFonts)],
            'base_font_size' => ['nullable', 'string', 'max:24'],
            'heading_font_size' => ['nullable', 'string', 'max:24'],
            'font_weight' => ['nullable', 'string', 'in:300,400,500,600,700,800'],
            'heading_weight' => ['nullable', 'string', 'in:400,500,600,700,800,900'],
            'line_height' => ['nullable', 'numeric', 'between:1,2.5'],
            'letter_spacing' => ['nullable', 'string', 'max:24'],
            'text_alignment' => ['nullable', 'string', 'in:left,center,right,justify'],

            // 3. Logo & Favicon
            'logo' => ['nullable', 'string', 'max:255'],
            'favicon' => ['nullable', 'string', 'max:255'],
            'logo_file' => ['nullable', 'file', 'mimes:jpeg,png,jpg,gif,svg,webp', 'max:5120'],
            'favicon_file' => ['nullable', 'file', 'mimes:png,ico,svg,jpg,jpeg,webp', 'max:2048'],
            'remove_logo' => ['nullable', 'boolean'],
            'remove_favicon' => ['nullable', 'boolean'],

            // 4. Buttons
            'button_style' => ['nullable', 'string', 'in:pill,rounded,square'],
            'button_variant' => ['nullable', 'string', 'in:solid,outline,ghost'],
            'button_bg_color' => $hexRule,
            'button_text_color' => $hexRule,
            'button_border_color' => $hexRule,
            'button_border_radius' => ['nullable', 'string', 'max:24'],
            'button_size' => ['nullable', 'string', 'in:sm,md,lg'],
            'button_padding' => ['nullable', 'string', 'max:40'],
            'button_font_weight' => ['nullable', 'string', 'in:400,500,600,700,800'],
            'button_hover_bg_color' => $hexRule,
            'button_hover_text_color' => $hexRule,

            // 5. Layout
            'layout_mode' => ['nullable', 'string', 'in:boxed,fluid,narrow'],
            'container_width' => ['nullable', 'string', 'max:24'],
            'content_max_width' => ['nullable', 'string', 'max:24'],
            'section_spacing' => ['nullable', 'string', 'max:24'],
            'section_padding' => ['nullable', 'string', 'max:24'],
            'header_height' => ['nullable', 'string', 'max:24'],
            'content_alignment' => ['nullable', 'string', 'in:left,center,right'],
            'column_layout' => ['nullable', 'string', 'in:auto,1,2,3,4'],
            'card_radius' => ['nullable', 'string', 'max:24'],
            'spacing_scale' => ['nullable', 'string', 'in:compact,normal,relaxed,spacious'],

            // 6. Navbar
            'navbar_style' => ['nullable', 'string', 'in:standard,sticky,transparent'],
            'navbar_sticky' => ['nullable', 'boolean'],
            'navbar_position' => ['nullable', 'string', 'in:static,sticky,fixed,relative'],
            'navbar_bg_color' => $hexRule,
            'navbar_text_color' => $hexRule,
            'navbar_link_color' => $hexRule,
            'navbar_hover_color' => $hexRule,
            'navbar_active_color' => $hexRule,
            'navbar_height' => ['nullable', 'string', 'max:24'],
            'navbar_border_shadow' => ['nullable', 'string', 'in:none,border,shadow,both'],
            'logo_alignment' => ['nullable', 'string', 'in:left,center,right'],
            'nav_alignment' => ['nullable', 'string', 'in:left,center,right'],
            'mobile_menu_style' => ['nullable', 'string', 'in:dropdown,drawer,fullscreen'],

            // 7. Background Image
            'background_image' => ['nullable', 'string', 'max:255'],
            'background_image_file' => ['nullable', 'image', 'mimes:jpeg,png,jpg,gif,webp', 'max:8192'],
            'remove_background_image' => ['nullable', 'boolean'],
            'background_position' => ['nullable', 'string', 'in:center center,top center,bottom center,left center,right center,top left,top right,bottom left,bottom right'],
            'background_size' => ['nullable', 'string', 'in:cover,contain,auto'],
            'background_repeat' => ['nullable', 'string', 'in:no-repeat,repeat,repeat-x,repeat-y'],
            'background_attachment' => ['nullable', 'string', 'in:scroll,fixed'],
            'background_overlay_color' => $hexRule,
            'background_overlay_opacity' => ['nullable', 'numeric', 'between:0,1'],

            // 8. Custom CSS
            'custom_css' => ['nullable', 'string', 'max:'.StyleResolverService::MAX_CUSTOM_CSS_LENGTH],
        ];
    }

    /**
     * Configure additional security and range validations.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $resolver = app(StyleResolverService::class);

            $customCss = $this->input('custom_css');
            if ($customCss !== null && $customCss !== '' && ! $resolver->isSafeCustomCss((string) $customCss)) {
                $validator->errors()->add('custom_css', 'Custom CSS contains disallowed HTML tags, scripts, expressions, or @import rules.');
            }

            $lengthRanges = [
                'base_font_size' => ['px' => [11, 32], 'rem' => [0.7, 2.0], 'em' => [0.7, 2.0]],
                'heading_font_size' => ['px' => [18, 96], 'rem' => [1.1, 6.0], 'em' => [1.1, 6.0]],
                'container_width' => ['px' => [640, 1920], 'rem' => [40, 120], '%' => [60, 100]],
                'content_max_width' => ['px' => [540, 1920], 'rem' => [35, 120], '%' => [60, 100]],
                'section_spacing' => ['px' => [0, 160], 'rem' => [0, 10], 'em' => [0, 10]],
                'section_padding' => ['px' => [0, 128], 'rem' => [0, 8], 'em' => [0, 8]],
                'header_height' => ['px' => [48, 160], 'rem' => [3, 10]],
                'navbar_height' => ['px' => [48, 160], 'rem' => [3, 10]],
                'card_radius' => ['px' => [0, 48], 'rem' => [0, 3]],
                'button_border_radius' => ['px' => [0, 9999], 'rem' => [0, 10]],
            ];

            foreach ($lengthRanges as $field => $unitBounds) {
                $val = $this->input($field);
                if ($val === null || trim((string) $val) === '') {
                    continue;
                }

                if (! $this->isLengthWithinBounds((string) $val, $unitBounds)) {
                    $validator->errors()->add($field, "The {$field} value is outside safe layout limits.");
                }
            }

            $letterSpacing = $this->input('letter_spacing');
            if ($letterSpacing !== null && trim((string) $letterSpacing) !== '' && ! $resolver->isSafeLetterSpacing((string) $letterSpacing)) {
                $validator->errors()->add('letter_spacing', 'Letter spacing must be "normal" or a valid CSS length (e.g. 0.02em).');
            }

            $buttonPadding = $this->input('button_padding');
            if ($buttonPadding !== null && trim((string) $buttonPadding) !== '' && ! $resolver->isSafeCssPadding((string) $buttonPadding)) {
                $validator->errors()->add('button_padding', 'Button padding must be a valid CSS padding value (e.g. 0.75rem 1.5rem).');
            }

            foreach (['logo', 'favicon', 'background_image'] as $pathField) {
                $pathVal = $this->input($pathField);
                if ($pathVal !== null && trim((string) $pathVal) !== '' && ! $this->isSafeAssetPath((string) $pathVal)) {
                    $validator->errors()->add($pathField, "The {$pathField} path must be a relative storage/public path or valid http(s) URL.");
                }
            }

            foreach (['logo_file', 'favicon_file'] as $svgField) {
                if (! $this->hasFile($svgField)) {
                    continue;
                }
                $file = $this->file($svgField);
                $mime = (string) ($file?->getMimeType() ?: $file?->getClientMimeType() ?: '');
                $ext = strtolower((string) ($file?->getClientOriginalExtension() ?: ''));

                if ($ext === 'svg' || Str::contains($mime, 'svg')) {
                    $raw = (string) file_get_contents($file->getRealPath());
                    if ($resolver->sanitizeSvgContent($raw) === null) {
                        $validator->errors()->add($svgField, 'The uploaded SVG file is invalid or contains unsafe markup.');
                    }
                }
            }
        });
    }

    /**
     * Validate a CSS length string against allowed units and numeric bounds.
     *
     * @param  array<string, array{0: float|int, 1: float|int}>  $unitBounds
     */
    protected function isLengthWithinBounds(string $value, array $unitBounds): bool
    {
        $trimmed = trim($value);
        if ($trimmed === '0') {
            return isset($unitBounds['px']) && $unitBounds['px'][0] <= 0;
        }

        if (preg_match('/^(\d+(?:\.\d+)?)(px|rem|em|%)$/', $trimmed, $matches) !== 1) {
            return false;
        }

        $number = (float) $matches[1];
        $unit = $matches[2];

        if (! isset($unitBounds[$unit])) {
            return false;
        }

        [$min, $max] = $unitBounds[$unit];

        return $number >= $min && $number <= $max;
    }

    /**
     * Reject path traversal or unsafe URI schemes in direct asset path inputs.
     */
    protected function isSafeAssetPath(string $path): bool
    {
        $trimmed = trim($path);
        if (str_contains($trimmed, '..') || str_contains($trimmed, "\0")) {
            return false;
        }

        if (Str::startsWith($trimmed, ['http://', 'https://'])) {
            return filter_var($trimmed, FILTER_VALIDATE_URL) !== false;
        }

        return preg_match('/^[a-zA-Z0-9\/_\-.]+$/', $trimmed) === 1;
    }
}
