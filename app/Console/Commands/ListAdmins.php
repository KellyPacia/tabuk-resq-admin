<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class ListAdmins extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'admin:list';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'List administrator accounts and their approval status';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $admins = User::query()
            ->where('role', 'admin')
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'admin_status', 'approved_at', 'created_at', 'is_active']);

        if ($admins->isEmpty()) {
            $this->info(__('No administrator accounts exist yet.'));

            return self::SUCCESS;
        }

        $this->table(
            ['ID', 'Name', 'Email', 'Approval', 'Approved at', 'Active'],
            $admins->map(fn (User $user): array => [
                $user->id,
                $user->name,
                $user->email,
                $this->status($user),
                $user->approved_at?->toDateTimeString() ?? '—',
                $user->is_active ? 'yes' : 'no',
            ])->all(),
        );

        return self::SUCCESS;
    }

    /**
     * Human readable approval state, decided by the approval timestamp.
     */
    private function status(User $user): string
    {
        if ($user->approved_at !== null) {
            return User::ADMIN_STATUS_APPROVED;
        }

        return $user->admin_status === User::ADMIN_STATUS_REJECTED
            ? User::ADMIN_STATUS_REJECTED
            : User::ADMIN_STATUS_PENDING;
    }
}
