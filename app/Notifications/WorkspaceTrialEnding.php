<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class WorkspaceTrialEnding extends Notification
{
    public function __construct(private readonly string $endsAt) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array{event: string, title: string, message: string} */
    public function toArray(object $notifiable): array
    {
        return [
            'event' => 'workspace_trial_ending',
            'title' => 'Your Business trial is ending',
            'message' => "Your workspace will become read-only on {$this->endsAt}.",
        ];
    }
}
