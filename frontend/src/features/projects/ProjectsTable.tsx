import { useQueries } from '@tanstack/react-query';
import { CalendarDays, Ellipsis, FolderKanban, UsersRound } from 'lucide-react';
import { Link } from 'react-router-dom';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { StatusBadge } from '@/components/ui/status-badge';
import { TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { hasGlobalRole, hasPermission } from '@/features/auth/permissions';
import { isCalendarDate } from '@/lib/calendar-date';
import { apiClient } from '@/services/api/apiClient';
import type { ApiPaginatedResponse, ApiProject, ApiUser } from '@/services/api/contracts';

const dateFormat = new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeZone: 'UTC' });
const capitalize = (value: string) => value.charAt(0).toUpperCase() + value.slice(1);

export function ProjectsTable({ projects, user }: { projects: ApiProject[]; user: ApiUser | null }) {
  return (
    <div aria-label="Project results" className="overflow-x-auto" role="region" tabIndex={0}>
      <table className="w-full min-w-[53rem] text-sm">
        <caption className="sr-only">Projects matching the current filters</caption>
        <TableHeader className="bg-muted/60">
          <TableRow>
            <TableHead>Project Name</TableHead>
            <TableHead>Status</TableHead>
            <TableHead>Priority</TableHead>
            <TableHead>Progress</TableHead>
            <TableHead className="whitespace-nowrap">Due Date</TableHead>
            <TableHead>Members</TableHead>
            <TableHead className="text-right">Actions</TableHead>
          </TableRow>
        </TableHeader>
        <TableBody>
          {projects.map((project) => <ProjectRow key={project.uuid} project={project} user={user} />)}
        </TableBody>
      </table>
    </div>
  );
}

function ProjectRow({ project, user }: { project: ApiProject; user: ApiUser | null }) {
  const status = project.status === 'completed' ? 'complete' : project.status === 'active' ? 'active'
    : project.status === 'paused' || project.status === 'archived' ? 'blocked' : 'planned';
  const priority = project.priority === 'urgent' ? 'destructive' : project.priority === 'high' ? 'warning' : 'secondary';
  const canEdit = hasPermission(user, 'projects.update')
    && (hasGlobalRole(user, 'system-admin') || (user !== null && project.owner?.id === user.id));
  const dueDate = project.due_date?.slice(0, 10);
  const route = `/projects/${project.uuid}`;

  return (
    <TableRow>
      <TableCell className="min-w-52 max-w-72">
        <div className="flex items-center gap-3">
          <span className="grid size-9 shrink-0 place-items-center rounded-lg bg-accent text-accent-foreground">
            <FolderKanban aria-hidden="true" className="size-4" />
          </span>
          <div className="min-w-0">
            <Link className="block break-words font-semibold hover:text-primary hover:underline" to={route}>{project.name}</Link>
            {project.description ? <p className="truncate text-muted-foreground" title={project.description}>{project.description}</p> : null}
            {project.owner?.name ? <p className="truncate text-muted-foreground">Owner: {project.owner.name}</p> : null}
          </div>
        </div>
      </TableCell>
      <TableCell><StatusBadge label={capitalize(project.status)} status={status} /></TableCell>
      <TableCell><Badge variant={priority}>{capitalize(project.priority)}</Badge></TableCell>
      <TableCell><ProjectProgress uuid={project.uuid} name={project.name} user={user} /></TableCell>
      <TableCell className="whitespace-nowrap">
        {dueDate && isCalendarDate(dueDate) ? (
          <time className="inline-flex items-center gap-2" dateTime={dueDate}>
            <CalendarDays aria-hidden="true" className="size-4 text-muted-foreground" />
            {dateFormat.format(new Date(`${dueDate}T00:00:00Z`))}
          </time>
        ) : <span className="text-xs text-muted-foreground">Not set</span>}
      </TableCell>
      <TableCell>
        <span className="inline-flex items-center gap-2 tabular-nums">
          <UsersRound aria-hidden="true" className="size-4 text-muted-foreground" />
          {project.members_count ?? '—'}
        </span>
      </TableCell>
      <TableCell className="text-right">
        <DropdownMenu>
          <DropdownMenuTrigger asChild>
            <Button aria-label={`Actions for ${project.name}`} size="icon" variant="ghost"><Ellipsis aria-hidden="true" className="size-4" /></Button>
          </DropdownMenuTrigger>
          <DropdownMenuContent align="end">
            <DropdownMenuItem asChild><Link to={route}>Open project</Link></DropdownMenuItem>
            {canEdit ? <DropdownMenuItem asChild><Link to={`${route}?editor=edit`}>Edit project</Link></DropdownMenuItem> : null}
          </DropdownMenuContent>
        </DropdownMenu>
      </TableCell>
    </TableRow>
  );
}

function ProjectProgress({ uuid, name, user }: { uuid: string; name: string; user: ApiUser | null }) {
  const enabled = hasPermission(user, 'tasks.view');
  const [allTasks, doneTasks] = useQueries({
    queries: ([undefined, 'done'] as const).map((status) => ({
      queryKey: ['tasks', 'project-progress', user?.id, uuid, status],
      enabled,
      queryFn: async ({ signal }) => {
        const { data } = await apiClient.get<ApiPaginatedResponse<unknown>>('/tasks', {
          params: { project: uuid, per_page: 1, status },
          signal,
        });
        return data.meta.total;
      },
    })),
  });

  if (!enabled || allTasks?.isError || doneTasks?.isError) {
    return <span className="whitespace-nowrap text-xs text-muted-foreground">Unavailable</span>;
  }
  if (!allTasks?.isSuccess || !doneTasks?.isSuccess) {
    return <span className="whitespace-nowrap text-xs text-muted-foreground">Loading…</span>;
  }
  if (allTasks.data === 0) return <span className="whitespace-nowrap text-xs text-muted-foreground">No tasks</span>;

  const percent = Math.min(100, Math.round(doneTasks.data / allTasks.data * 100));
  return (
    <div className="flex min-w-28 items-center gap-2" title={`${doneTasks.data} of ${allTasks.data} visible tasks done`}>
      <div aria-label={`Task progress for ${name}`} aria-valuemax={100} aria-valuemin={0} aria-valuenow={percent} className="h-2 flex-1 overflow-hidden rounded-full bg-muted" role="progressbar">
        <div className="h-full rounded-full bg-primary motion-safe:transition-[width]" style={{ width: `${percent}%` }} />
      </div>
      <span className="w-10 text-right text-xs font-semibold tabular-nums">{percent}%</span>
    </div>
  );
}
