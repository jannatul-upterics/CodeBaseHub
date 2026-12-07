<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property array<string, mixed> $resource
 */
class PublicSiteResource extends JsonResource
{
    /**
     * Transform the resolved public website payload into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'website' => $this->resource['website'] ?? [],
            'theme' => $this->resource['theme'] ?? [],
            'settings' => $this->resource['settings'] ?? [],
            'seo' => $this->resource['seo'] ?? [],
            'assets' => $this->resource['assets'] ?? [],
        ];
    }
}
