import { statuses } from '@/features/tasks/task-status';

export type TaskStatus = keyof typeof statuses;

export interface TaskWorkloadCounts {
  byStatus: Record<TaskStatus, number>;
  deadlines: { date: string; count: number }[];
}

/** Count tasks the browser already holds the same way the dashboard summary counts them. */
export function countWorkload(tasks: { status: TaskStatus; due_date?: string | null }[], today: string): TaskWorkloadCounts {
  const byStatus: Record<TaskStatus, number> = { backlog: 0, todo: 0, in_progress: 0, in_review: 0, done: 0, cancelled: 0 };
  const due = new Map<string, number>();
  for (const task of tasks) {
    byStatus[task.status]++;
    if (task.due_date && task.status !== 'done' && task.status !== 'cancelled') {
      const date = task.due_date.slice(0, 10);
      due.set(date, (due.get(date) ?? 0) + 1);
    }
  }

  return {
    byStatus,
    deadlines: Array.from({ length: 7 }, (_, index) => {
      const day = new Date(`${today}T00:00:00Z`);
      day.setUTCDate(day.getUTCDate() + index - 3);
      const date = day.toISOString().slice(0, 10);
      return { date, count: due.get(date) ?? 0 };
    }),
  };
}
