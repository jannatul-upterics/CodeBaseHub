<?php

namespace App\Http\Requests\Concerns;

trait NormalizesWebsiteInput
{
    /**
     * Normalize common website domain, protocol, and status checkbox fields.
     *
     * @return array<string, mixed>
     */
    protected function normalizedWebsiteFields(?string $defaultProtocol = null): array
    {
        $merge = [];

        if ($this->has('domain')) {
            $domain = trim((string) $this->input('domain'));
            $domain = (string) preg_replace('#^https?://#i', '', $domain);
            $domain = rtrim($domain, '/');
            $merge['domain'] = strtolower($domain);
        }

        if (! $this->has('protocol')) {
            if ($defaultProtocol !== null) {
                $merge['protocol'] = $defaultProtocol;
            }
        } else {
            $merge['protocol'] = strtolower(trim((string) $this->input('protocol')));
        }

        if ($this->has('status_submitted') && ! $this->has('status')) {
            $merge['status'] = 0;
        }

        return $merge;
    }

    /**
     * Common validation messages shared across website store and update requests.
     *
     * @return array<string, string>
     */
    protected function sharedWebsiteMessages(): array
    {
        return [
            'website_name.required' => 'The website name is required.',
            'domain.required' => 'The domain name is required.',
            'domain.regex' => 'The domain must be a valid domain name (e.g. example.com).',
            'domain.unique' => 'This domain is already registered with another website.',
            'protocol.required' => 'The protocol is required.',
            'protocol.in' => 'The protocol must be either http or https.',
            'provider.required' => 'A hosting provider is required.',
            'customer_id.exists' => 'The selected customer does not exist.',
            'template_id.exists' => 'The selected template does not exist.',
            'theme_id.exists' => 'The selected theme does not exist.',
            'status.integer' => 'The website status must be either active (1) or inactive (0).',
            'status.in' => 'The website status must be either active (1) or inactive (0).',
        ];
    }
}
