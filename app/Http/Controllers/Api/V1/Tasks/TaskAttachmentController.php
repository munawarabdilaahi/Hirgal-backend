<?php

namespace App\Http\Controllers\Api\V1\Tasks;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\TaskAttachmentResource;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskAttachment;
use App\Policies\ProjectPolicy;
use App\Policies\TaskPolicy;
use App\Services\Task\TaskAttachmentService;
use App\Support\ApiResponse;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TaskAttachmentController extends Controller
{
    private const MAX_KILOBYTES = 10240;

    private const EXTENSIONS = 'pdf,doc,docx,xls,xlsx,ppt,pptx,odt,ods,odp,csv,txt,md,rtf,jpg,jpeg,png,gif,webp,heic,mp3,mp4,mov,zip';

    public function __construct(
        protected TaskAttachmentService $attachments,
    ) {}

    public function index(Request $request, Task $task): JsonResponse
    {
        $this->authorizeTask($request, $task);

        return ApiResponse::success(
            data: TaskAttachmentResource::collection($this->attachments->listForTask($task)),
            message: 'Files retrieved successfully.'
        );
    }

    /**
     * List the files attached to any task in the project.
     */
    public function project(Request $request, Project $project): JsonResponse
    {
        abort_unless(ProjectPolicy::isWithinScope($request->user(), $project), 404);

        Gate::authorize('view', $project);
        Gate::authorize('viewAny', Task::class);

        $files = $this->attachments->listForProject($project);

        return ApiResponse::success(
            data: TaskAttachmentResource::collection($files->items()),
            message: 'Project files retrieved successfully.',
            meta: [
                'current_page' => $files->currentPage(),
                'last_page' => $files->lastPage(),
                'per_page' => $files->perPage(),
                'total' => $files->total(),
            ]
        );
    }

    public function store(Request $request, Task $task): JsonResponse
    {
        $this->authorizeTask($request, $task, 'update');

        $request->validate([
            'file' => [
                'required',
                'file',
                'max:'.self::MAX_KILOBYTES,
                'extensions:'.self::EXTENSIONS,
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (mb_strlen($value->getClientOriginalName()) > 255) {
                        $fail('Shorten the file name to 255 characters or fewer.');
                    }
                },
            ],
        ], [
            'file.max' => 'Choose a file of 10 MB or less.',
            'file.uploaded' => 'The file could not be uploaded. It may be larger than the server allows.',
            'file.extensions' => 'This file type is not allowed. Use a document, spreadsheet, presentation, image, audio, video or ZIP file.',
        ]);

        $attachment = $this->attachments->store($request->user(), $task, $request->file('file'));

        return ApiResponse::success(
            data: new TaskAttachmentResource($attachment->load('uploader:id,name')),
            message: 'File uploaded successfully.',
            status: Response::HTTP_CREATED
        );
    }

    public function download(Request $request, Task $task, TaskAttachment $attachment): StreamedResponse
    {
        $this->authorizeTask($request, $task);

        return $this->attachments->download($attachment);
    }

    public function destroy(Request $request, Task $task, TaskAttachment $attachment): JsonResponse
    {
        $this->authorizeTask($request, $task);
        Gate::authorize('delete', $attachment);

        $this->attachments->delete($request->user(), $task, $attachment);

        return ApiResponse::success(data: null, message: 'File deleted successfully.');
    }

    private function authorizeTask(Request $request, Task $task, string $ability = 'view'): void
    {
        abort_unless(TaskPolicy::isWithinScope($request->user(), $task), 404);
        Gate::authorize($ability, $task);
    }
}
