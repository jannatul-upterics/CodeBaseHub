<?php

namespace App\Models;

use App\Services\PublicSitePayloadService;
use App\Services\StyleResolverService;
use Database\Factories\WebsiteThemeSettingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

class WebsiteThemeSetting extends Model
{
    /** @use HasFactory<WebsiteThemeSettingFactory> */
    use CentralConnection, HasFactory;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'website_theme_settings';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'website_id',
        'theme_id',
        'setting_key',
        'setting_value',
    ];

    /**
     * Automatically invalidate cached resolved theme tokens whenever website theme settings change.
     */
    protected static function booted(): void
    {
        static::saved(function (self $setting): void {
            app(StyleResolverService::class)->clearWebsiteCache((int) $setting->website_id);
            app(PublicSitePayloadService::class)->invalidateWebsiteCache((int) $setting->website_id);
        });

        static::deleted(function (self $setting): void {
            app(StyleResolverService::class)->clearWebsiteCache((int) $setting->website_id);
            app(PublicSitePayloadService::class)->invalidateWebsiteCache((int) $setting->website_id);
        });
    }

    /**
     * Get the website that owns this theme setting.
     *
     * @return BelongsTo<Website, $this>
     */
    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class, 'website_id');
    }

    /**
     * Get the theme associated with this setting.
     *
     * @return BelongsTo<Theme, $this>
     */
    public function theme(): BelongsTo
    {
        return $this->belongsTo(Theme::class, 'theme_id');
    }
}
