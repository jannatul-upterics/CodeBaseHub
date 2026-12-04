<?php

namespace App\Http\Requests;

use App\Models\Domain;
use App\Models\Website;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;

class UpdateDomainStatusRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        if (! Auth::check()) {
            return false;
        }

        $website = $this->route('website');
        $domain = $this->route('domain');

        if ($website instanceof Website && $domain instanceof Domain && $domain->tenant_id !== $website->id) {
            abort(404);
        }

        return $domain instanceof Domain
            && ($this->user()?->can('update', $domain) ?? false);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', 'integer', 'in:0,1'],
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
            'status.required' => 'A domain status value is required.',
            'status.integer' => 'The domain status must be either active (1) or disabled (0).',
            'status.in' => 'The domain status must be either active (1) or disabled (0).',
        ];
    }
}
