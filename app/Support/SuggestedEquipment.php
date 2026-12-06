<?php

namespace App\Support;

/**
 * Equipment a crew should load for an accident, derived from the accident type
 * and the severity the citizen reported. This is guidance for the responder and
 * the operations centre, not a dispatch decision.
 */
final class SuggestedEquipment
{
    /**
     * Everything a crew carries for each reported severity.
     *
     * @var array<string, list<string>>
     */
    private const BY_SEVERITY = [
        'minor' => ['first aid kit', 'bleeding control kit'],
        'serious' => ['spine board', 'cervical collar', 'bleeding control kit', 'splints', 'stretcher'],
        'life_threatening' => ['spine board', 'cervical collar', 'bleeding control kit', 'oxygen', 'splints', 'stretcher', 'extra ambulance'],
    ];

    /**
     * Extra kit that the crash pattern calls for on top of the severity list.
     *
     * @var array<string, list<string>>
     */
    private const BY_ACCIDENT_TYPE = [
        'motorcycle_collision' => ['helmet removal kit', 'extrication tools'],
        'vehicle_collision' => ['extrication tools', 'glass blanket'],
        'pedestrian_hit' => ['cervical collar', 'splints'],
        'hit_and_run' => ['bleeding control kit'],
        'other' => [],
    ];

    /**
     * @return list<string>
     */
    public static function for(?string $accidentType, ?string $severity): array
    {
        $equipment = self::BY_SEVERITY[$severity ?? ''] ?? self::BY_SEVERITY['minor'];

        foreach (self::BY_ACCIDENT_TYPE[$accidentType ?? ''] ?? [] as $item) {
            if (! in_array($item, $equipment, true)) {
                $equipment[] = $item;
            }
        }

        return $equipment;
    }
}
