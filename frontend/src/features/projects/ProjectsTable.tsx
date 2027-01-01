import { CalendarDays, Ellipsis, FolderKanban, UsersRound } from 'lucide-react';
import { Link } from 'react-router-dom';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { WorkStatusBadge } from '@/components/ui/work-status-badge';
import { hasGlobalRole, hasPermission } from '@/features/auth/permissions';
import { isCalendarDate } from '@/lib/calendar-date';
import { capitalize } from '@/lib/utils';
import type { ApiProject, ApiUser } from '@/services/api/contracts';
import { ProjectProgress } from './ProjectProgress';

const dateFormat = new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeZone: 'UTC' });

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
      <TableCell><WorkStatusBadge status={project.status} /></TableCell>
      <TableCell><Badge variant={priority}>{capitalize(project.priority)}</Badge></TableCell>
      <TableCell className="min-w-36">
        {project.progress
          ? <ProjectProgress label={`${project.name} progress`} progress={project.progress} />
          : <span className="whitespace-nowrap text-xs text-muted-foreground">Unavailable</span>}
      </TableCell>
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
