<?php

namespace App\Http\Controllers\Api\V1\Projects;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Projects\SaveProjectMilestoneRequest;
use App\Http\Resources\Api\V1\ProjectMilestoneResource;
use App\Models\Project;
use App\Models\ProjectMilestone;
use App\Policies\ProjectPolicy;
use App\Services\Project\ProjectMilestoneService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class ProjectMilestoneController extends Controller
{
    public function __construct(
        protected ProjectMilestoneService $milestones,
    ) {}

    /**
     * List the project's milestones by due date with their task progress.
     */
    public function index(Request $request, Project $project): JsonResponse
    {
        abort_unless(ProjectPolicy::isWithinScope($request->user(), $project), 404);

        Gate::authorize('view', $project);

        return ApiResponse::success(
            data: ProjectMilestoneResource::collection($this->milestones->list($request->user(), $project)),
            message: 'Milestones retrieved successfully.'
        );
    }

    public function store(SaveProjectMilestoneRequest $request, Project $project): JsonResponse
    {
        $milestone = $this->milestones->create($request->user(), $project, $request->validated());

        return ApiResponse::success(
            data: new ProjectMilestoneResource($milestone),
            message: 'Milestone created successfully.',
            status: Response::HTTP_CREATED
        );
    }

    public function update(SaveProjectMilestoneRequest $request, Project $project, ProjectMilestone $milestone): JsonResponse
    {
        $milestone = $this->milestones->update($request->user(), $milestone, $request->validated());

        return ApiResponse::success(
            data: new ProjectMilestoneResource($milestone),
            message: 'Milestone updated successfully.'
        );
    }

    /**
     * Delete the milestone; its tasks stay in the project without a milestone.
     */
    public function destroy(Request $request, Project $project, ProjectMilestone $milestone): JsonResponse
    {
        abort_unless(ProjectPolicy::isWithinScope($request->user(), $project), 404);

        Gate::authorize('update', $project);

        $this->milestones->delete($request->user(), $milestone);

        return ApiResponse::success(data: null, message: 'Milestone deleted successfully.');
    }
}
