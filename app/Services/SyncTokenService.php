<?php

namespace App\Services;

use App\Http\Middleware\TenantConnection;
use App\Models\Website;
use Illuminate\Support\Str;

class SyncTokenService
{
    public const TOKEN_PREFIX = 'cbh_sync_';

    /**
     * Generate or rotate a cryptographically secure per-website Bearer token.
     * Stores only the SHA-256 hash and a non-sensitive display prefix; returns the plaintext token once.
     */
    public function generate(Website $website): string
    {
        $plainToken = self::TOKEN_PREFIX.Str::random(48);
        $hash = $this->hashToken($plainToken);

        $website->forceFill([
            'sync_token_hash' => $hash,
            'sync_token_prefix' => substr($plainToken, 0, 14),
            'sync_token_created_at' => now(),
        ])->save();

        return $plainToken;
    }

    /**
     * Revoke the website's sync Bearer token immediately.
     */
    public function revoke(Website $website): void
    {
        $website->forceFill([
            'sync_token_hash' => null,
            'sync_token_prefix' => null,
            'sync_token_created_at' => null,
        ])->save();
    }

    /**
     * Verify whether a raw Bearer token matches the specified website's stored hash.
     */
    public function verifyForWebsite(Website $website, ?string $plainToken): bool
    {
        if (! is_string($plainToken) || $plainToken === '' || empty($website->sync_token_hash)) {
            return false;
        }

        return hash_equals((string) $website->sync_token_hash, $this->hashToken($plainToken));
    }

    /**
     * Resolve the website that owns the given raw Bearer token, if any.
     */
    public function findWebsiteByToken(?string $plainToken): ?Website
    {
        if (! is_string($plainToken) || $plainToken === '') {
            return null;
        }

        $centralConn = TenantConnection::getCentralConnection();

        return Website::on($centralConn)
            ->where('sync_token_hash', $this->hashToken($plainToken))
            ->first();
    }

    public function hashToken(string $plainToken): string
    {
        return hash('sha256', $plainToken);
    }
}
