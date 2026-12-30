import type { QueryClient } from '@tanstack/react-query';

const projectDataFromTasks = new Set<unknown>(['detail', 'list', 'milestones', 'files', 'activity']);

/** Refresh the project data that is derived from tasks, leaving members, teams and pickers alone. */
export async function invalidateProjectTaskData(queryClient: QueryClient): Promise<void> {
  await queryClient.invalidateQueries({
    predicate: ({ queryKey }) => queryKey[0] === 'projects' && projectDataFromTasks.has(queryKey[1]),
  });
}

export async function invalidateTaskData(queryClient: QueryClient): Promise<void> {
  await Promise.all([
    queryClient.invalidateQueries({ queryKey: ['tasks'] }),
    invalidateProjectTaskData(queryClient),
  ]);
}
