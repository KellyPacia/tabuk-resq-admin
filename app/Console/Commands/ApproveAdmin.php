<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Models\UserChangeAudit;
use Illuminate\Console\Command;

class ApproveAdmin extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'admin:approve {email : Email address of the administrator}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Approve an administrator account by email';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $email = mb_strtolower(trim((string) $this->argument('email')));

        $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();

        if ($user === null) {
            $this->error(__('No account was found for :email.', ['email' => $email]));

            return self::FAILURE;
        }

        if ($user->role !== 'admin') {
            $this->error(__(':email belongs to a :role, not an administrator.', [
                'email' => $user->email,
                'role' => $user->role,
            ]));

            return self::FAILURE;
        }

        if ($user->approved_at !== null) {
            $this->info(__(':email is already approved.', ['email' => $user->email]));

            return self::SUCCESS;
        }

        $previousStatus = $user->admin_status;

        $user->forceFill([
            'admin_status' => User::ADMIN_STATUS_APPROVED,
            'approved_by' => null,
            'approved_at' => now(),
            'rejected_reason' => null,
            'is_active' => true,
        ])->save();

        UserChangeAudit::create([
            'actor_id' => null,
            'target_id' => $user->id,
            'action' => 'admin_approved',
            'from_value' => $previousStatus,
            'to_value' => User::ADMIN_STATUS_APPROVED,
            'source' => 'console',
        ]);

        $this->info(__(':email is now an approved administrator.', ['email' => $user->email]));

        return self::SUCCESS;
    }
}
