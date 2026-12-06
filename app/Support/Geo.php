<?php

namespace App\Support;

/**
 * Distance helpers used by the alert feed and the live tracking map.
 */
final class Geo
{
    private const EARTH_RADIUS_KM = 6371.0;

    /**
     * Average city driving speed used when the responder reports no speed.
     */
    private const FALLBACK_SPEED_KPH = 40.0;

    /**
     * Great-circle distance between two pins, in kilometres.
     */
    public static function distanceKm(float $fromLatitude, float $fromLongitude, float $toLatitude, float $toLongitude): float
    {
        $latitudeDelta = deg2rad($toLatitude - $fromLatitude);
        $longitudeDelta = deg2rad($toLongitude - $fromLongitude);

        $a = sin($latitudeDelta / 2) ** 2
            + cos(deg2rad($fromLatitude)) * cos(deg2rad($toLatitude)) * sin($longitudeDelta / 2) ** 2;

        return self::EARTH_RADIUS_KM * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    /**
     * Straight-line ETA in whole minutes, using the reported speed when usable.
     */
    public static function etaMinutes(float $distanceKm, ?float $speedKph = null): int
    {
        $speed = $speedKph !== null && $speedKph > 1.0 ? $speedKph : self::FALLBACK_SPEED_KPH;

        return (int) max(1, round($distanceKm / $speed * 60));
    }
}
