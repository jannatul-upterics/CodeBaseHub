<?php

namespace App\Models;

use Database\Factories\WebsiteDatabaseConnectionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

class WebsiteDatabaseConnection extends Model
{
    /** @use HasFactory<WebsiteDatabaseConnectionFactory> */
    use CentralConnection, HasFactory;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'website_database_connections';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'website_id',
        'driver',
        'host',
        'port',
        'database',
        'username',
        'password',
        'last_tested_at',
        'last_test_status',
        'last_test_message',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'port' => 'integer',
            'password' => 'encrypted',
            'last_tested_at' => 'datetime',
        ];
    }

    /**
     * Determine whether the connection passed its latest verification test.
     */
    public function isVerified(): bool
    {
        return $this->last_test_status === 'verified';
    }

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
    ];

    /**
     * Get the website that owns this database connection.
     *
     * @return BelongsTo<Website, $this>
     */
    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class, 'website_id');
    }
}
