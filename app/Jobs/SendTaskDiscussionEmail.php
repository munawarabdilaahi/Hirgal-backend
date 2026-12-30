<?php

namespace App\Jobs;

use App\Enums\AccountStatus;
use App\Models\TaskComment;
use App\Models\User;
use App\Policies\TaskPolicy;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class SendTaskDiscussionEmail implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array{from: string, to: list<string>, subject: string, text: string}  $message
     */
    public function __construct(
        public readonly int $commentId,
        public readonly int $recipientId,
        private readonly array $message,
        private readonly DateTimeInterface $expiresAt,
    ) {}

    public function retryUntil(): DateTimeInterface
    {
        return $this->expiresAt;
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [15, 60, 180, 600, 1800];
    }

    public function handle(): void
    {
        if (now()->greaterThanOrEqualTo($this->expiresAt)) {
            $this->fail(new RuntimeException('Discussion email retry window expired.'));

            return;
        }

        $task = TaskComment::find($this->commentId)?->task;
        $recipient = User::find($this->recipientId);

        if (! $task || ! $recipient || $recipient->account_status !== AccountStatus::Active
            || $recipient->email !== $this->message['to'][0]
            || ! $recipient->wantsTaskDiscussionEmail()
            || ! TaskPolicy::isWithinScope($recipient, $task)
            || Gate::forUser($recipient)->denies('view', $task)) {
            return;
        }

        $key = config('services.resend.key');
        if (! is_string($key) || $key === '') {
            $this->fail(new RuntimeException('Resend sending key is missing.'));

            return;
        }

        $response = Http::withToken($key)->acceptJson()->connectTimeout(5)->timeout(10)
            ->withHeaders(['Idempotency-Key' => "hirgal-discussion/{$this->commentId}/{$this->recipientId}"])
            ->post('https://api.resend.com/emails', $this->message);

        if ($response->successful()) {
            return;
        }

        $failure = new RuntimeException("Resend rejected discussion email (HTTP {$response->status()}).");
        if ($response->serverError() || in_array($response->status(), [408, 429], true)
            || ($response->status() === 409 && $response->json('name') === 'concurrent_idempotent_requests')) {
            throw $failure;
        }

        $this->fail($failure);
    }
}
