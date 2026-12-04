<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\NormalizesWebsiteInput;
use App\Models\Domain;
use App\Models\Website;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class UpdateWebsiteRequest extends FormRequest
{
    use NormalizesWebsiteInput;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $website = $this->route('website');

        return Auth::check()
            && $website instanceof Website
            && ($this->user()?->can('update', $website) ?? false);
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        $merge = $this->normalizedWebsiteFields();

        if (! empty($merge)) {
            $this->merge($merge);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $website = $this->route('website');
        $websiteId = $website instanceof Website ? $website->id : $website;

        return [
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'template_id' => ['nullable', 'integer', 'exists:templates,id'],
            'theme_id' => ['nullable', 'integer', 'exists:themes,id'],
            'website_name' => ['required', 'string', 'max:255'],
            'domain' => [
                'required',
                'string',
                'max:255',
                'regex:/^(?!:\/\/)([a-zA-Z0-9-_]+\.)+[a-zA-Z]{2,}$/',
                Rule::unique('websites', 'domain')->ignore($websiteId),
                Rule::unique('domains', 'domain')->where(fn ($query) => $query->where('tenant_id', '!=', $websiteId)),
            ],
            'protocol' => ['sometimes', 'required', 'string', Rule::in(Domain::PROTOCOLS)],
            'description' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
            'status' => ['sometimes', 'integer', 'in:0,1'],
            'provider' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * Get custom error messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return $this->sharedWebsiteMessages();
    }
}
