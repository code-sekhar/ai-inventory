<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CompanyInvitationNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(public string $companyName, public string $token)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public static function hasSafeMailTransport(?string $mailer = null, array $visited = []): bool
    {
        $mailer ??= config('mail.default');
        if (in_array($mailer, $visited, true)) {
            return false;
        }
        $configuration = config('mail.mailers.'.$mailer, []);
        $transport = $configuration['transport'] ?? null;
        if (in_array($transport, ['failover', 'roundrobin'], true)) {
            $children = $configuration['mailers'] ?? [];

            return $children !== [] && collect($children)->every(fn (string $child): bool => self::hasSafeMailTransport($child, [...$visited, $mailer]));
        }

        return $transport !== null && $transport !== 'log';
    }

    public function toMail(object $notifiable): MailMessage
    {
        if (! self::hasSafeMailTransport()) {
            throw new \LogicException('Configure a private mail transport before delivering invitations.');
        }

        return (new MailMessage)->subject('Invitation to join '.$this->companyName)
            ->line('You have been invited to join '.$this->companyName.'.')
            ->line('Sign in or register with the invited email address. This invitation expires in 7 days and can be used once.')
            ->action('Review invitation', route('invitations.show', $this->token));
    }
}
