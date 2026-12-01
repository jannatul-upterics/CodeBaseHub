<?php

namespace App\Http\Requests;

use App\Models\Domain;
use App\Models\Website;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class UpdateWebsiteRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return Auth::check();
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        $merge = [];

        if ($this->has('domain')) {
            $domain = trim((string) $this->input('domain'));
            $domain = (string) preg_replace('#^https?://#i', '', $domain);
            $domain = rtrim($domain, '/');
            $merge['domain'] = strtolower($domain);
        }

        if ($this->has('protocol')) {
            $merge['protocol'] = strtolower(trim((string) $this->input('protocol')));
        }

        if ($this->has('status_submitted')) {
            $merge['status'] = $this->boolean('status') ? 1 : 0;
        } elseif ($this->has('status')) {
            $merge['status'] = (int) $this->input('status');
        }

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
        return [
            'website_name.required' => 'The website name is required.',
            'domain.required' => 'The domain name is required.',
            'domain.unique' => 'This domain is already registered with another website.',
            'protocol.required' => 'The protocol is required.',
            'protocol.in' => 'The protocol must be either http or https.',
            'provider.required' => 'A hosting provider is required.',
        ];
    }
}
