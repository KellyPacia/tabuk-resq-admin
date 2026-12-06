<?php

namespace App\Console\Commands;

use App\Models\Hospital;
use App\Support\Geo;
use App\Support\TabukBoundary;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;

class ImportHospitalsCommand extends Command
{
    /**
     * Default south, west, north, east box: Tabuk City, Kalinga and the
     * neighbouring towns responders are dispatched to.
     */
    private const DEFAULT_BBOX = '17.26817,121.21919,17.54843,121.59348';

    /**
     * Two hospitals closer than this are treated as the same place.
     */
    private const DUPLICATE_RADIUS_KM = 0.15;

    /**
     * Public Overpass endpoints, tried in order until one answers.
     *
     * @var list<string>
     */
    private const ENDPOINTS = [
        'https://overpass-api.de/api/interpreter',
        'https://overpass.kumi.systems/api/interpreter',
        'https://overpass.private.coffee/api/interpreter',
    ];

    protected $signature = 'hospitals:import
        {--bbox= : south,west,north,east box to search (default: Tabuk City and nearby areas)}
        {--dry-run : List what the import would add without saving anything}';

    protected $description = 'Import hospitals around Tabuk City from OpenStreetMap (Overpass API).';

    public function handle(): int
    {
        $bbox = $this->boundingBox();

        if ($bbox === null) {
            $this->error('The bounding box must be four numbers: south,west,north,east.');

            return self::FAILURE;
        }

        $this->line(sprintf(
            'Searching OpenStreetMap for hospitals and emergency clinics at %s...',
            implode(',', $bbox),
        ));

        $elements = $this->fetch($this->query($bbox));

        if ($elements === null) {
            $this->error('Every Overpass endpoint failed. Try again in a few minutes.');

            return self::FAILURE;
        }

        $candidates = $this->normalize($elements);

        if ($candidates === []) {
            $this->info('OpenStreetMap returned no named hospitals in this area.');

            return self::SUCCESS;
        }

        $existing = Hospital::query()->get(['id', 'name', 'latitude', 'longitude', 'osm_id']);
        $dryRun = (bool) $this->option('dry-run');
        $rows = [];
        $imported = 0;
        $duplicates = 0;

        foreach ($candidates as $candidate) {
            $isDuplicate = $this->isKnown($candidate, $existing);

            if ($isDuplicate) {
                $duplicates++;
            } elseif (! $dryRun) {
                $hospital = Hospital::query()->create([
                    'name' => $candidate['name'],
                    'address' => $candidate['address'],
                    'phone' => $candidate['phone'],
                    'latitude' => $candidate['latitude'],
                    'longitude' => $candidate['longitude'],
                    'is_active' => true,
                    'is_verified' => false,
                    'source' => Hospital::SOURCE_OSM,
                    'osm_id' => $candidate['osm_id'],
                ]);

                $existing->push($hospital);
                $imported++;
            } else {
                $imported++;
            }

            $rows[] = [
                $candidate['name'],
                $candidate['address'] ?? '—',
                $candidate['phone'] ?? '—',
                number_format($candidate['latitude'], 5).', '.number_format($candidate['longitude'], 5),
                $isDuplicate ? 'skipped (duplicate)' : ($dryRun ? 'would import' : 'imported'),
            ];
        }

        $this->table(['Hospital', 'Address', 'Phone', 'Coordinates', 'Result'], $rows);
        $this->info(sprintf(
            '%d found, %d %s, %d skipped as duplicates.',
            count($candidates),
            $imported,
            $dryRun ? 'to import' : 'imported',
            $duplicates,
        ));

        if (! $dryRun) {
            $this->line('Imported hospitals are usable but unverified: check their pins on the Hospitals page.');
        }

        return self::SUCCESS;
    }

    /**
     * @return list<float>|null
     */
    private function boundingBox(): ?array
    {
        $raw = (string) ($this->option('bbox') ?: self::DEFAULT_BBOX);
        $parts = array_map('trim', explode(',', $raw));

        if (count($parts) !== 4) {
            return null;
        }

        foreach ($parts as $part) {
            if (! is_numeric($part)) {
                return null;
            }
        }

        return array_map('floatval', $parts);
    }

    /**
     * Overpass QL for hospitals, plus clinics that declare emergency care.
     *
     * @param  list<float>  $bbox
     */
    private function query(array $bbox): string
    {
        [$south, $west, $north, $east] = $bbox;
        $box = sprintf('(%F,%F,%F,%F)', $south, $west, $north, $east);

        return <<<QL
        [out:json][timeout:60];
        (
          node["amenity"="hospital"]{$box};
          way["amenity"="hospital"]{$box};
          relation["amenity"="hospital"]{$box};
          node["amenity"="clinic"]["emergency"="yes"]{$box};
          way["amenity"="clinic"]["emergency"="yes"]{$box};
          relation["amenity"="clinic"]["emergency"="yes"]{$box};
        );
        out center tags;
        QL;
    }

