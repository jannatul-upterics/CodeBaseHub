<?php

namespace App\Models;

use Database\Factories\TemplateFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

class Template extends Model
{
    /** @use HasFactory<TemplateFactory> */
    use CentralConnection, HasFactory;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'templates';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'template_name',
        'slug',
        'category',
        'view_path',
        'description',
        'preview_image',
        'image_path',
        'version',
        'section_blueprint',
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
            'status' => 'integer',
            'section_blueprint' => 'array',
        ];
    }

    /**
     * Resolve the public URL for the template's uploaded or linked preview image.
     */
    public function getPreviewImageUrlAttribute(): ?string
    {
        if (! empty($this->image_path)) {
            return Storage::disk('public')->url($this->image_path);
        }

        if (! empty($this->preview_image)) {
            return $this->preview_image;
        }

        return null;
    }

    /**
     * Get all websites utilizing this template.
     *
     * @return HasMany<Website, $this>
     */
    public function websites(): HasMany
    {
        return $this->hasMany(Website::class, 'template_id');
    }

    /**
     * Get all active websites currently relying on this template.
     *
     * @return HasMany<Website, $this>
     */
    public function activeWebsites(): HasMany
    {
        return $this->hasMany(Website::class, 'template_id')->where('status', 1);
    }

    /**
     * Get all reusable blueprint pages defined under this template.
     *
     * @return HasMany<Page, $this>
     */
    public function pages(): HasMany
    {
        return $this->hasMany(Page::class, 'template_id');
    }
}
