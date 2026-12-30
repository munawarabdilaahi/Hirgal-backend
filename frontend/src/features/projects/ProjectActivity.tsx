import { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { EmptyState } from '@/components/feedback/EmptyState';
import { ErrorState } from '@/components/feedback/ErrorState';
import { LoadingState } from '@/components/feedback/LoadingState';
import { Pagination } from '@/components/ui/pagination';
import { getSafeErrorMessage } from '@/features/auth/auth-validation';
import { projectApi } from '@/services/api/projectApi';
import { projectKeys } from './project-queries';

export function ProjectActivity({ projectUuid }: { projectUuid: string }) {
  const [page, setPage] = useState(1);
  const activity = useQuery({ queryKey: projectKeys.activity(projectUuid, page), queryFn: () => projectApi.activity(projectUuid, page) });

  return (
    <div className="space-y-4">
      <h2 className="text-lg font-semibold">Activity</h2>
      {activity.isPending && <LoadingState label="Loading activity" layout="list" />}
      {activity.isError && <ErrorState title="Activity could not be loaded" description={getSafeErrorMessage(activity.error)} onRetry={() => void activity.refetch()} />}
      {activity.data && (activity.data.data.length ? (
        <ul className="divide-y rounded-xl border bg-card">
          {activity.data.data.map((item) => (
            <li className="space-y-0.5 p-4" key={item.id}>
              <p className="text-sm font-medium wrap-anywhere">{item.description ?? item.action}</p>
              <p className="text-xs text-muted-foreground">
                {item.actor_name ?? 'Hirgal'}
                {item.created_at && <> · <time dateTime={item.created_at}>{new Date(item.created_at).toLocaleString()}</time></>}
              </p>
            </li>
          ))}
        </ul>
      ) : <EmptyState title="No activity yet" description="Changes to this project, its tasks, milestones and files will appear here." />)}
      {activity.data && <Pagination currentPage={page} onPageChange={setPage} totalPages={activity.data.meta.last_page} />}
    </div>
  );
}
