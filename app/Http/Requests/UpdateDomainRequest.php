<?php

namespace App\Http\Requests;

use App\Models\Domain;
use App\Models\Website;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class UpdateDomainRequest extends StoreDomainRequest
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
     * Preserve existing protocol when omitted during updates.
     */
    protected function shouldDefaultProtocol(): bool
    {
        return false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Domain|string|int $domain */
        $domain = $this->route('domain');
        $domainId = $domain instanceof Domain ? $domain->id : (int) $domain;

        $rules = parent::rules();
        $rules['domain'] = [
            'required',
            'string',
            'max:255',
            'regex:/^(?!:\/\/)([a-zA-Z0-9-_]+\.)+[a-zA-Z]{2,}$/',
            Rule::unique('domains', 'domain')->ignore($domainId),
        ];
        $rules['protocol'] = ['sometimes', 'required', 'string', Rule::in(Domain::PROTOCOLS)];

        return $rules;
    }
}
