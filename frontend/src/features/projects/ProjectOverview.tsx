import { useQueries, useQuery } from '@tanstack/react-query';
import { CalendarDays, CircleCheck, FolderKanban, ListTodo, Pause, TriangleAlert } from 'lucide-react';
import { ErrorState } from '@/components/feedback/ErrorState';
import { LoadingState } from '@/components/feedback/LoadingState';
import { OverviewMetrics } from '@/components/layout/OverviewMetrics';
import { TaskWorkload } from '@/components/layout/TaskWorkload';
import { countWorkload } from '@/features/tasks/task-workload';
import type { Task } from '@/features/tasks/TasksRoute';
import { apiClient } from '@/services/api/apiClient';
import type { ApiPaginatedResponse, ApiUser } from '@/services/api/contracts';
import { projectApi } from '@/services/api/projectApi';
import { projectKeys } from './project-queries';

const projectMetrics = [
  { status: 'active', title: 'Active projects', description: 'Projects currently in progress', icon: FolderKanban, color: 'text-primary' },
  { status: 'planning', title: 'In planning', description: 'Projects being prepared', icon: CalendarDays, color: 'text-info' },
  { status: 'paused', title: 'Paused projects', description: 'Projects currently on hold', icon: Pause, color: 'text-warning' },
  { status: 'completed', title: 'Completed projects', description: 'Projects marked complete', icon: CircleCheck, color: 'text-success' },
] as const;

export function ProjectListOverview() {
  const queries = useQueries({
    queries: projectMetrics.map(({ status }) => {
      const filters = { status, per_page: 1 };
      return { queryKey: projectKeys.list(filters), queryFn: () => projectApi.list(filters) };
    }),
  });

  return <OverviewMetrics label="Projects overview" metrics={projectMetrics.map((metric, index) => ({
    ...metric,
    pending: queries[index]?.isPending ?? true,
    value: queries[index]?.data?.meta.total,
  }))} />;
}

export function ProjectTaskOverview({ projectUuid, user }: { projectUuid: string; user: ApiUser }) {
  const query = useQuery({
    queryKey: ['tasks', 'project-overview', projectUuid, user.id],
    queryFn: async ({ signal }) => {
      const tasks: Task[] = [];
      let page = 1;
      let lastPage: number;
      do {
        const { data } = await apiClient.get<ApiPaginatedResponse<Task>>('/tasks', {
          params: { project: projectUuid, page, per_page: 100 },
          signal,
        });
        tasks.push(...data.data);
        lastPage = data.meta.last_page;
        page++;
      } while (page <= lastPage);

      return tasks;
    },
  });

  if (query.isPending) return <LoadingState label="Loading project task statistics" layout="cards" />;
  if (query.isError) return <ErrorState title="Project task statistics unavailable" description="Try again to reload tasks for this project." onRetry={() => void query.refetch()} />;

  const today = new Intl.DateTimeFormat('sv-SE', { timeZone: user.timezone || undefined, dateStyle: 'short' }).format(new Date());
  const open = query.data.filter((task) => task.status !== 'done' && task.status !== 'cancelled');

  return (
    <>
      <OverviewMetrics label="Project task overview" metrics={[
        { title: 'Project tasks', description: 'Tasks you can view', value: query.data.length, icon: ListTodo, color: 'text-primary' },
        { title: 'Due today', description: 'Open tasks due today', value: open.filter((task) => task.due_date?.slice(0, 10) === today).length, icon: CalendarDays, color: 'text-info' },
        { title: 'Overdue tasks', description: 'Open tasks past their due date', value: open.filter((task) => task.due_date && task.due_date.slice(0, 10) < today).length, icon: TriangleAlert, color: 'text-warning' },
        { title: 'Pending reviews', description: 'Tasks in review', value: open.filter((task) => task.status === 'in_review').length, icon: CircleCheck, color: 'text-success' },
      ]} />
      {query.data.length > 0 ? <TaskWorkload project workload={countWorkload(query.data, today)} today={today} /> : null}
    </>
  );
}
