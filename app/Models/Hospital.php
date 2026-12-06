<?php

namespace App\Models;

use App\Support\Geo;
use App\Support\TabukBoundary;
use Database\Factories\HospitalFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class Hospital extends Model
{
    /** @use HasFactory<HospitalFactory> */
    use HasFactory;

    /**
     * Added by hand in the operations dashboard.
     */
    public const SOURCE_MANUAL = 'manual';

    /**
     * Imported from OpenStreetMap through the Overpass API.
     */
    public const SOURCE_OSM = 'osm';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'is_active' => 'boolean',
            'is_verified' => 'boolean',
        ];
    }

    /**
     * Hospitals responders may still be sent to.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Hospitals an operations centre has checked against the ground truth.
     */
    public function scopeVerified(Builder $query): Builder
    {
        return $query->where('is_verified', true);
    }

    public function incidents(): HasMany
    {
        return $this->hasMany(Incident::class);
    }

    /**
     * Active hospitals sorted by straight-line (Haversine) distance to a pin.
     *
     * @return Collection<int, self>
     */
    public static function nearestTo(float $latitude, float $longitude, int $limit = 50): Collection
    {
        return static::query()
            ->active()
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->get()
            ->filter(function (self $hospital): bool {
                return $hospital->latitude !== null
                    && $hospital->longitude !== null
                    && TabukBoundary::isInside(
                        (float) $hospital->latitude,
                        (float) $hospital->longitude,
                    );
            })
            ->each(function (self $hospital) use ($latitude, $longitude): void {
                $hospital->setAttribute('distance_km', round(Geo::distanceKm(
                    $latitude,
                    $longitude,
                    (float) $hospital->latitude,
                    (float) $hospital->longitude,
                ), 2));
            })
            ->sortBy([
                ['distance_km', 'asc'],
                ['name', 'asc'],
            ])
            ->take($limit)
            ->values();
    }
}
