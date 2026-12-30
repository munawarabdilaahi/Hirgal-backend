import { useId, useRef, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Upload } from 'lucide-react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import { getApiValidationErrors, getSafeErrorMessage } from '@/features/auth/auth-validation';
import { apiClient } from '@/services/api/apiClient';
import type { ApiSuccess, ApiTaskFile } from '@/services/api/contracts';
import { invalidateProjectTaskData } from './task-queries';
import { TaskFileList } from './TaskFileList';

const MAX_FILE_BYTES = 10 * 1024 * 1024;

export function TaskFiles({ taskUuid, canUpload }: { taskUuid: string; canUpload: boolean }) {
  const headingId = useId();
  const input = useRef<HTMLInputElement>(null);
  const queryClient = useQueryClient();
  const [tooLarge, setTooLarge] = useState(false);
  const path = `/tasks/${taskUuid}/attachments`;
  const files = useQuery({
    queryKey: ['task-files', taskUuid],
    queryFn: async () => (await apiClient.get<ApiSuccess<ApiTaskFile[]>>(path)).data.data,
  });
  const upload = useMutation({
    mutationFn: (file: File) => {
      const body = new FormData();
      body.append('file', file);
      return apiClient.post(path, body, { timeout: 0 });
    },
    onSuccess: async () => {
      toast.success('File uploaded.');
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ['task-files', taskUuid] }),
        invalidateProjectTaskData(queryClient),
      ]);
    },
  });
  const uploadError = tooLarge ? 'Choose a file of 10 MB or less.'
    : upload.isError ? Object.values(getApiValidationErrors(upload.error))[0] ?? getSafeErrorMessage(upload.error) : null;

  function choose(file: File | undefined) {
    if (!file) return;
    upload.reset();
    setTooLarge(file.size > MAX_FILE_BYTES);
    if (file.size <= MAX_FILE_BYTES) upload.mutate(file);
  }

  return (
    <section aria-labelledby={headingId} className="space-y-3 border-t pt-4">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <h2 className="text-sm font-semibold" id={headingId}>Files</h2>
        {canUpload && (
          <>
            <input aria-label="Choose a file to upload" className="sr-only" ref={input} tabIndex={-1} type="file"
              onChange={(event) => { choose(event.target.files?.[0]); event.target.value = ''; }} />
            <Button loading={upload.isPending} onClick={() => input.current?.click()} size="sm" type="button" variant="outline">
              <Upload aria-hidden="true" className="size-4" />Upload file
            </Button>
          </>
        )}
      </div>
      {uploadError && <p className="text-sm text-destructive" role="alert">{uploadError}</p>}
      {files.isPending && <p className="text-sm text-muted-foreground" role="status">Loading files…</p>}
      {files.isError && (
        <div className="flex items-center gap-2">
          <p className="text-sm text-destructive" role="alert">{getSafeErrorMessage(files.error)}</p>
          <Button onClick={() => void files.refetch()} size="sm" variant="outline">Retry loading files</Button>
        </div>
      )}
      {files.data && (files.data.length
        ? <TaskFileList files={files.data} />
        : <p className="text-sm text-muted-foreground">No files yet.{canUpload && ' Files can be up to 10 MB each.'}</p>)}
    </section>
  );
}
