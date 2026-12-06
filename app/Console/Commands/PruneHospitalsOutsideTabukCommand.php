<?php

namespace App\Console\Commands;

use App\Models\Hospital;
use App\Support\TabukBoundary;
use Illuminate\Console\Command;

class PruneHospitalsOutsideTabukCommand extends Command
{
    protected $signature = 'hospitals:prune-outside-tabuk
        {--dry-run : List hospitals outside Tabuk City without deleting them}';

    protected $description = 'Delete hospitals whose coordinates fall outside Tabuk City, Kalinga.';

    public function handle(): int
    {
        $outside = Hospital::query()
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->get()
            ->filter(function (Hospital $hospital): bool {
                return ! TabukBoundary::isInside(
                    (float) $hospital->latitude,
                    (float) $hospital->longitude,
                );
            })
            ->values();

        if ($outside->isEmpty()) {
            $this->info('No hospitals outside Tabuk City.');

            return self::SUCCESS;
        }

        $dryRun = (bool) $this->option('dry-run');
        $rows = [];
        $deletable = 0;
        $referenced = 0;

        foreach ($outside as $hospital) {
            $incidentCount = $hospital->incidents()->count();
            $referencedByIncident = $incidentCount > 0;

            if ($referencedByIncident) {
                $referenced++;
            } else {
                $deletable++;
            }

            $rows[] = [
                $hospital->name,
                number_format((float) $hospital->latitude, 5).', '.number_format((float) $hospital->longitude, 5),
                $incidentCount,
                $referencedByIncident
                    ? 'kept (referenced by incident)'
                    : ($dryRun ? 'would delete' : 'deleted'),
            ];
        }

        $this->table(['Hospital', 'Coordinates', 'Incidents', 'Result'], $rows);

        if ($dryRun) {
            $this->info(sprintf(
                '%d outside Tabuk: %d would be deleted, %d kept (referenced by incidents).',
                $outside->count(),
                $deletable,
                $referenced,
            ));

            return self::SUCCESS;
        }

        foreach ($outside as $hospital) {
            if ($hospital->incidents()->count() > 0) {
                continue;
            }

            $hospital->delete();
        }

        $this->info(sprintf(
            '%d deleted, %d kept (referenced by incidents).',
            $deletable,
            $referenced,
        ));

        return self::SUCCESS;
    }
}
