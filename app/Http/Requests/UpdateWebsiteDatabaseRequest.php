<?php

namespace App\Http\Requests;

use App\Models\Website;
use App\Services\DatabaseDriverManager;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class UpdateWebsiteDatabaseRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $website = $this->route('website');

        return Auth::check()
            && $website instanceof Website
            && ($this->user()?->can('updateDatabase', $website) ?? false);
    }

    /**
     * Prepare input for validation.
     */
    protected function prepareForValidation(): void
    {
        $merge = [];

        if ($this->has('driver')) {
            $merge['driver'] = strtolower(trim((string) $this->input('driver')));
        }

        if ($this->has('host')) {
            $merge['host'] = trim((string) $this->input('host'));
        }

        if ($this->has('database')) {
            $merge['database'] = trim((string) $this->input('database'));
        }

        if ($this->has('username')) {
            $merge['username'] = trim((string) $this->input('username'));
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
            'driver' => ['required', 'string', Rule::in(DatabaseDriverManager::SUPPORTED_UI_DRIVERS)],
            'host' => ['required', 'string', 'max:255', 'regex:/^[^\s;]+$/'],
            'port' => ['required', 'integer', 'between:1,65535'],
            'database' => ['required', 'string', 'max:64', 'regex:/^[a-zA-Z0-9_]+$/'],
            'username' => ['required', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'max:255'],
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
            'host.regex' => 'The database host cannot contain whitespace or semicolons.',
            'port.between' => 'The database port must be between 1 and 65535.',
            'database.regex' => 'The database name may only contain alphanumeric characters and underscores.',
        ];
    }
}
