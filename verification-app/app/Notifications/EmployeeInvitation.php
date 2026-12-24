<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The invitation email. It holds only a sign-up link: never any patient information.
 */
class EmployeeInvitation extends Notification
{
    public function __construct(public readonly string $token) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $url = route('invitation.show', ['token' => $this->token, 'email' => $notifiable->email]);
        $hours = (int) round(config('auth.passwords.invitations.expire') / 60);

        return (new MailMessage)
            ->subject(__('You’re invited to Lumora Verification'))
            ->greeting(__('Hello :name,', ['name' => $notifiable->name]))
            ->line(__('An admin at Lumora Healthcare has created an account for you on Lumora Verification, the insurance verification system.'))
            ->action(__('Choose your password'), $url)
            ->line(__('This link expires in :hours hours. After choosing a password you will set up an authenticator app on your phone, which every sign-in needs.', ['hours' => $hours]))
            ->line(__('If you weren’t expecting this email, you can ignore it.'));
    }
}
