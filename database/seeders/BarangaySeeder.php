<?php

namespace Database\Seeders;

use App\Models\Barangay;
use Illuminate\Database\Seeder;

class BarangaySeeder extends Seeder
{
    /**
     * The 43 barangays of the City of Tabuk (PSGC 1403213000), each resolved
     * to a place registered in Google Maps inside the Tabuk city limit.
     *
     * Coordinates come from the Google Places API — the barangay's locality
     * pin, or its barangay hall when no locality pin exists. Refresh with
     * `php artisan db:seed --class=BarangaySeeder`.
     *
     * @var array<int, array{0: string, 1: float, 2: float}>
     */
    private const BARANGAYS = [
        ['Agbannawag', 17.3734129, 121.5492157],
        ['Amlao', 17.3831095, 121.3026883],
        ['Appas', 17.4474474, 121.4583313],
        ['Bado Dangwa', 17.4061269, 121.3970415],
        ['Bagumbayan', 17.4110064, 121.2645819],
        ['Balawag', 17.3792909, 121.35618],
        ['Balong', 17.5255168, 121.4758547],
        ['Bantay', 17.4040292, 121.3667721],
        ['Bulanao', 17.4153024, 121.441135],
        ['Bulanao Norte', 17.4299264, 121.4713265],
        ['Bulo', 17.3654941, 121.517627],
        ['Cabaritan', 17.4866983, 121.433632],
        ['Cabaruan', 17.5233514, 121.4627576],
        ['Calaccad', 17.2982549, 121.4284756],
        ['Calanan', 17.4262799, 121.417046],
        ['Casigayan', 17.4719322, 121.4703594],
        ['Cudal', 17.3188917, 121.4359388],
        ['Dagupan Centro', 17.4725178, 121.4669567],
        ['Dagupan Weste', 17.474945, 121.4541881],
        ['Dilag', 17.4747646, 121.4892689],
        ['Dupag', 17.4035408, 121.2454674],
        ['Gobgob', 17.4725309, 121.4309162],
        ['Guilayon', 17.4487538, 121.3484448],
        ['Ipil', 17.4391877, 121.4850384],
        ['Lacnog', 17.400455, 121.5353319],
        ['Lacnog West', 17.3996191, 121.5190799],
        ['Lanna', 17.526873, 121.4399448],
        ['Laya East', 17.5024554, 121.4770388],
        ['Laya West', 17.4984142, 121.4656188],
        ['Lucog', 17.4042625, 121.3157031],
        ['Magnao', 17.4318532, 121.3143109],
        ['Magsaysay', 17.4597901, 121.4620248],
        ['Malalao', 17.3230698, 121.5463089],
        ['Malin-awa', 17.3777306, 121.3941835],
        ['Masablang', 17.5380116, 121.438697],
        ['Nambaran', 17.4433961, 121.5168089],
        ['Nambucayan', 17.452795, 121.374875],
        ['Naneng', 17.3964503, 121.2712203],
        ['New Tanglag', 17.4622625, 121.4267344],
        ['San Juan', 17.4390271, 121.4514159],
        ['San Julian', 17.4971326, 121.487904],
        ['Suyang', 17.3964768, 121.3466871],
        ['Tuga', 17.5035687, 121.4379568],
    ];

    public function run(): void
    {
        foreach (self::BARANGAYS as [$name, $latitude, $longitude]) {
            Barangay::updateOrCreate(
                ['name' => $name],
                ['latitude' => $latitude, 'longitude' => $longitude],
            );
        }
    }
}
