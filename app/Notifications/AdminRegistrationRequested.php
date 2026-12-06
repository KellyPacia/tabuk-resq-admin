<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AdminRegistrationRequested extends Notification
{
    use Queueable;

    public function __construct(public User $registrant)
    {
        //
    }

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('New admin account awaiting approval'))
            ->line(__(':name (:email) registered for an administrator account.', [
                'name' => $this->registrant->name,
                'email' => $this->registrant->email,
            ]))
            ->line(__('Review the request in Admin approvals before they can sign in.'))
            ->action(__('Open Admin approvals'), $this->approvalsUrl($notifiable));
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'admin_registration_requested',
            'user_id' => $this->registrant->id,
            'name' => $this->registrant->name,
            'email' => $this->registrant->email,
        ];
    }

    /**
     * The approvals page for the notified administrator's current team.
     */
    private function approvalsUrl(object $notifiable): string
    {
        $team = $notifiable instanceof User
            ? ($notifiable->currentTeam ?? $notifiable->personalTeam())
            : null;

        return $team !== null
            ? route('admin-approvals.index', ['current_team' => $team->slug])
            : route('login');
    }
}
