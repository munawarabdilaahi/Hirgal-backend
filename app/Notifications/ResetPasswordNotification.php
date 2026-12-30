<?php

namespace App\Notifications;

use App\Models\User;
use DateTimeInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\DB;

class ResetPasswordNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public const QUEUE = 'password-reset';

    public function __construct(
        public readonly string $token,
        public readonly string $email,
        private readonly DateTimeInterface $expiresAt,
    ) {
        $this->onQueue(self::QUEUE)->afterCommit();
    }

    public function retryUntil(): DateTimeInterface
    {
        return $this->expiresAt;
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [15, 60, 180, 600];
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        return $notifiable instanceof User
            && $notifiable->email === $this->email
            && now()->lessThan($this->expiresAt)
            && DB::table('password_reset_tokens')->where('email', $this->email)
                ->where('token', hash('sha256', $this->token))->exists();
    }

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $resetUrl = route('password.reset', ['token' => $this->token, 'email' => $this->email]);

        return (new MailMessage)
            ->subject('Reset Your Hirgal Password')
            ->line('You are receiving this email because we received a password reset request for your account.')
            ->action('Reset Password', $resetUrl)
            ->line('This password reset token will expire in 60 minutes.')
            ->line('If you did not request a password reset, no further action is required.');
    }
}
