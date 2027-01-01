import { useState, type FormEvent } from 'react';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { Check, Pencil, Plus, RotateCcw, Trash2 } from 'lucide-react';
import { Link } from 'react-router-dom';
import { toast } from 'sonner';
import { EmptyState } from '@/components/feedback/EmptyState';
import { ErrorState } from '@/components/feedback/ErrorState';
import { LoadingState } from '@/components/feedback/LoadingState';
import { ActionConfirmation } from '@/components/ui/action-confirmation';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import { FormDialog, FormDialogActions } from '@/components/ui/form-dialog';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { getApiValidationErrors, getSafeErrorMessage } from '@/features/auth/auth-validation';
import { invalidateTaskData } from '@/features/tasks/task-queries';
import { formatCalendarDate } from '@/lib/calendar-date';
import { cn } from '@/lib/utils';
import type { ApiMilestone, SaveMilestoneRequest } from '@/services/api/contracts';
import { projectApi } from '@/services/api/projectApi';
import { ProjectProgress } from './ProjectProgress';
import { useProjectMilestones } from './project-queries';

export function ProjectMilestones({ projectUuid, canManage, today }: { projectUuid: string; canManage: boolean; today: string }) {
  const queryClient = useQueryClient();
  const milestones = useProjectMilestones(projectUuid);
  const [editing, setEditing] = useState<ApiMilestone | 'new' | null>(null);
  const [deleting, setDeleting] = useState<ApiMilestone | null>(null);
  const save = useMutation({
    mutationFn: ({ uuid, request }: { uuid?: string; request: SaveMilestoneRequest }) => projectApi.saveMilestone(projectUuid, request, uuid),
    onSuccess: () => invalidateTaskData(queryClient),
  });
  const remove = useMutation({
    mutationFn: (uuid: string) => projectApi.deleteMilestone(projectUuid, uuid),
    onSuccess: async () => {
      setDeleting(null);
      toast.success('Milestone deleted.');
      await invalidateTaskData(queryClient);
    },
  });

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const fields = new FormData(event.currentTarget);
    save.mutate({
      ...(editing && editing !== 'new' ? { uuid: editing.uuid } : {}),
      request: {
        title: String(fields.get('title')).trim(),
        description: String(fields.get('description')).trim() || null,
        due_date: String(fields.get('due_date')),
      },
    }, {
      onSuccess: () => {
        toast.success(editing === 'new' ? 'Milestone added.' : 'Milestone updated.');
        setEditing(null);
      },
    });
  }

  function toggleCompleted(milestone: ApiMilestone) {
    const completed = milestone.completed_at === null;
    save.mutate({ uuid: milestone.uuid, request: { completed } }, {
      onSuccess: () => toast.success(completed ? 'Milestone completed.' : 'Milestone reopened.'),
      onError: (error) => toast.error(getSafeErrorMessage(error)),
    });
  }

  if (milestones.isPending) return <LoadingState label="Loading milestones" layout="list" />;
  if (milestones.isError) return <ErrorState title="Milestones could not be loaded" description={getSafeErrorMessage(milestones.error)} onRetry={() => void milestones.refetch()} />;

  const items = milestones.data;
  const firstUpcoming = items.findIndex((milestone) => milestone.due_date >= today);
  const todayIndex = firstUpcoming === -1 ? items.length : firstUpcoming;
  const todayMarker = (
    <li className="relative pb-6 text-xs font-semibold text-primary last:pb-0" key="today">
      <span aria-hidden="true" className="absolute top-1.5 -left-[1.8125rem] h-0.5 w-2.5 bg-primary" />
      Today, {formatCalendarDate(today)}
    </li>
  );
  const current = editing === 'new' ? null : editing;

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h2 className="text-lg font-semibold">Milestones</h2>
        {canManage && <Button onClick={() => { save.reset(); setEditing('new'); }}><Plus aria-hidden="true" className="size-4" />Add milestone</Button>}
      </div>
      {items.length === 0 ? (
        <EmptyState title="No milestones yet" description={canManage ? 'Add the key dates for this project, then link tasks to them.' : 'Key dates for this project will appear here.'} />
      ) : (
        <ol aria-label="Milestone timeline" className="ml-2 border-l-2 pl-6">
          {items.map((milestone, index) => {
            const completed = milestone.completed_at !== null;
            const overdue = !completed && milestone.due_date < today;
            const linked = milestone.progress ? milestone.progress.done + milestone.progress.open : 0;
            return [
              index === todayIndex && todayMarker,
              <li className="relative pb-6 last:pb-0" key={milestone.uuid}>
                <span aria-hidden="true" className={cn('absolute top-5 -left-[2.0625rem] grid size-4 place-items-center rounded-full border-2 bg-background',
                  completed ? 'border-emerald-600 bg-emerald-600 text-white' : overdue ? 'border-destructive' : 'border-primary')}>
                  {completed && <Check className="size-3" />}
                </span>
                <div className="rounded-xl border bg-card p-4 shadow-card">
                  <div className="flex flex-wrap items-start justify-between gap-3">
                    <div className="min-w-0 space-y-1">
                      <h3 className="font-semibold wrap-anywhere">{milestone.title}</h3>
                      <p className={cn('text-sm', overdue ? 'font-medium text-destructive' : 'text-muted-foreground')}>
                        <time dateTime={milestone.due_date}>{formatCalendarDate(milestone.due_date)}</time>
                        {completed ? ' · Completed' : overdue ? ' · Overdue' : ''}
                      </p>
                    </div>
                    {canManage && (
                      <div className="flex flex-wrap gap-1">
                        <Button aria-label={`${completed ? 'Reopen' : 'Complete'} ${milestone.title}`} disabled={save.isPending} onClick={() => toggleCompleted(milestone)} size="sm" variant="outline">
                          {completed ? <RotateCcw aria-hidden="true" className="size-4" /> : <Check aria-hidden="true" className="size-4" />}
                          {completed ? 'Reopen' : 'Complete'}
                        </Button>
                        <Button aria-label={`Edit ${milestone.title}`} className="size-9" onClick={() => { save.reset(); setEditing(milestone); }} size="icon" variant="ghost"><Pencil aria-hidden="true" className="size-4" /></Button>
                        <Button aria-label={`Delete ${milestone.title}`} className="size-9" onClick={() => { remove.reset(); setDeleting(milestone); }} size="icon" variant="ghost"><Trash2 aria-hidden="true" className="size-4" /></Button>
                      </div>
                    )}
                  </div>
                  {milestone.description && <p className="mt-2 text-sm leading-6 whitespace-pre-wrap text-muted-foreground wrap-anywhere">{milestone.description}</p>}
                  {milestone.progress && (linked > 0 ? (
                    <div className="mt-3 space-y-2">
                      <ProjectProgress label={`${milestone.title} progress`} progress={milestone.progress} />
                      <Link className="inline-block text-sm text-primary hover:underline" to={`?tab=tasks&milestone=${milestone.uuid}`}>View linked tasks</Link>
                    </div>
                  ) : <p className="mt-3 text-xs text-muted-foreground">No linked tasks. Choose this milestone when you add or edit a task.</p>)}
                </div>
              </li>,
            ];
          })}
          {todayIndex === items.length && todayMarker}
        </ol>
      )}
      {editing && (
        <FormDialog title={current ? 'Edit milestone' : 'Add milestone'} description="Set the name and date of this milestone." pending={save.isPending} onClose={() => setEditing(null)}>
          <form className="grid gap-4" onSubmit={submit}>
            <Input autoComplete="off" defaultValue={current?.title} label="Milestone name" maxLength={255} name="title" required />
            <div className="grid gap-2 text-sm font-medium">
              <label htmlFor="milestone-due-date">Date</label>
              <DateField aria-label="Date" defaultValue={current?.due_date} id="milestone-due-date" name="due_date" required />
            </div>
            <label className="grid gap-2 text-sm font-medium">Description (optional)
              <Textarea defaultValue={current?.description ?? ''} maxLength={2000} name="description" rows={3} />
            </label>
            {save.isError && <p className="text-sm text-destructive" role="alert">{Object.values(getApiValidationErrors(save.error)).join(' ') || getSafeErrorMessage(save.error)}</p>}
            <FormDialogActions pending={save.isPending} submitLabel={current ? 'Save changes' : 'Add milestone'} />
          </form>
        </FormDialog>
      )}
      {deleting && (
        <ActionConfirmation title={`Delete ${deleting.title}?`} description="Its tasks stay in the project without a milestone." action="Delete milestone" cancelLabel="Keep milestone"
          pending={remove.isPending} error={remove.isError ? getSafeErrorMessage(remove.error) : null}
          onCancel={() => setDeleting(null)} onConfirm={() => remove.mutate(deleting.uuid)} />
      )}
    </div>
  );
}
