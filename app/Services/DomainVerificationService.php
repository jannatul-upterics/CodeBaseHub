<?php

namespace App\Services;

use App\Models\Domain;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class DomainVerificationService
{
    /**
     * Verify DNS records (A / CNAME) and SSL certificate status for the given domain.
     *
     * @return array{
     *     dns_verified: bool,
     *     ssl_enabled: bool,
     *     record_type: ?string,
     *     ssl_reason: ?string,
     *     message: string,
     *     is_warning: bool
     * }
     */
    public function verify(Domain $domain): array
    {
        $host = strtolower(trim((string) $domain->domain));

        if ($host === '') {
            return [
                'dns_verified' => false,
                'ssl_enabled' => false,
                'record_type' => null,
                'ssl_reason' => 'Invalid hostname.',
                'message' => 'Cannot verify an empty domain hostname.',
                'is_warning' => true,
            ];
        }

        try {
            $recordType = $this->detectDnsRecordType($host);
        } catch (Throwable $e) {
            Log::warning('DNS verification lookup failed', [
                'domain_id' => $domain->id,
                'domain' => $host,
            ]);

            return [
                'dns_verified' => false,
                'ssl_enabled' => false,
                'record_type' => null,
                'ssl_reason' => 'DNS lookup error.',
                'message' => "DNS lookup could not be completed for '{$host}'. Please check your DNS configuration and try again.",
                'is_warning' => true,
            ];
        }

        if ($recordType === null) {
            return [
                'dns_verified' => false,
                'ssl_enabled' => false,
                'record_type' => null,
                'ssl_reason' => 'DNS not resolved.',
                'message' => "DNS check failed for '{$host}'. No active A or CNAME DNS record was detected pointing to this platform. Please check your DNS registrar settings.",
                'is_warning' => true,
            ];
        }

        $sslCheck = $this->inspectSslCertificate($host);
        $sslValid = (bool) ($sslCheck['valid'] ?? false);
        $sslReason = $sslCheck['reason'] ?? null;

        if ($sslValid) {
            return [
                'dns_verified' => true,
                'ssl_enabled' => true,
                'record_type' => $recordType,
                'ssl_reason' => null,
                'message' => "DNS verified ({$recordType} record) for '{$host}' and a valid SSL certificate is active.",
                'is_warning' => false,
            ];
        }

        $reasonDetail = $sslReason ? " ({$sslReason})" : '';

        return [
            'dns_verified' => true,
            'ssl_enabled' => false,
            'record_type' => $recordType,
            'ssl_reason' => $sslReason,
            'message' => "DNS verified ({$recordType} record) for '{$host}', but no valid SSL certificate was detected on port 443{$reasonDetail}.",
            'is_warning' => false,
        ];
    }

    /**
     * Check whether the parsed X.509 certificate is within its validity window.
     *
     * @param  array<string, mixed>  $parsedCert
     */
    public function isCertificateWithinValidityWindow(array $parsedCert, ?int $timestamp = null): bool
    {
        $now = $timestamp ?? time();

        if (! isset($parsedCert['validFrom_time_t'], $parsedCert['validTo_time_t'])) {
            return false;
        }

        $validFrom = (int) $parsedCert['validFrom_time_t'];
        $validTo = (int) $parsedCert['validTo_time_t'];

        return $now >= $validFrom && $now <= $validTo;
    }

    /**
     * Detect whether an A or CNAME record exists for the host.
     */
    protected function detectDnsRecordType(string $host): ?string
    {
        if ($this->hasDnsRecord($host, 'A')) {
            return 'A';
        }

        if ($this->hasDnsRecord($host, 'CNAME')) {
            return 'CNAME';
        }

        return null;
    }

    /**
     * Perform a DNS record lookup for the specified record type.
     *
     * @throws RuntimeException
     */
    protected function hasDnsRecord(string $host, string $type): bool
    {
        $lookupError = null;
        set_error_handler(static function (int $severity, string $message) use (&$lookupError): bool {
            $lookupError = $message;

            return true;
        });

        try {
            $found = checkdnsrr($host, $type);
        } finally {
            restore_error_handler();
        }

        if ($lookupError !== null) {
            throw new RuntimeException($lookupError);
        }

        return $found;
    }

    /**
     * Inspect the TLS handshake and peer certificate on port 443.
     *
     * @return array{valid: bool, reason: ?string}
     */
    protected function inspectSslCertificate(string $host): array
    {
        $context = stream_context_create([
            'ssl' => [
                'capture_peer_cert' => true,
                'verify_peer' => true,
                'verify_peer_name' => true,
            ],
        ]);

        $socket = null;
        try {
            $errno = 0;
            $errstr = '';
            $socket = @stream_socket_client(
                "ssl://{$host}:443",
                $errno,
                $errstr,
                3,
                STREAM_CLIENT_CONNECT,
                $context
            );

            if (! $socket) {
                return [
                    'valid' => false,
                    'reason' => 'TLS handshake failed or port 443 is unreachable',
                ];
            }

            $params = stream_context_get_params($socket);
            $cert = $params['options']['ssl']['peer_certificate'] ?? null;

            if ($cert === null) {
                return [
                    'valid' => false,
                    'reason' => 'No peer SSL certificate presented',
                ];
            }

            $parsed = openssl_x509_parse($cert);
            if (! is_array($parsed) || ! $this->isCertificateWithinValidityWindow($parsed)) {
                return [
                    'valid' => false,
                    'reason' => 'SSL certificate is expired or not yet valid',
                ];
            }

            return [
                'valid' => true,
                'reason' => null,
            ];
        } catch (Throwable) {
            return [
                'valid' => false,
                'reason' => 'SSL verification failed',
            ];
        } finally {
            if (is_resource($socket)) {
                fclose($socket);
            }
        }
    }
}
