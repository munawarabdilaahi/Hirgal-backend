import { useInfiniteQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { CalendarDays, Flag, GripVertical, MoveRight, TriangleAlert } from 'lucide-react';
import { useRef, useState } from 'react';
import { toast } from 'sonner';
import { LoadingState } from '@/components/feedback/LoadingState';
import { Avatar, AvatarFallback, AvatarGroup, AvatarImage } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { WorkStatusBadge } from '@/components/ui/work-status-badge';
import { getSafeErrorMessage } from '@/features/auth/auth-validation';
import { cn, getInitials } from '@/lib/utils';
import { apiClient } from '@/services/api/apiClient';
import type { ApiPaginatedResponse } from '@/services/api/contracts';
import { invalidateTaskData } from './task-queries';
import type { QueryParams } from './TaskAgenda';
import type { Task } from './TasksRoute';

type Status = Task['status'];
type OpenTask = (uuid: string, trigger: HTMLButtonElement) => void;

const priorityColors: Record<string, string> = {
  urgent: 'text-destructive',
  high: 'text-amber-700 dark:text-amber-300',
  medium: 'text-blue-700 dark:text-blue-300',
};

interface TaskBoardProps {
  actorId?: number | undefined;
  params: QueryParams;
  statuses: Record<Status, string>;
  today: string;
  onOpenTask: OpenTask;
}

export function TaskBoard({ actorId, params, statuses, today, onOpenTask }: TaskBoardProps) {
  const queryClient = useQueryClient();
  const board = useRef<HTMLDivElement>(null);
  const [dragged, setDragged] = useState<Task | null>(null);
  const [destination, setDestination] = useState<Status | null>(null);

  const movement = useMutation({
    mutationFn: ({ task, status }: { task: Task; status: Status; restoreFocus: boolean }) =>
      apiClient.put(`/tasks/${task.uuid}`, { status }),
    onSuccess: async (_, { task, status, restoreFocus }) => {
      await invalidateTaskData(queryClient);
      toast.success(`Moved ${task.title} to ${statuses[status]}.`);
      if (restoreFocus) {
        requestAnimationFrame(() => {
          if (!board.current) return;
          const card = document.getElementById(`board-task-${task.uuid}`);
          (card ?? board.current).focus();
        });
      }
    },
    onError: (error) => toast.error(getSafeErrorMessage(error)),
  });

  function move(task: Task, status: Status, restoreFocus = false) {
    if (movement.isPending || task.can_update !== true || task.status === status) return;
    movement.mutate({ task, status, restoreFocus });
  }

  function clearDrag() {
    setDragged(null);
    setDestination(null);
  }

  const columns = Object.entries(statuses) as [Status, string][];
  return (
    <div ref={board} tabIndex={-1} role="region" aria-label="Task board" aria-busy={movement.isPending}
      className="grid grid-cols-[repeat(6,minmax(13rem,1fr))] gap-3 overflow-x-auto pb-2">
      {columns.map(([status, label]) => {
        const acceptsDrop = Boolean(dragged?.can_update && dragged.status !== status && !movement.isPending);
        return (
          <section key={status} aria-label={label} className={cn(
            'min-h-44 rounded-xl border bg-card p-3 shadow-card',
            acceptsDrop && 'border-dashed',
            destination === status && acceptsDrop && 'border-primary bg-accent ring-1 ring-primary ring-inset',
          )}
            onDragOver={(event) => {
              if (!acceptsDrop) return;
              event.preventDefault();
              event.dataTransfer.dropEffect = 'move';
              setDestination(status);
            }}
            onDragLeave={(event) => {
              if (!(event.relatedTarget instanceof Node && event.currentTarget.contains(event.relatedTarget))) {
                setDestination((current) => current === status ? null : current);
              }
            }}
            onDrop={(event) => {
              if (!acceptsDrop || !dragged) return;
              event.preventDefault();
              clearDrag();
              move(dragged, status);
            }}>
            <BoardColumn actorId={actorId} draggedId={dragged?.uuid} moving={movement.isPending} params={params} status={status}
              statuses={statuses} today={today} onDragEnd={clearDrag} onDragStart={setDragged} onOpenTask={onOpenTask}
              onMove={(task, target) => move(task, target, true)} />
          </section>
        );
      })}
    </div>
  );
}

interface BoardColumnProps extends TaskBoardProps {
  status: Status;
  draggedId: string | undefined;
  moving: boolean;
  onDragStart: (task: Task) => void;
  onDragEnd: () => void;
  onMove: (task: Task, status: Status) => void;
}

function BoardColumn({ actorId, params, status, statuses, draggedId, ...cardProps }: BoardColumnProps) {
  const filteredOut = Boolean(params.status && params.status !== status);
  const query = useInfiniteQuery({
    queryKey: ['tasks', 'board', actorId, params, status],
    queryFn: async ({ pageParam, signal }) => (await apiClient.get<ApiPaginatedResponse<Task>>('/tasks', {
      params: { ...params, status, page: pageParam, per_page: 50, with_move_permissions: 1 }, signal,
    })).data,
    initialPageParam: 1,
    getNextPageParam: ({ meta }) => meta.current_page < meta.last_page ? meta.current_page + 1 : undefined,
    enabled: !filteredOut,
  });
  const tasks = query.data?.pages.flatMap((page) => page.data) ?? [];
  const total = query.data?.pages.at(-1)?.meta.total;

  return (
    <>
      <div className="mb-3 flex items-center justify-between gap-2">
        <h2><WorkStatusBadge status={status} label={statuses[status]} /></h2>
        {total !== undefined && <Badge variant="secondary" className="tabular-nums">{total}</Badge>}
      </div>
      {filteredOut ? <p className="rounded-lg border border-dashed p-3 text-xs text-muted-foreground">Hidden by the status filter</p> :
        query.isPending ? <LoadingState label={`Loading ${statuses[status]} tasks`} layout="list" rows={2} /> :
        query.isError && tasks.length === 0 ? (
          <div className="space-y-2 text-xs text-destructive" role="alert">
            <p>{getSafeErrorMessage(query.error)}</p>
            <Button size="sm" variant="outline" onClick={() => void query.refetch()}>Try again</Button>
          </div>
        ) : tasks.length === 0 ? <p className="rounded-lg border border-dashed p-3 text-xs text-muted-foreground">No tasks</p> : (
          <>
            <ul className="space-y-2">
              {tasks.map((task) => <BoardCard key={task.uuid} dragging={task.uuid === draggedId} statuses={statuses} task={task} {...cardProps} />)}
            </ul>
            {query.isFetchNextPageError && <p className="mt-2 text-xs text-destructive" role="alert">{getSafeErrorMessage(query.error)}</p>}
            {query.hasNextPage && (
              <Button className="mt-2 w-full" size="sm" variant="outline" disabled={query.isFetchingNextPage} onClick={() => void query.fetchNextPage()}>
                {query.isFetchingNextPage ? 'Loading…' : `Show more (${(total ?? 0) - tasks.length} left)`}
              </Button>
            )}
          </>
        )}
    </>
  );
}

function BoardCard({ task, statuses, today, dragging, moving, onDragStart, onDragEnd, onMove, onOpenTask }:
  Pick<BoardColumnProps, 'statuses' | 'today' | 'moving' | 'onDragStart' | 'onDragEnd' | 'onMove' | 'onOpenTask'> & { task: Task; dragging: boolean }) {
  const canMove = task.can_update === true;
  const dueDate = task.due_date?.slice(0, 10);
  const overdue = Boolean(dueDate && dueDate < today && task.status !== 'done' && task.status !== 'cancelled');
  const DueIcon = overdue ? TriangleAlert : CalendarDays;
  const detailsId = `board-task-details-${task.uuid}`;

  return (
    <li draggable={canMove && !moving}
      className={cn('rounded-lg border bg-background p-1', canMove && 'cursor-grab', dragging && 'opacity-50')}
      onDragStart={(event) => {
        if (!canMove || moving) {
          event.preventDefault();
          return;
        }
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', task.uuid);
        onDragStart(task);
      }}
      onDragEnd={onDragEnd}>
      <div className="flex items-start gap-1">
        {canMove && <GripVertical aria-hidden="true" className="ml-0.5 mt-2 size-3.5 shrink-0 text-muted-foreground" />}
        <Button id={`board-task-${task.uuid}`} aria-describedby={detailsId} aria-haspopup="dialog" variant="ghost"
          className="h-auto min-h-8 min-w-0 flex-1 justify-start px-1.5 text-left whitespace-normal wrap-anywhere"
          onClick={(event) => onOpenTask(task.uuid, event.currentTarget)}>{task.title}</Button>
        {canMove && (
          <DropdownMenu>
            <DropdownMenuTrigger asChild>
              <Button type="button" variant="ghost" size="icon" className="size-8 shrink-0"
                aria-label={`Move ${task.title}`} disabled={moving}>
                <MoveRight aria-hidden="true" className="size-4" />
              </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">
              {(Object.entries(statuses) as [Status, string][]).filter(([value]) => value !== task.status).map(([value, name]) => (
                <DropdownMenuItem key={value} onSelect={() => onMove(task, value)}>{name}</DropdownMenuItem>
              ))}
            </DropdownMenuContent>
          </DropdownMenu>
        )}
      </div>
      <div className="flex flex-wrap items-center justify-between gap-x-2 gap-y-1.5 px-2 pt-1 pb-1.5 text-xs text-muted-foreground" id={detailsId}>
        <span className="flex flex-wrap items-center gap-x-2.5 gap-y-1">
          <span className={cn('inline-flex items-center gap-1 capitalize', priorityColors[task.priority])}>
            <Flag aria-hidden="true" className="size-3" /><span className="sr-only">Priority: </span>{task.priority}
          </span>
          {dueDate && (
            <span className={cn('inline-flex items-center gap-1 whitespace-nowrap tabular-nums', overdue && 'font-medium text-destructive')}>
              <DueIcon aria-hidden="true" className="size-3" /><span className="sr-only">{overdue ? 'Overdue, due ' : 'Due '}</span><time dateTime={dueDate}>{dueDate}</time>
            </span>
          )}
        </span>
        <BoardAssignees assignees={task.assignees} />
      </div>
    </li>
  );
}

function BoardAssignees({ assignees }: { assignees: Task['assignees'] }) {
  if (assignees.length === 0) return <span>Unassigned</span>;
  const names = assignees.map((assignee) => assignee.name).join(', ');
  return (
    <span title={names}>
      <span className="sr-only">Assigned to {names}</span>
      <AvatarGroup aria-hidden="true" className="-space-x-0.5">
        {assignees.slice(0, 3).map((assignee) => (
          <Avatar className="size-6" key={assignee.id}>
            {assignee.avatar_url && <AvatarImage alt="" src={assignee.avatar_url} />}
            <AvatarFallback className="text-[10px]">{getInitials(assignee.name)}</AvatarFallback>
          </Avatar>
        ))}
        {assignees.length > 3 && <Avatar className="size-6"><AvatarFallback className="text-[10px]">+{assignees.length - 3}</AvatarFallback></Avatar>}
      </AvatarGroup>
    </span>
  );
}
