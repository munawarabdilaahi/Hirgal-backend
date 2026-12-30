import { useId, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Button } from '@/components/ui/button';
import { Pagination } from '@/components/ui/pagination';
import { Textarea } from '@/components/ui/textarea';
import { getSafeErrorMessage } from '@/features/auth/auth-validation';
import { apiClient } from '@/services/api/apiClient';
import type { ApiPaginatedResponse } from '@/services/api/contracts';

interface TaskComment {
  id: number;
  author_name: string;
  body: string;
  created_at: string;
}

const MAX_COMMENT_LENGTH = 4000;

export function TaskDiscussion({ taskUuid }: { taskUuid: string }) {
  const headingId = useId();
  const inputId = useId();
  const queryClient = useQueryClient();
  const [page, setPage] = useState(1);
  const [body, setBody] = useState('');
  const queryKey = ['task-comments', taskUuid];
  const path = `/tasks/${taskUuid}/comments`;
  const comments = useQuery({
    queryKey: [...queryKey, page],
    queryFn: async ({ signal }) => {
      const { data } = await apiClient.get<ApiPaginatedResponse<TaskComment>>(path, { params: { page }, signal });
      return data;
    },
    staleTime: 0,
    gcTime: 0,
  });
  const post = useMutation({
    mutationFn: (comment: string) => apiClient.post(path, { body: comment }),
    onSuccess: async () => {
      setBody('');
      setPage(1);
      await queryClient.invalidateQueries({ queryKey });
    },
  });

  return (
    <section aria-labelledby={headingId} className="space-y-4 border-t pt-4">
      <h2 id={headingId} className="text-sm font-semibold">Discussion</h2>
      {comments.isPending && <p role="status" className="text-sm text-muted-foreground">Loading comments…</p>}
      {comments.isError ? (
        <div className="flex items-center gap-2">
          <p role="alert" className="text-sm text-destructive">{getSafeErrorMessage(comments.error)}</p>
          <Button onClick={() => void comments.refetch()} size="sm" variant="outline">Retry</Button>
        </div>
      ) : comments.data && (
        <>
          {comments.data.data.length ? (
            <ol className="space-y-2">
              {comments.data.data.map((comment) => (
                <li className="space-y-1 rounded-lg border bg-card p-3 text-sm" key={comment.id}>
                  <div className="flex flex-wrap items-baseline justify-between gap-x-2">
                    <span className="font-medium">{comment.author_name}</span>
                    <time className="text-xs text-muted-foreground" dateTime={comment.created_at}>
                      {new Date(comment.created_at).toLocaleString()}
                    </time>
                  </div>
                  <p className="whitespace-pre-wrap wrap-anywhere">{comment.body}</p>
                </li>
              ))}
            </ol>
          ) : <p className="text-sm text-muted-foreground">No comments yet.</p>}
          {comments.data.meta.last_page > 1 && (
            <Pagination currentPage={page} totalPages={comments.data.meta.last_page} onPageChange={setPage} />
          )}
        </>
      )}
      {comments.isSuccess && (
        <form className="space-y-2" onSubmit={(event) => {
          event.preventDefault();
          if (body.trim() && !post.isPending) {
            post.mutate(body.trim());
          }
        }}>
          <label className="text-sm font-medium" htmlFor={inputId}>Add a comment</label>
          <Textarea
            disabled={post.isPending}
            id={inputId}
            maxLength={MAX_COMMENT_LENGTH}
            onChange={(event) => setBody(event.currentTarget.value)}
            rows={3}
            value={body}
          />
          {post.isError && <p className="text-sm text-destructive" role="alert">{getSafeErrorMessage(post.error)}</p>}
          <Button disabled={!body.trim()} loading={post.isPending} size="sm" type="submit">Post comment</Button>
        </form>
      )}
    </section>
  );
}
