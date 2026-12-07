<?php

namespace App\Http\Requests;

use App\Services\SectionRegistry;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use InvalidArgumentException;

class SavePageSectionRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return Auth::check();
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $allowedTypes = app(SectionRegistry::class)->allowedTypes();

        return [
            'section_name' => ['required', 'string', 'max:255'],
            'section_type' => ['required', 'string', 'max:50', Rule::in($allowedTypes)],
            'content_format' => ['nullable', 'string', 'in:fields,json'],
            'content_json' => ['nullable', 'string', 'max:100000'],
            'eyebrow' => ['nullable', 'string', 'max:120'],
            'heading' => ['nullable', 'string', 'max:255'],
            'subheading' => ['nullable', 'string', 'max:255'],
            'body' => ['nullable', 'string', 'max:30000'],
            'description' => ['nullable', 'string', 'max:30000'],
            'additional_content' => ['nullable', 'string', 'max:10000'],
            'site_title' => ['nullable', 'string', 'max:160'],
            'logo' => ['nullable', 'string', 'max:500'],
            'logo_file' => ['nullable', 'image', 'mimes:jpeg,png,jpg,gif,webp', 'max:4096'],
            'image' => ['nullable', 'string', 'max:500'],
            'background_image' => ['nullable', 'string', 'max:500'],
            'image_file' => ['nullable', 'image', 'mimes:jpeg,png,jpg,gif,webp', 'max:4096'],
            'sticky_header' => ['nullable', 'boolean'],
            'alignment' => ['nullable', 'string', 'in:left,center,right'],
            'layout_variant' => ['nullable', 'string', 'max:60'],
            'background_style' => ['nullable', 'string', 'in:surface,accent,subtle,dark'],
            'button_text' => ['nullable', 'string', 'max:100'],
            'button_url' => ['nullable', 'string', 'max:500'],
            'secondary_button_text' => ['nullable', 'string', 'max:100'],
            'secondary_button_url' => ['nullable', 'string', 'max:500'],
            'email' => ['nullable', 'email:filter', 'max:255'],
            'phone' => ['nullable', 'string', 'max:80'],
            'address' => ['nullable', 'string', 'max:500'],
            'additional_details' => ['nullable', 'string', 'max:2000'],
            'show_contact_form' => ['nullable', 'boolean'],
            'copyright_text' => ['nullable', 'string', 'max:255'],
            'nav_links' => ['nullable', 'array'],
            'nav_links.*.label' => ['nullable', 'string', 'max:100'],
            'nav_links.*.url' => ['nullable', 'string', 'max:500'],
            'nav_links.*.sort_order' => ['nullable', 'integer', 'min:0'],
            'nav_links.*.visible' => ['nullable'],
            'social_links' => ['nullable', 'array'],
            'social_links.*.platform' => ['nullable', 'string', 'max:80'],
            'social_links.*.url' => ['nullable', 'string', 'max:500'],
            'social_links.*.visible' => ['nullable'],
            'items' => ['nullable', 'array'],
            'item_images' => ['nullable', 'array'],
            'item_images.*' => ['nullable', 'image', 'mimes:jpeg,png,jpg,gif,webp', 'max:4096'],
            'status' => ['sometimes', 'integer', 'in:0,1'],
        ];
    }

    /**
     * Validate JSON editor syntax and section-specific repeater/URL structures on the server.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->has('section_type')) {
                return;
            }

            $registry = app(SectionRegistry::class);
            $sectionType = (string) $this->input('section_type');
            $format = (string) $this->input('content_format', 'fields');

            if ($format === 'json') {
                $rawJson = (string) $this->input('content_json', '');
                if (trim($rawJson) === '') {
                    $validator->errors()->add('content_json', 'Section JSON payload cannot be empty when JSON mode is selected.');

                    return;
                }

                try {
                    $registry->parseAndValidateJson($sectionType, $rawJson);
                } catch (InvalidArgumentException $e) {
                    $validator->errors()->add('content_json', $e->getMessage());
                }

                return;
            }

            try {
                $registry->buildContentFromStructuredInput($sectionType, $this->except(['_token', '_method', 'logo_file', 'image_file', 'item_images']));
            } catch (InvalidArgumentException $e) {
                $validator->errors()->add('section_type', $e->getMessage());
            }
        });
    }
}
