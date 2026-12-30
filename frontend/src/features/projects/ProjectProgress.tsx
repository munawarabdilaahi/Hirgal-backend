import { Progress } from '@/components/ui/progress';
import type { ApiTaskProgress } from '@/services/api/contracts';

/** Task completion with the overdue count; cancelled tasks are not part of the total. */
export function ProjectProgress({ progress, label }: { progress: ApiTaskProgress; label: string }) {
  const total = progress.done + progress.open;
  if (total === 0) return <p className="text-xs text-muted-foreground">No tasks yet</p>;
  const percent = Math.floor((progress.done / total) * 100);
  return (
    <div className="space-y-1.5">
      <Progress aria-label={label} value={percent} />
      <p className="flex flex-wrap justify-between gap-x-3 text-xs tabular-nums text-muted-foreground">
        <span>{progress.done} of {total} {total === 1 ? 'task' : 'tasks'} done</span>
        {progress.overdue > 0 ? <span className="font-medium text-destructive">{progress.overdue} overdue</span> : <span>{percent}%</span>}
      </p>
    </div>
  );
}
