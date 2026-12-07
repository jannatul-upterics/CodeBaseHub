<?php

namespace App\Models;

use App\Services\PublicSitePayloadService;
use Database\Factories\MediaFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Media extends Model
{
    /** @use HasFactory<MediaFactory> */
    use HasFactory;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'media';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'website_id',
        'file_name',
        'original_name',
        'file_path',
        'disk',
        'file_type',
        'mime_type',
        'file_size',
        'alt_text',
        'caption',
        'collection',
        'model_type',
        'model_id',
        'status',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'file_size' => 'integer',
            'model_id' => 'integer',
            'status' => 'integer',
        ];
    }

    /**
     * Automatically invalidate cached public API assets on media changes.
     */
    protected static function booted(): void
    {
        static::saved(function (self $media): void {
            if ($media->website_id) {
                app(PublicSitePayloadService::class)->invalidateWebsiteCache((int) $media->website_id);
            }
        });

        static::deleted(function (self $media): void {
            if ($media->website_id) {
                app(PublicSitePayloadService::class)->invalidateWebsiteCache((int) $media->website_id);
            }
        });
    }

    /**
     * Get the website that owns this media file.
     *
     * @return BelongsTo<Website, $this>
     */
    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class, 'website_id');
    }
}
