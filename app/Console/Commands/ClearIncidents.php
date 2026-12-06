<?php

namespace App\Console\Commands;

use App\Models\Incident;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class ClearIncidents extends Command
{
    protected $signature = 'app:clear-incidents
                            {--dry-run : Show what would be deleted without deleting anything}
                            {--force : Skip the RESET confirmation and allow production}';

    protected $description = 'Delete all incident reports and everything attached to them, keeping users, hospitals, advisories and settings';

    private const MEDIA_DIRECTORIES = ['incident-photos', 'incident-voice'];

    public function handle(): int
    {
        if ($this->getLaravel()->environment('production') && ! $this->option('force')) {
            $this->components->error('APP_ENV is production. Re-run with --force if you really mean to delete this data.');

            return self::FAILURE;
        }

        $incidentCount = Incident::query()->count();
        $reportCount = Schema::hasTable('pcr_reports') ? DB::table('pcr_reports')->count() : 0;
        $historyCount = Schema::hasTable('incident_status_histories') ? DB::table('incident_status_histories')->count() : 0;
        $locationCount = Schema::hasTable('responder_locations') ? DB::table('responder_locations')->count() : 0;
        $notificationCount = Schema::hasTable('notifications')
            ? DB::table('notifications')->where('data', 'like', '%incident_id%')->count()
            : 0;
        $idempotencyCount = Schema::hasTable('idempotency_keys') ? DB::table('idempotency_keys')->count() : 0;
        $affectedResponders = Incident::query()->whereNotNull('assigned_user_id')->distinct()->count('assigned_user_id');
        $files = $this->mediaFiles();

        $this->components->info('Incident reset preview');
        $this->table(
            ['Deleted', 'Count'],
            [
                ['Incidents', $incidentCount],
                ['PCR reports', $reportCount],
                ['Status history entries', $historyCount],
                ['Responder location points', $locationCount],
                ['Incident alerts/notifications', $notificationCount],
                ['Idempotency keys', $idempotencyCount],
                ['Uploaded photos and voice files', count($files)],
                ['Responders reset to available', $affectedResponders],
                ['Users, hospitals, advisories, settings', 'kept'],
            ],
        );

        if ($this->option('dry-run')) {
            $this->components->info('Dry run: nothing was deleted.');

            return self::SUCCESS;
        }

        if (! $this->option('force')) {
            if (! $this->input->isInteractive()) {
                $this->components->error('This command needs an interactive terminal so you can type RESET.');

                return self::FAILURE;
            }

            if ($this->ask('Type RESET to delete this data') !== 'RESET') {
                $this->components->warn('Aborted. Nothing was deleted.');

                return self::FAILURE;
            }
        }

        $assignedUserIds = Incident::query()->whereNotNull('assigned_user_id')->pluck('assigned_user_id')->unique()->values();

        DB::transaction(function () use ($assignedUserIds): void {
            $incidentIds = Incident::query()->pluck('id');

            if (Schema::hasTable('notifications')) {
                foreach ($incidentIds as $incidentId) {
                    DB::table('notifications')
                        ->where('data', 'like', '%'.$incidentId.'%')
                        ->delete();
                }
            }

            if (Schema::hasTable('idempotency_keys')) {
                DB::table('idempotency_keys')->delete();
            }

            Incident::query()->delete();

            if ($assignedUserIds->isNotEmpty()) {
                User::query()
                    ->whereIn('id', $assignedUserIds)
                    ->update([
                        'on_duty' => false,
                        'duty_started_at' => null,
                    ]);
            }
        });

        $this->deleteMedia();

        $this->components->info(sprintf(
            'Deleted %d incidents, %d PCR reports and %d files.',
            $incidentCount,
            $reportCount,
            count($files),
        ));
        $this->components->info('Reset '.$affectedResponders.' responder(s) to available. Users, hospitals, advisories and settings were kept.');

        return self::SUCCESS;
    }

    private function mediaFiles(): array
    {
        $disk = Storage::disk('local');
        $files = [];

        foreach (self::MEDIA_DIRECTORIES as $directory) {
            if ($disk->directoryExists($directory)) {
                $files = [...$files, ...$disk->allFiles($directory)];
            }
        }

        foreach (['public'] as $diskName) {
            $disk = Storage::disk($diskName);

            foreach (self::MEDIA_DIRECTORIES as $directory) {
                if ($disk->directoryExists($directory)) {
                    $files = [...$files, ...$disk->allFiles($directory)];
                }
            }
        }

        return array_values(array_unique($files));
    }

    private function deleteMedia(): void
    {
        foreach (['local', 'public'] as $diskName) {
            $disk = Storage::disk($diskName);

            foreach (self::MEDIA_DIRECTORIES as $directory) {
                if ($disk->directoryExists($directory)) {
                    $disk->deleteDirectory($directory);
                }
            }
        }
    }
}
