<?php

namespace App\Models;

use Database\Factories\AdvisoryFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $title
 * @property string $message
 * @property string $severity
 * @property int|null $barangay_id
 * @property Carbon|null $published_at
 * @property Carbon|null $expires_at
 * @property bool $is_active
 * @property int $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Barangay|null $barangay
 * @property-read User $creator
 */
class Advisory extends Model
{
    /** @use HasFactory<AdvisoryFactory> */
    use HasFactory;

    public const SEVERITY_INFO = 'info';

    public const SEVERITY_WARNING = 'warning';

    public const SEVERITY_CRITICAL = 'critical';

    /**
     * Every severity an advisory can carry.
     *
     * @var list<string>
     */
    public const SEVERITIES = [
        self::SEVERITY_INFO,
        self::SEVERITY_WARNING,
        self::SEVERITY_CRITICAL,
    ];

    protected $guarded = [];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
            'expires_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    /**
     * The barangay the advisory applies to, if it is limited to one.
     */
    public function barangay(): BelongsTo
    {
        return $this->belongsTo(Barangay::class);
    }

    /**
     * The administrator who published the advisory.
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Advisories that have already been published.
     */
    public function scopePublished(Builder $query): Builder
    {
        // Compare in the application timezone (Asia/Manila) so that advisories
        // published "now" in local time are not hidden by a UTC mismatch.
        $now = Carbon::now(config('app.timezone', 'Asia/Manila'));

        return $query->whereNotNull('published_at')
            ->where('published_at', '<=', $now);
    }

    /**
     * Advisories the app should show: published, active and not expired.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->published()
            ->where(function (Builder $query): void {
                $now = Carbon::now(config('app.timezone', 'Asia/Manila'));
                $query->whereNull('expires_at')
                    ->orWhere('expires_at', '>', $now);
            });
    }

    /**
     * Active advisories whose expiry has passed.
     */
    public function scopeExpired(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now());
    }

    /**
     * Advisories that are manually archived or have expired.
     */
    public function scopeArchived(Builder $query): Builder
    {
        return $query->where(function (Builder $query): void {
            $query->where('is_active', false)
                ->orWhere(function (Builder $query): void {
                    $query->whereNotNull('expires_at')
                        ->where('expires_at', '<=', now());
                });
        });
    }
}