    /**
     * Ask each Overpass mirror in turn, retrying with a short backoff.
     *
     * @return array<int, array<string, mixed>>|null
     */
    private function fetch(string $query): ?array
    {
        foreach (self::ENDPOINTS as $endpoint) {
            foreach ([1, 2] as $attempt) {
                try {
                    $response = Http::withHeaders([
                        'User-Agent' => 'TabukRESQ/1.0 (hospital import)',
                        'Accept' => 'application/json',
                    ])->timeout(45)->asForm()->post($endpoint, ['data' => $query]);
                } catch (ConnectionException) {
                    // A slow or unreachable mirror is normal: try the next one.
                    $response = null;
                }

                $payload = $response?->json();

                if ($response?->successful() && is_array($payload) && is_array($payload['elements'] ?? null)) {
                    return $payload['elements'];
                }

                $this->warn(sprintf('%s is unavailable (attempt %d).', parse_url($endpoint, PHP_URL_HOST), $attempt));

                if ($attempt === 1) {
                    sleep(2);
                }
            }
        }

        return null;
    }

    /**
     * Keep only named places with usable coordinates.
     *
     * @param  array<int, array<string, mixed>>  $elements
     * @return list<array{osm_id: string, name: string, address: ?string, phone: ?string, latitude: float, longitude: float}>
     */
    private function normalize(array $elements): array
    {
        $candidates = [];

        foreach ($elements as $element) {
            $tags = is_array($element['tags'] ?? null) ? $element['tags'] : [];
            $name = $tags['name'] ?? $tags['name:en'] ?? null;

            // Clinics only belong in the directory when they declare emergency care.
            if (($tags['amenity'] ?? null) === 'clinic' && ($tags['emergency'] ?? null) !== 'yes') {
                continue;
            }
            $latitude = $element['lat'] ?? $element['center']['lat'] ?? null;
            $longitude = $element['lon'] ?? $element['center']['lon'] ?? null;

            if (! is_string($name) || trim($name) === '' || ! is_numeric($latitude) || ! is_numeric($longitude)) {
                continue;
            }

            // Only hospitals actually inside Tabuk City are of interest.
            if (! TabukBoundary::isInside((float) $latitude, (float) $longitude)) {
                continue;
            }

            $candidates[] = [
                'osm_id' => ($element['type'] ?? 'node').'/'.($element['id'] ?? uniqid()),
                'name' => mb_substr(trim($name), 0, 255),
                'address' => $this->address($tags),
                'phone' => $this->phone($tags),
                'latitude' => (float) $latitude,
                'longitude' => (float) $longitude,
            ];
        }

        return $candidates;
    }

    /**
     * @param  array<string, mixed>  $tags
     */
    private function address(array $tags): ?string
    {
        if (is_string($tags['addr:full'] ?? null) && trim($tags['addr:full']) !== '') {
            return mb_substr(trim($tags['addr:full']), 0, 255);
        }

        $street = trim(implode(' ', array_filter([
            $tags['addr:housenumber'] ?? null,
            $tags['addr:street'] ?? null,
        ], fn ($part) => is_string($part) && $part !== '')));

        $locality = trim(implode(', ', array_filter([
            $tags['addr:barangay'] ?? $tags['addr:suburb'] ?? null,
            $tags['addr:city'] ?? null,
        ], fn ($part) => is_string($part) && $part !== '')));

        $address = trim(implode(', ', array_filter([$street, $locality])));

        return $address === '' ? null : mb_substr($address, 0, 255);
    }

    /**
     * @param  array<string, mixed>  $tags
     */
    private function phone(array $tags): ?string
    {
        $phone = $tags['phone'] ?? $tags['contact:phone'] ?? null;

        if (! is_string($phone) || trim($phone) === '') {
            return null;
        }

        return mb_substr(trim($phone), 0, 30);
    }

    /**
     * @param  array{osm_id: string, name: string, latitude: float, longitude: float}  $candidate
     * @param  Collection<int, Hospital>  $existing
     */
    private function isKnown(array $candidate, Collection $existing): bool
    {
        return $existing->contains(function (Hospital $hospital) use ($candidate): bool {
            if ($hospital->osm_id !== null && $hospital->osm_id === $candidate['osm_id']) {
                return true;
            }

            if ($hospital->latitude === null || $hospital->longitude === null) {
                return false;
            }

            if (mb_strtolower(trim($hospital->name)) !== mb_strtolower($candidate['name'])) {
                return false;
            }

            return Geo::distanceKm(
                (float) $hospital->latitude,
                (float) $hospital->longitude,
                $candidate['latitude'],
                $candidate['longitude'],
            ) <= self::DUPLICATE_RADIUS_KM;
        });
    }
}
