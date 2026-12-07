<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class SyncPageRequest extends FormRequest
{
    /**
     * Authorization is enforced by AuthenticateWebsiteSyncToken middleware.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to incoming tenant page sync requests.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'action' => ['sometimes', 'string', 'in:save,delete'],
            'force' => ['sometimes', 'boolean'],
            'page' => ['required', 'array'],
            'page.id' => ['nullable', 'integer', 'min:1'],
            'page.central_page_id' => ['nullable', 'integer', 'min:1'],
            'page.slug' => ['required_without_all:page.id,page.central_page_id', 'nullable', 'string', 'max:255'],
            'page.title' => ['nullable', 'string', 'max:255'],
            'page.page_type' => ['nullable', 'string', 'max:64'],
            'page.is_homepage' => ['nullable', 'boolean'],
            'page.status' => ['nullable', 'integer', 'in:0,1'],
            'page.content' => ['nullable', 'string'],
            'page.meta_title' => ['nullable', 'string', 'max:255'],
            'page.meta_description' => ['nullable', 'string', 'max:1000'],
            'page.canonical_url' => ['nullable', 'string', 'max:500'],
            'page.robots' => ['nullable', 'string', 'max:100'],
            'page.og_image' => ['nullable', 'string', 'max:500'],
            'page.sort_order' => ['nullable', 'integer', 'min:0'],
            'page.is_indexable' => ['nullable', 'boolean'],
            'page.updated_at' => ['nullable', 'date'],
            'page.sync_hash' => ['nullable', 'string', 'max:64'],
            'page.sections_data' => ['nullable'],
            'page.metadata' => ['nullable', 'array'],
        ];
    }
}
