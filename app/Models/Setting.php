<?php

namespace App\Models;

use App\Services\PublicSitePayloadService;
use Database\Factories\SettingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Setting extends Model
{
    /** @use HasFactory<SettingFactory> */
    use HasFactory;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'settings';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'website_id',
        'setting_key',
        'setting_value',
        'type',
        'group',
        'is_public',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_public' => 'boolean',
        ];
    }

    /**
     * Automatically invalidate cached public API settings on changes.
     */
    protected static function booted(): void
    {
        static::saved(function (self $setting): void {
            if ($setting->website_id) {
                app(PublicSitePayloadService::class)->invalidateWebsiteCache((int) $setting->website_id);
            }
        });

        static::deleted(function (self $setting): void {
            if ($setting->website_id) {
                app(PublicSitePayloadService::class)->invalidateWebsiteCache((int) $setting->website_id);
            }
        });
    }

    /**
     * Get the website that owns this setting.
     *
     * @return BelongsTo<Website, $this>
     */
    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class, 'website_id');
    }
}
