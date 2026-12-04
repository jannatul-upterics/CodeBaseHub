<?php

namespace App\Http\Requests;

use App\Models\Website;
use App\Services\DatabaseDriverManager;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class RetryWebsiteProvisioningRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $website = $this->route('website');

        return Auth::check()
            && $website instanceof Website
            && ($this->user()?->can('retryProvisioning', $website) ?? false);
    }

    /**
     * Prepare input for validation.
     */
    protected function prepareForValidation(): void
    {
        $merge = [];

        if ($this->has('driver') && $this->filled('driver')) {
            $merge['driver'] = strtolower(trim((string) $this->input('driver')));
        }

        if ($this->has('db_host') && $this->filled('db_host')) {
            $merge['db_host'] = trim((string) $this->input('db_host'));
        }

        if ($this->has('db_name') && $this->filled('db_name')) {
            $merge['db_name'] = trim((string) $this->input('db_name'));
        }

        if ($this->has('db_username') && $this->filled('db_username')) {
            $merge['db_username'] = trim((string) $this->input('db_username'));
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
            'tenant_db_mode' => ['nullable', 'string', 'in:create,connect'],
            'driver' => ['nullable', 'string', Rule::in(DatabaseDriverManager::SUPPORTED_UI_DRIVERS)],
            'db_host' => ['nullable', 'string', 'max:255', 'regex:/^[^\s;]+$/'],
            'db_port' => ['nullable', 'integer', 'between:1,65535'],
            'db_name' => ['nullable', 'string', 'max:64', 'regex:/^[a-zA-Z0-9_]+$/'],
            'db_username' => ['nullable', 'string', 'max:255'],
            'db_password' => ['nullable', 'string', 'max:255'],
            'run_migrations' => ['nullable', 'boolean'],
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
            'driver.in' => 'The selected database driver is not supported.',
            'db_host.regex' => 'The database host cannot contain whitespace or semicolons.',
            'db_port.between' => 'The database port must be between 1 and 65535.',
            'db_name.regex' => 'The database name may only contain alphanumeric characters and underscores.',
        ];
    }
}
