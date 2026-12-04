<?php

namespace App\Http\Requests;

use App\Models\Domain;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class StoreDomainRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return Auth::check() && ($this->user()?->can('create', Domain::class) ?? false);
    }

    /**
     * Whether an omitted protocol should default to HTTPS on this request.
     */
    protected function shouldDefaultProtocol(): bool
    {
        return true;
    }

    /**
     * Prepare input for validation.
     */
    protected function prepareForValidation(): void
    {
        $merge = [];

        if ($this->has('domain')) {
            $domain = trim((string) $this->input('domain'));
            // Strip http:// or https:// if user pasted a URL
            $domain = (string) preg_replace('#^https?://#i', '', $domain);
            $domain = rtrim($domain, '/');
            $merge['domain'] = strtolower($domain);
        }

        if ($this->has('protocol')) {
            $merge['protocol'] = strtolower(trim((string) $this->input('protocol')));
        } elseif ($this->shouldDefaultProtocol()) {
            $merge['protocol'] = Domain::PROTOCOL_HTTPS;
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
        return [
            'domain' => [
                'required',
                'string',
                'max:255',
                'regex:/^(?!:\/\/)([a-zA-Z0-9-_]+\.)+[a-zA-Z]{2,}$/',
                'unique:domains,domain',
            ],
            'protocol' => ['required', 'string', Rule::in(Domain::PROTOCOLS)],
            'is_primary' => ['sometimes', 'boolean'],
            'status' => ['sometimes', 'integer', 'in:0,1'],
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
            'domain.required' => 'The domain is required.',
            'domain.regex' => 'The domain must be a valid FQDN (e.g. app.example.com).',
            'domain.unique' => 'This domain is already registered to another website or entry.',
            'protocol.required' => 'The protocol is required.',
            'protocol.in' => 'The protocol must be either http or https.',
            'status.in' => 'The domain status must be either active (1) or disabled (0).',
        ];
    }
}
