import { useState } from 'react';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { Download, FileText, Trash2 } from 'lucide-react';
import { Link } from 'react-router-dom';
import { toast } from 'sonner';
import { ActionConfirmation } from '@/components/ui/action-confirmation';
import { Button } from '@/components/ui/button';
import { getSafeErrorMessage } from '@/features/auth/auth-validation';
import { apiClient } from '@/services/api/apiClient';
import type { ApiTaskFile } from '@/services/api/contracts';
import { invalidateProjectTaskData } from './task-queries';

function formatFileSize(bytes: number): string {
  if (bytes < 1024) return `${bytes} B`;
  if (bytes < 1024 * 1024) return `${Math.round(bytes / 1024)} KB`;
  return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

async function saveFile(file: ApiTaskFile): Promise<void> {
  const { data } = await apiClient.get<Blob>(`/tasks/${file.task.uuid}/attachments/${file.id}`, { responseType: 'blob', timeout: 0 });
  const url = URL.createObjectURL(data);
  const link = document.createElement('a');
  link.href = url;
  link.download = file.file_name;
  link.click();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
}

export function TaskFileList({ files, taskLink }: { files: ApiTaskFile[]; taskLink?: (taskUuid: string) => string }) {
  const queryClient = useQueryClient();
  const [deleting, setDeleting] = useState<ApiTaskFile | null>(null);
  const download = useMutation({ mutationFn: saveFile, onError: (error) => toast.error(getSafeErrorMessage(error)) });
  const remove = useMutation({
    mutationFn: (file: ApiTaskFile) => apiClient.delete(`/tasks/${file.task.uuid}/attachments/${file.id}`),
    onSuccess: async (_, file) => {
      setDeleting(null);
      toast.success('File deleted.');
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ['task-files', file.task.uuid] }),
        invalidateProjectTaskData(queryClient),
      ]);
    },
  });

  return (
    <>
      <ul className="divide-y rounded-lg border bg-card">
        {files.map((file) => (
          <li className="flex items-center gap-3 px-3 py-2.5 text-sm" key={file.id}>
            <FileText aria-hidden="true" className="size-4 shrink-0 text-muted-foreground" />
            <div className="min-w-0 flex-1">
              <p className="font-medium wrap-anywhere">{file.file_name}</p>
              <p className="text-xs text-muted-foreground wrap-anywhere">
                {formatFileSize(file.file_size)}
                {file.uploader_name && ` · ${file.uploader_name}`}
                {file.created_at && <> · <time dateTime={file.created_at}>{new Date(file.created_at).toLocaleDateString()}</time></>}
                {taskLink && <> · <Link className="text-primary hover:underline" to={taskLink(file.task.uuid)}>{file.task.title}</Link></>}
              </p>
            </div>
            <Button aria-label={`Download ${file.file_name}`} disabled={download.isPending} onClick={() => download.mutate(file)} size="icon" type="button" variant="ghost">
              <Download aria-hidden="true" className="size-4" />
            </Button>
            {file.can_delete && (
              <Button aria-label={`Delete ${file.file_name}`} onClick={() => { remove.reset(); setDeleting(file); }} size="icon" type="button" variant="ghost">
                <Trash2 aria-hidden="true" className="size-4" />
              </Button>
            )}
          </li>
        ))}
      </ul>
      {deleting && (
        <ActionConfirmation title={`Delete ${deleting.file_name}?`} description="The file will be removed for everyone. This cannot be undone."
          action="Delete file" cancelLabel="Keep file" pending={remove.isPending} error={remove.isError ? getSafeErrorMessage(remove.error) : null}
          onCancel={() => setDeleting(null)} onConfirm={() => remove.mutate(deleting)} />
      )}
    </>
  );
}
