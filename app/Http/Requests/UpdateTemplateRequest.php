<?php

namespace App\Http\Requests;

use App\Services\TemplateBlueprintService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateTemplateRequest extends FormRequest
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
        $templateId = $this->route('template')?->id;

        return [
            'template_name' => ['required', 'string', 'max:255'],
            'slug' => [
                'required',
                'string',
                'max:255',
                Rule::unique('templates', 'slug')->ignore($templateId),
            ],
            'category' => ['nullable', 'string', 'max:60', 'in:business,portfolio,agency,saas,ecommerce,editorial'],
            'view_path' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'preview_image' => ['nullable', 'string', 'max:255'],
            'image' => ['nullable', 'image', 'mimes:jpeg,png,jpg,gif,webp', 'max:4096'],
            'remove_image' => ['sometimes', 'boolean'],
            'version' => ['nullable', 'string', 'max:50'],
            'blueprint_json' => ['nullable', 'string', 'max:50000'],
            'section_blueprint' => ['nullable', 'array'],
            'status' => ['sometimes', 'integer', 'in:0,1'],
        ];
    }

    /**
     * Validate view_path and blueprint JSON cleanly through TemplateBlueprintService.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            app(TemplateBlueprintService::class)->attachRequestValidationErrors(
                $validator,
                $this->input('view_path'),
                $this->input('blueprint_json'),
                $this->input('section_blueprint')
            );
        });
    }
}
