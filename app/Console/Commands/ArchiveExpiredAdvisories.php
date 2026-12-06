<?php

namespace App\Console\Commands;

use App\Models\Advisory;
use Illuminate\Console\Command;

class ArchiveExpiredAdvisories extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'advisories:archive';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Move expired advisories to the archive';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $archived = Advisory::query()->expired()->update(['is_active' => false]);

        $this->info("Archived {$archived} expired advisory(ies).");

        return self::SUCCESS;
    }
}
