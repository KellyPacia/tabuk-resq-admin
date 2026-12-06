<?php

namespace App\Support;

/**
 * Values shared by the mobile API and the operations dashboard.
 *
 * The dashboard stores incidents with the same status, accident type and
 * severity values the app uses, so the maps below are the documented
 * conversion point rather than a remapping of different vocabularies.
 */
final class ApiValues
{
    /**
     * Accident types accepted from the app.
     *
     * @var list<string>
     */
    public const ACCIDENT_TYPES = [
        'motorcycle_collision',
        'vehicle_collision',
        'pedestrian_hit',
        'hit_and_run',
        'other',
    ];

    /**
     * Severities accepted from the app.
     *
     * @var list<string>
     */
    public const SEVERITIES = ['minor', 'serious', 'life_threatening'];

    /**
     * Statuses the app understands.
     *
     * @var list<string>
     */
    public const STATUSES = [
        'new',
        'verified',
        'dispatched',
        'en_route',
        'on_scene',
        'transported',
        'resolved',
        'cancelled',
    ];

    /**
     * Statuses a responder may set from the field.
     *
     * @var list<string>
     */
    public const FIELD_STATUSES = ['en_route', 'on_scene', 'transported', 'resolved'];

    /**
     * @var array<string, string>
     */
    private const STATUS_MAP = [
        'new' => 'new',
        'verified' => 'verified',
        'dispatched' => 'dispatched',
        'en_route' => 'en_route',
        'on_scene' => 'on_scene',
        'transported' => 'transported',
        'resolved' => 'resolved',
        'cancelled' => 'cancelled',
    ];

    /**
     * @var array<string, string>
     */
    private const ACCIDENT_TYPE_MAP = [
        'motorcycle_collision' => 'motorcycle_collision',
        'vehicle_collision' => 'vehicle_collision',
        'pedestrian_hit' => 'pedestrian_hit',
        'hit_and_run' => 'hit_and_run',
        'other' => 'other',
    ];

    /**
     * @var array<string, string>
     */
    private const SEVERITY_MAP = [
        'minor' => 'minor',
        'serious' => 'serious',
        'life_threatening' => 'life_threatening',
    ];

    public static function status(?string $status): ?string
    {
        return $status === null ? null : (self::STATUS_MAP[$status] ?? $status);
    }

    public static function accidentType(?string $accidentType): ?string
    {
        return $accidentType === null ? null : (self::ACCIDENT_TYPE_MAP[$accidentType] ?? $accidentType);
    }

    public static function severity(?string $severity): ?string
    {
        return $severity === null ? null : (self::SEVERITY_MAP[$severity] ?? $severity);
    }
}
