import { useState } from 'react';
import { BookingCreateDialog } from '@/features/appointments/AppointmentsRoute';
import { TaskCreateDialog } from '@/features/tasks/TasksRoute';
import { LoadingState } from '@/components/feedback/LoadingState';
import { EmptyState } from '@/components/feedback/EmptyState';
import { PageHeader } from '@/components/layout/primitives';
import { useQuery } from '@tanstack/react-query';
import { ArrowRight, CalendarDays, ChevronRight, ClipboardCheck, Clock, FolderKanban, ListTodo, Plus, TriangleAlert } from 'lucide-react';
import { Link } from 'react-router-dom';
import { Badge } from '@/components/ui/badge';
import { WorkStatusBadge } from '@/components/ui/work-status-badge';
import { Button } from '@/components/ui/button';
import { ErrorState } from '@/components/feedback/ErrorState';
import { getSafeErrorMessage } from '@/features/auth/auth-validation';
import { useAuth } from '@/features/auth/auth-hooks';
import { hasAnyPermission, hasPermission } from '@/features/auth/permissions';
import { statuses } from '@/features/tasks/task-status';
import type { Appointment } from '@/features/appointments/AppointmentsRoute';
import { apiClient } from '@/services/api/apiClient';
import type { ApiPaginatedResponse, ApiUser } from '@/services/api/contracts';
import { OverviewMetrics } from '@/components/layout/OverviewMetrics';
import { TaskProgress } from '@/components/layout/TaskProgress';
import { TaskWorkload } from '@/components/layout/TaskWorkload';
import { dashboardApi } from '@/services/api/dashboardApi';

export function DashboardRoute() {
  const { user } = useAuth();
  return user ? <Dashboard user={user} /> : null;
}

