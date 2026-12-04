<?php

namespace App\Http\Requests;

use App\Services\StyleResolverService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Validator;

class StoreThemeRequest extends FormRequest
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
        return [
            'theme_name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:255', 'unique:themes,slug'],
            'description' => ['nullable', 'string'],
            'preview_image' => ['nullable', 'string', 'max:255'],
            'version' => ['nullable', 'string', 'max:50'],
            'status' => ['sometimes', 'integer', 'in:0,1'],
            'theme_type' => ['nullable', 'string', 'in:gothic,modern,elegant,minimal'],
            'appearance_json' => ['nullable', 'string', 'max:20000'],
            'appearance' => ['nullable', 'array'],
        ];
    }

    /**
     * Configure the validator instance to validate structured appearance JSON safely.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            app(StyleResolverService::class)->attachRequestValidationErrors(
                $validator,
                $this->input('appearance_json'),
                $this->input('theme_type'),
                $this->input('appearance')
            );
        });
    }
}
