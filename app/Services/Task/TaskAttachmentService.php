<?php

namespace App\Services\Task;

use App\Models\Project;
use App\Models\Task;
use App\Models\TaskAttachment;
use App\Models\User;
use App\Services\Audit\ActivityLogger;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class TaskAttachmentService
{
    /** Private disk: files are only reachable through the authorized download route. */
    private const DISK = 'local';

    public function __construct(
        protected ActivityLogger $activity,
    ) {}

    /**
     * @return Collection<int, TaskAttachment>
     */
    public function listForTask(Task $task): Collection
    {
        return $task->attachments()->with(['uploader:id,name', 'task.project'])->latest('id')->get();
    }

    /**
     * List the files of every task that still exists in the project.
     */
    public function listForProject(Project $project): LengthAwarePaginator
    {
        return TaskAttachment::query()
            ->with(['uploader:id,name', 'task.project'])
            ->whereHas('task', fn ($task) => $task->where('project_id', $project->id))
            ->latest('id')
            ->paginate(25);
    }

    public function store(User $actor, Task $task, UploadedFile $file): TaskAttachment
    {
        $path = null;

        try {
            return DB::transaction(function () use ($actor, $task, $file, &$path): TaskAttachment {
                Task::query()->whereKey($task->id)->lockForUpdate()->firstOrFail();
                $recent = $task->attachments()
                    ->where('user_id', $actor->id)
                    ->where('file_name', $file->getClientOriginalName())
                    ->where('file_size', $file->getSize())
                    ->where('created_at', '>=', now()->subMinute())
                    ->latest('id')->get();

                $digest = null;
                foreach ($recent as $existing) {
                    $stored = Storage::disk(self::DISK)->path($existing->file_path);
                    if ($existing->file_name !== $file->getClientOriginalName() || ! is_file($stored)) {
                        continue;
                    }
                    $digest ??= hash_file('sha256', $file->getPathname());
                    if ($digest !== false && $digest === hash_file('sha256', $stored)) {
                        return $existing;
                    }
                }

                $path = $file->store("task-attachments/{$task->uuid}", self::DISK);
                abort_if($path === false, 500, 'Could not store this file.');
                $attachment = $task->attachments()->create([
                    'user_id' => $actor->id,
                    'file_name' => $file->getClientOriginalName(),
                    'file_path' => $path,
                    'mime_type' => substr($file->getMimeType() ?? 'application/octet-stream', 0, 100),
                    'file_size' => $file->getSize(),
                ]);
                $this->record($actor, $task, 'task.file_added', $attachment, "Added file \"{$attachment->file_name}\" to \"{$task->title}\".");

                return $attachment;
            });
        } catch (Throwable $exception) {
            if (is_string($path)) {
                Storage::disk(self::DISK)->delete($path);
            }

            throw $exception;
        }
    }

    public function download(TaskAttachment $attachment): StreamedResponse
    {
        $disk = Storage::disk(self::DISK);
        abort_unless($disk->exists($attachment->file_path), 404, 'This file is no longer available.');

        return $disk->download($attachment->file_path, $attachment->file_name, [
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function delete(User $actor, Task $task, TaskAttachment $attachment): void
    {
        DB::transaction(function () use ($actor, $task, $attachment): void {
            $attachment->delete();
            $this->record($actor, $task, 'task.file_removed', $attachment, "Removed file \"{$attachment->file_name}\" from \"{$task->title}\".");
        });

        Storage::disk(self::DISK)->delete($attachment->file_path);
    }

    private function record(User $actor, Task $task, string $action, TaskAttachment $attachment, string $description): void
    {
        if ($task->project !== null) {
            $this->activity->recordForProject($task->project, $action, $attachment, $description, $actor);
        }
    }
}
