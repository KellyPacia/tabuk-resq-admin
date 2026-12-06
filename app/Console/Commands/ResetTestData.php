<?php

namespace App\Console\Commands;

use App\Models\Incident;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Wipes the test incidents, citizens and responders collected while the system
 * was being built, so the operations centre can start with real data. Admin
 * accounts, hospitals, advisories and settings are never touched.
 */
class ResetTestData extends Command
{
    protected $signature = 'app:reset-test-data
                            {--dry-run : Show what would be deleted without deleting anything}
                            {--force : Allow the command to run when APP_ENV is production}';

    protected $description = 'Delete test incidents, citizens and responders before real use';

    /**
     * Uploaded media that belongs to incidents.
     *
     * @var list<string>
     */
    private const MEDIA_DIRECTORIES = ['incident-photos', 'incident-voice'];

    /**
     * Tables whose rows are cleared, in the order they are reset afterwards.
     *
     * @var list<string>
     */
    private const CLEARED_TABLES = [
        'pcr_patient_injuries',
        'pcr_patient_interventions',
        'pcr_vital_signs',
        'pcr_patients',
        'pcr_crew',
        'pcr_reports',
        'incident_status_histories',
        'responder_locations',
        'incidents',
        'device_tokens',
        'personal_access_tokens',
        'users',
    ];

    public function handle(): int
    {
        if ($this->getLaravel()->environment('production') && ! $this->option('force')) {
            $this->components->error('APP_ENV is production. Re-run with --force if you really mean to delete this data.');

            return self::FAILURE;
        }

        $admins = User::query()
            ->where('role', 'admin')
            ->orderBy('id')
            ->get(['id', 'name', 'email']);

        if ($admins->isEmpty()) {
            $this->components->error('No admin account exists, so this would leave nobody in charge. Create an admin first.');

            return self::FAILURE;
        }

        $users = User::query()->where('role', '!=', 'admin')->count();
        $incidents = Incident::query()->count();
        $reports = Schema::hasTable('pcr_reports') ? DB::table('pcr_reports')->count() : 0;
        $files = $this->mediaFiles();

        $this->components->info('Test data reset preview');
        $this->table(
            ['Kept admin account', 'Email'],
            $admins->map(fn (User $admin): array => [$admin->name, $admin->email])->all(),
        );
        $this->table(
            ['Deleted', 'Count'],
            [
                ['Users (citizens and responders)', $users],
                ['Incidents', $incidents],
                ['PCR reports', $reports],
                ['Uploaded photos and voice files', count($files)],
                ['Hospitals, advisories, settings', 'kept'],
            ],
        );

        if ($this->option('dry-run')) {
            $this->components->info('Dry run: nothing was deleted.');

            return self::SUCCESS;
        }

        if (! $this->input->isInteractive()) {
            $this->components->error('This command needs an interactive terminal so you can type RESET.');

            return self::FAILURE;
        }

        if ($this->ask('Type RESET to delete this data') !== 'RESET') {
            $this->components->warn('Aborted. Nothing was deleted.');

            return self::FAILURE;
        }

        $userId = $admins->first()->id;

        DB::transaction(function () use ($userId): void {
            $this->deleteIncidents($userId);
            $this->deleteNonAdminUsers();
            $this->deleteMedia();
        });

        $this->resetAutoIncrements();

        $this->components->info(sprintf(
            'Removed %d users, %d incidents and %d files.',
            $users,
            $incidents,
            count($files),
        ));
        $this->components->info('Kept '.$admins->count().' admin account(s), hospitals, advisories and settings.');

        return self::SUCCESS;
    }

    /**
     * Remove incidents and everything that hangs off them.
     */
    private function deleteIncidents(?int $adminId): void
    {
        $incidentIds = DB::table('incidents')->pluck('id');
        $reportIds = DB::table('pcr_reports')->whereIn('incident_id', $incidentIds)->pluck('id');
        $patientIds = DB::table('pcr_patients')->whereIn('pcr_report_id', $reportIds)->pluck('id');

        foreach (['pcr_patient_injuries', 'pcr_patient_interventions', 'pcr_vital_signs'] as $table) {
            if (Schema::hasTable($table)) {
                DB::table($table)->whereIn('pcr_patient_id', $patientIds)->delete();
            }
        }

        if (Schema::hasTable('pcr_crew')) {
            DB::table('pcr_crew')->whereIn('pcr_report_id', $reportIds)->delete();
        }

        DB::table('pcr_patients')->whereIn('pcr_report_id', $reportIds)->delete();
        DB::table('pcr_reports')->whereIn('incident_id', $incidentIds)->delete();

        if (Schema::hasTable('incident_status_histories')) {
            DB::table('incident_status_histories')->whereIn('incident_id', $incidentIds)->delete();
        }

        if (Schema::hasTable('responder_locations')) {
            DB::table('responder_locations')->whereIn('incident_id', $incidentIds)->delete();
        }

        if (Schema::hasTable('notifications')) {
            DB::table('notifications')->delete();
        }

        // Advisories must survive the reset, so hand any owned by a departing
        // user to the admin instead of letting the foreign key cascade.
        if ($adminId !== null && Schema::hasTable('advisories') && Schema::hasColumn('advisories', 'created_by')) {
            DB::table('advisories')
                ->whereIn('created_by', User::query()->where('role', '!=', 'admin')->pluck('id'))
                ->update(['created_by' => $adminId]);
        }

        DB::table('incidents')->whereIn('id', $incidentIds)->delete();
    }

    /**
     * Remove the citizen and responder accounts with their tokens.
     */
    private function deleteNonAdminUsers(): void
    {
        $userIds = User::query()->where('role', '!=', 'admin')->pluck('id');

        if (Schema::hasTable('device_tokens')) {
            DB::table('device_tokens')->whereIn('user_id', $userIds)->delete();
        }

        if (Schema::hasTable('personal_access_tokens')) {
            DB::table('personal_access_tokens')->whereIn('tokenable_id', $userIds)->delete();
        }

        DB::table('users')->whereIn('id', $userIds)->delete();
    }

    /**
     * Delete the incident photos and voice recordings on the private disk.
     */
    private function deleteMedia(): void
    {
        $disk = Storage::disk('local');

        foreach (self::MEDIA_DIRECTORIES as $directory) {
            if ($disk->directoryExists($directory)) {
                $disk->deleteDirectory($directory);
            }
        }
    }

    /**
     * @return list<string>
     */
    private function mediaFiles(): array
    {
        $disk = Storage::disk('local');
        $files = [];

        foreach (self::MEDIA_DIRECTORIES as $directory) {
            if ($disk->directoryExists($directory)) {
                $files = [...$files, ...$disk->allFiles($directory)];
            }
        }

        return array_values($files);
    }

    /**
     * Start ids at 1 again so the real data begins at RQ-2026-0001.
     */
    private function resetAutoIncrements(): void
    {
        $tables = array_values(array_filter(
            self::CLEARED_TABLES,
            fn (string $table): bool => Schema::hasTable($table),
        ));

        if (DB::getDriverName() === 'sqlite') {
            if (Schema::hasTable('sqlite_sequence')) {
                DB::table('sqlite_sequence')->whereIn('name', $tables)->delete();
            }

            return;
        }

        foreach ($tables as $table) {
            DB::statement(sprintf('ALTER TABLE `%s` AUTO_INCREMENT = 1', $table));
        }
    }
}