export function Dashboard({ user, frontendUrl = '' }: { user: ApiUser; frontendUrl?: string }) {
  const [editor, setEditor] = useState<'task' | 'booking' | null>(null);
  const canViewProjects = hasPermission(user, 'projects.view');
  const canViewTasks = hasPermission(user, 'tasks.view');
  const canViewAppointments = hasPermission(user, 'appointments.view');
  const canAddBooking = canViewAppointments && hasPermission(user, 'appointments.create');

  const now = new Date();
  const timeZone = user.timezone || undefined;
  const today = new Intl.DateTimeFormat('sv-SE', { timeZone, dateStyle: 'short' }).format(now);
  const summary = useQuery({
    queryKey: ['tasks', 'dashboard', user.id],
    enabled: canViewProjects || canViewTasks,
    queryFn: dashboardApi.summary,
  });
  const appointments = useQuery({
    queryKey: ['appointments', 'dashboard', user.id],
    enabled: canViewAppointments,
    queryFn: async ({ signal }) => {
      const start = new Date();
      const from = start.toISOString().replace(/\.\d{3}Z$/, 'Z');
      const upcoming = await Promise.all(['scheduled', 'confirmed'].map(async (status) => {
        let page = 1;
        let lastPage: number;
        do {
          const { data } = await apiClient.get<ApiPaginatedResponse<Appointment>>('/appointments', {
            params: { from, status, page, per_page: 25 },
            signal,
          });
          const next = data.data.find((item) => new Date(item.start_time) >= start);
          if (next) return next;
          lastPage = data.meta.last_page;
          page++;
        } while (page <= lastPage);
        return null;
      }));
      return upcoming.filter((item): item is Appointment => item !== null)
        .sort((first, second) => Date.parse(first.start_time) - Date.parse(second.start_time));
    },
  });

  const tasks = summary.data?.tasks;
  const nextAppointment = appointments.isSuccess
    ? appointments.data.find((item) => new Date(item.start_time) >= now)
    : undefined;
  const metrics = [
    { visible: canViewProjects, pending: summary.isPending, title: 'Active projects', description: 'Projects you can access', value: summary.data?.active_projects ?? undefined, icon: FolderKanban, color: 'text-primary' },
    { visible: canViewTasks, pending: summary.isPending, title: 'Due today', description: 'Open tasks assigned to you', value: tasks?.due_today, icon: Clock, color: 'text-info' },
    { visible: canViewTasks, pending: summary.isPending, title: 'Overdue tasks', description: 'Assigned tasks past their due date', value: tasks?.overdue, icon: TriangleAlert, color: 'text-warning' },
    { visible: canViewTasks, pending: summary.isPending, title: 'Pending reviews', description: 'Your assigned tasks in review', value: tasks?.by_status.in_review, icon: ClipboardCheck, color: 'text-success' },
  ].filter((metric) => metric.visible);

  return (
    <div className="space-y-7">
      <PageHeader>
        <div className="space-y-1">
          <time className="block text-xs font-semibold tracking-wide text-primary uppercase" dateTime={today}>
            {new Intl.DateTimeFormat(undefined, { dateStyle: 'full', timeZone }).format(now)}
          </time>
          <h1 className="text-2xl font-semibold tracking-tight">Today’s Workspace Agenda</h1>
        </div>
        <div className="flex flex-wrap gap-2">
          <Button className="h-8 text-xs" size="sm" variant="outline" onClick={() => setEditor('task')}><Plus aria-hidden="true" className="size-3.5" /> Add task</Button>
          {canAddBooking && <Button className="h-8 text-xs" size="sm" onClick={() => setEditor('booking')}><Plus aria-hidden="true" className="size-3.5" /> Add booking</Button>}
        </div>
      </PageHeader>
      {editor === 'task' && <TaskCreateDialog user={user} onClose={() => setEditor(null)} />}
      {editor === 'booking' && canAddBooking && <BookingCreateDialog user={user} onClose={() => setEditor(null)} />}

      <OverviewMetrics label="Workspace overview" metrics={metrics} />
      {summary.isError && <ErrorState description={getSafeErrorMessage(summary.error)} title="Could not load your summary" onRetry={() => void summary.refetch()} />}

      {summary.data && tasks && Object.values(tasks.by_status).some((count) => count > 0) && (
        <>
          <TaskWorkload workload={{ byStatus: tasks.by_status, deadlines: tasks.deadlines }} today={summary.data.today} />
          <TaskProgress overdue={tasks.overdue} overdueByAge={tasks.overdue_by_age} weeks={tasks.weekly_completed} />
        </>
      )}

      {canViewAppointments && (
        <section aria-labelledby="next-appointment" className="space-y-3">
          <div className="flex flex-wrap items-center justify-between gap-2">
            <h2 id="next-appointment" className="text-xs font-semibold tracking-wide uppercase">Next appointment</h2>
            <Link className="inline-flex items-center gap-1 text-xs font-medium text-primary hover:underline" reloadDocument={Boolean(frontendUrl)} to="/appointments">All bookings <ArrowRight aria-hidden="true" className="size-3" /></Link>
          </div>
          {appointments.isError ? <ErrorState description={getSafeErrorMessage(appointments.error)} title="Could not load appointments" onRetry={() => void appointments.refetch()} /> : appointments.isPending ? (
            <LoadingState label="Loading appointments" rows={1} rowClassName="min-h-27" />
          ) : nextAppointment ? (
            <div className="dashboard-enter flex min-h-27 flex-wrap items-center gap-4 rounded-xl border bg-card p-4">
              <span className="rounded-lg bg-muted p-2.5 text-primary"><CalendarDays aria-hidden="true" className="size-5" /></span>
              <div className="min-w-0 flex-1 break-words">
                <p className="font-medium">{nextAppointment.title}</p>
                <p className="text-sm text-muted-foreground">
                  <time dateTime={nextAppointment.start_time}>{new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short', timeZone }).format(new Date(nextAppointment.start_time))}</time>
                  {' · Hosted by '}{nextAppointment.organizer.name}
                </p>
              </div>
              <Button asChild size="sm" variant="outline"><Link reloadDocument={Boolean(frontendUrl)} to={`/appointments?appointment=${nextAppointment.uuid}#appointment-details`}>View appointment</Link></Button>
            </div>
          ) : <EmptyState icon={<Clock className="size-5" />} title="No upcoming appointments scheduled." />}
        </section>
      )}

      {canViewTasks && !summary.isError && (
        <section aria-labelledby="tasks-needing-action" className="space-y-3">
          <div className="flex flex-wrap items-center justify-between gap-2">
            <h2 id="tasks-needing-action" className="flex items-center gap-2 text-xs font-semibold tracking-wide uppercase">
              Tasks needing action
              {tasks && <span className="font-normal text-muted-foreground">({tasks.needs_action.length})</span>}
            </h2>
            <Link className="inline-flex items-center gap-1 text-xs font-medium text-primary hover:underline" reloadDocument={Boolean(frontendUrl)} to="/my-work">My work <ArrowRight aria-hidden="true" className="size-3" /></Link>
          </div>
          {summary.isPending ? (
            <LoadingState label="Loading assigned tasks" rows={3} />
          ) : tasks?.needs_action.length ? (
            <ul className="divide-y rounded-xl border bg-card shadow-xs">
              {tasks.needs_action.map((task) => {
                const dueDate = task.due_date;
                const overdue = dueDate !== null && dueDate < summary.data.today;
                return (
                  <li key={task.uuid}>
                    <Link
                      aria-labelledby={`task-title-${task.uuid}`}
                      className="flex min-h-[4.35rem] items-center gap-3 rounded-lg px-3.5 py-2.5 hover:bg-muted/40 focus-visible:outline-2 focus-visible:outline-ring"
                      reloadDocument={Boolean(frontendUrl)}
                      to={`/my-work?task=${task.uuid}#task-details`}
                    >
                      <ListTodo aria-hidden="true" className="size-4 shrink-0 text-muted-foreground" />
                      <div className="min-w-0 flex-1 space-y-1">
                        <div className="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-muted-foreground">
                          <WorkStatusBadge status={task.status} label={statuses[task.status]} />
                          {overdue && <Badge className="border-destructive/25 bg-destructive/10 text-destructive" variant="outline">Overdue</Badge>}
                          <span className="break-words">{task.project ?? 'Personal task'}</span>
                          {dueDate && <time className="whitespace-nowrap" dateTime={dueDate}>Due {dueDate}</time>}
                        </div>
                        <p className="break-words text-sm font-medium leading-tight" id={`task-title-${task.uuid}`}>{task.title}</p>
                      </div>
                      <ChevronRight aria-hidden="true" className="size-4 shrink-0 text-muted-foreground" />
                    </Link>
                  </li>
                );
              })}
            </ul>
          ) : <EmptyState title="No assigned tasks need action." />}
        </section>
      )}

      <nav aria-label="Account shortcuts" className="flex flex-wrap gap-x-5 gap-y-2 border-t pt-4 text-sm text-muted-foreground">
        <Link className="hover:underline" reloadDocument={Boolean(frontendUrl)} to="/profile">Manage profile</Link>
        {hasAnyPermission(user, ['users.view_directory', 'users.view']) && <Link className="hover:underline" reloadDocument={Boolean(frontendUrl)} to="/users">People &amp; access</Link>}
        <Link className="hover:underline" reloadDocument={Boolean(frontendUrl)} to="/profile?section=security">Password &amp; security</Link>
      </nav>
    </div>
  );
}
