import { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { EmptyState } from '@/components/feedback/EmptyState';
import { ErrorState } from '@/components/feedback/ErrorState';
import { LoadingState } from '@/components/feedback/LoadingState';
import { Pagination } from '@/components/ui/pagination';
import { getSafeErrorMessage } from '@/features/auth/auth-validation';
import { TaskFileList } from '@/features/tasks/TaskFileList';
import { projectApi } from '@/services/api/projectApi';
import { projectKeys } from './project-queries';

export function ProjectFiles({ projectUuid }: { projectUuid: string }) {
  const [page, setPage] = useState(1);
  const files = useQuery({ queryKey: projectKeys.files(projectUuid, page), queryFn: () => projectApi.files(projectUuid, page) });

  return (
    <div className="space-y-4">
      <div className="space-y-1">
        <h2 className="text-lg font-semibold">Files</h2>
        <p className="text-sm text-muted-foreground">Every file attached to this project’s tasks. To add one, open a task and choose Upload file.</p>
      </div>
      {files.isPending && <LoadingState label="Loading files" layout="list" />}
      {files.isError && <ErrorState title="Files could not be loaded" description={getSafeErrorMessage(files.error)} onRetry={() => void files.refetch()} />}
      {files.data && (files.data.data.length
        ? <TaskFileList files={files.data.data} taskLink={(taskUuid) => `?tab=tasks&task=${taskUuid}`} />
        : <EmptyState title="No files on this page" description="Files uploaded to tasks will appear here." />)}
      {files.data && <Pagination currentPage={page} onPageChange={setPage} totalPages={files.data.meta.last_page} />}
    </div>
  );
}
