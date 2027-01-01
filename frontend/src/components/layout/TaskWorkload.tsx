import { useState, type PointerEvent } from 'react';
import { statuses } from '@/features/tasks/task-status';
import type { Task } from '@/features/tasks/TasksRoute';
import './overview-motion.css';

const workloadStatuses = [
  { status: 'backlog', color: 'var(--muted-foreground)' },
  { status: 'todo', color: 'var(--primary)' },
  { status: 'in_progress', color: 'var(--info)' },
  { status: 'in_review', color: 'var(--warning)' },
  { status: 'done', color: 'var(--success)' },
  { status: 'cancelled', color: 'var(--destructive)' },
] as const;

export function TaskWorkload({ tasks, today, project = false, visiblePage = false }: { tasks: Task[]; today: string; project?: boolean; visiblePage?: boolean }) {
  const [hoverDay, setHoverDay] = useState<number | null>(null);
  const [selectedDay, setSelectedDay] = useState<number | null>(null);
  const [hoverStatus, setHoverStatus] = useState<Task['status'] | null>(null);
  const [selectedStatus, setSelectedStatus] = useState<Task['status'] | null>(null);
  const counts = new Map<Task['status'], number>();
  const due = new Map<string, number>();
  for (const task of tasks) {
    counts.set(task.status, (counts.get(task.status) ?? 0) + 1);
    if (task.due_date && task.status !== 'done' && task.status !== 'cancelled') {
      const date = task.due_date.slice(0, 10);
      due.set(date, (due.get(date) ?? 0) + 1);
    }
  }

  const dateLabel = new Intl.DateTimeFormat(undefined, { weekday: 'short', timeZone: 'UTC' });
  const days = Array.from({ length: 7 }, (_, index) => {
    const date = new Date(`${today}T00:00:00Z`);
    date.setUTCDate(date.getUTCDate() + index - 3);
    const key = date.toISOString().slice(0, 10);
    return { key, label: dateLabel.format(date), count: due.get(key) ?? 0 };
  });
  const maximum = Math.max(1, ...days.map((day) => day.count));
  const points = days.map((day, index) => ({ x: index / 6 * 100, y: (1 - day.count / maximum) * 100 }));
  const coordinates = points.map(({ x, y }) => `${x}% min(${y}%, calc(100% - 2px))`);
  const lowerEdge = [...points].reverse().map(({ x, y }) => `${x}% min(calc(${y}% + 2px), 100%)`);
  let offset = 0;
  const slices = workloadStatuses.flatMap(({ status, color }) => {
    const count = counts.get(status) ?? 0;
    if (!count) return [];

    const start = offset;
    offset += count / tasks.length * 100;
    return [{ status, color, start, end: offset }];
  });
  const segments = slices.map(({ color, start, end }) => `${color} ${start}% ${end}%`);
  const activeDayIndex = hoverDay ?? selectedDay;
  const activeDay = activeDayIndex === null ? undefined : days[activeDayIndex];
  const activePoint = activeDayIndex === null ? undefined : points[activeDayIndex];
  const activeStatus = hoverStatus ?? selectedStatus;
  const activeCount = activeStatus ? counts.get(activeStatus) ?? 0 : tasks.length;
  const activeShare = Math.round(activeCount / tasks.length * 100);
  const fullDate = new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeZone: 'UTC' });

  function statusAtPointer(event: PointerEvent<HTMLDivElement>): Task['status'] | null {
    const bounds = event.currentTarget.getBoundingClientRect();
    const x = event.clientX - bounds.left - bounds.width / 2;
    const y = event.clientY - bounds.top - bounds.height / 2;
    const radius = Math.hypot(x, y);
    if (radius < bounds.width * .38 || radius > bounds.width / 2) return null;

    const position = ((Math.atan2(x, -y) / (2 * Math.PI) + 1) % 1) * 100;
    return slices.find(({ start, end }) => position >= start && position < end)?.status ?? null;
  }

  return (
    <div className="grid gap-4 xl:grid-cols-[minmax(0,1.8fr)_minmax(0,1fr)]">
      <section aria-labelledby="deadline-chart" className="dashboard-enter dashboard-metric min-w-0 rounded-xl border bg-card p-4 sm:p-5">
        <h2 className="font-semibold" id="deadline-chart">Task deadlines</h2>
        <p className="mt-1 text-sm text-muted-foreground">{visiblePage ? 'Open tasks on this page due in the seven days around today' : 'Open tasks due in the seven days around today'}</p>
        <div className="mt-6 flex gap-3">
          <div aria-hidden="true" className="flex flex-col justify-between pb-6 text-right text-xs tabular-nums text-muted-foreground">
            <span>{maximum}</span><span>0</span>
          </div>
          <div className="min-w-0 flex-1">
            <div className="dashboard-chart-grid relative h-40 rounded-sm border-b border-border">
              <div aria-hidden="true" className="dashboard-chart-plot pointer-events-none absolute inset-0">
                <div className="absolute inset-0 bg-linear-to-t from-primary/5 to-primary/35" style={{ clipPath: `polygon(${coordinates.join(', ')}, 100% 100%, 0 100%)` }} />
                <div className="absolute inset-0 bg-primary" style={{ clipPath: `polygon(${[...coordinates, ...lowerEdge].join(', ')})` }} />
              </div>
              {activeDay && activePoint ? (
                <div aria-hidden="true" className="pointer-events-none absolute inset-0">
                  <span className="absolute inset-y-0 border-l border-dashed border-primary/60" style={{ left: `${activePoint.x}%` }} />
                  <span className="absolute size-2.5 -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-card bg-primary" style={{ left: `${activePoint.x}%`, top: `${activePoint.y}%` }} />
                  <div key={activeDay.key} className="dashboard-data-tooltip absolute top-2 z-10 w-32 rounded-md border bg-popover px-3 py-2 text-xs text-popover-foreground shadow-popover" style={{ left: `clamp(4rem, ${activePoint.x}%, calc(100% - 4rem))`, translate: '-50% 0' }}>
                    <p className="font-medium">{fullDate.format(new Date(`${activeDay.key}T00:00:00Z`))}</p>
                    <p className="text-muted-foreground">{activeDay.count} open {activeDay.count === 1 ? 'task' : 'tasks'} due</p>
                  </div>
                </div>
              ) : null}
              <div aria-label="Daily deadline totals" className="absolute inset-0 grid grid-cols-7" onPointerLeave={() => setHoverDay(null)} role="group">
                {days.map(({ key, count }, index) => (
                  <button
                    aria-label={`${fullDate.format(new Date(`${key}T00:00:00Z`))}: ${count} open tasks due`}
                    aria-pressed={selectedDay === index}
                    className="min-w-0 rounded-sm focus-visible:z-20"
                    key={key}
                    onBlur={() => setHoverDay(null)}
                    onClick={() => {
                      setHoverDay(null);
                      setSelectedDay((day) => day === index ? null : index);
                    }}
                    onFocus={() => setHoverDay(index)}
                    onPointerEnter={(event) => { if (event.pointerType !== 'touch') setHoverDay(index); }}
                    type="button"
                  />
                ))}
              </div>
            </div>
            <ol aria-label="Daily deadline totals" className="mt-2 flex justify-between gap-1 text-[11px] text-muted-foreground">
              {days.map(({ key, label, count }) => (
                <li key={key} className={key === today ? 'font-semibold text-foreground' : undefined}>
                  <time dateTime={key} title={`${key}: ${count} open tasks`}>{label}<span className="sr-only">: {count} open tasks</span></time>
                </li>
              ))}
            </ol>
          </div>
        </div>
      </section>
      <section aria-labelledby="task-workload" className="dashboard-enter dashboard-metric min-w-0 rounded-xl border bg-card p-4 sm:p-5">
        <h2 className="font-semibold" id="task-workload">Task status</h2>
        <p className="mt-1 text-sm text-muted-foreground">{visiblePage ? 'Tasks on this page' : project ? 'Tasks you can view in this project' : 'All tasks assigned to you'}</p>
        <div className="mt-5 flex flex-wrap items-center justify-center gap-5">
          <div
            aria-hidden="true"
            className="dashboard-donut relative grid size-32 shrink-0 place-items-center rounded-full"
            onPointerLeave={() => setHoverStatus(null)}
            onPointerMove={(event) => { if (event.pointerType !== 'touch') setHoverStatus(statusAtPointer(event)); }}
            onPointerUp={(event) => {
              const status = statusAtPointer(event);
              setSelectedStatus((current) => current === status ? null : status);
            }}
            style={{ background: `conic-gradient(${segments.join(', ')})` }}
          >
            <div className="grid size-[76%] content-center rounded-full bg-card text-center">
              <span className="text-2xl font-semibold tabular-nums">{activeCount}</span>
              <span className="text-xs text-muted-foreground">{activeStatus ? `${activeShare}% of total` : project || visiblePage ? 'Tasks' : 'Assigned'}</span>
            </div>
          </div>
          <ul aria-label="Tasks by status" className="grid min-w-32 flex-1 gap-2 text-xs">
            {workloadStatuses.map(({ status, color }) => (
              <li key={status}>
                <button
                  aria-label={`${statuses[status]}: ${counts.get(status) ?? 0} tasks, ${Math.round((counts.get(status) ?? 0) / tasks.length * 100)} percent`}
                  aria-pressed={selectedStatus === status}
                  className={`dashboard-status-button flex w-full items-center gap-2 rounded-md px-2 py-1 text-left ${activeStatus === status ? 'bg-muted' : ''}`}
                  onBlur={() => setHoverStatus(null)}
                  onClick={() => {
                    setHoverStatus(null);
                    setSelectedStatus((current) => current === status ? null : status);
                  }}
                  onFocus={() => setHoverStatus(status)}
                  onPointerEnter={(event) => { if (event.pointerType !== 'touch') setHoverStatus(status); }}
                  onPointerLeave={() => setHoverStatus(null)}
                  type="button"
                >
                  <span aria-hidden="true" className="size-2 shrink-0 rounded-full" style={{ backgroundColor: color }} />
                  <span className="flex-1 text-muted-foreground">{statuses[status]}</span>
                  <span className="font-medium tabular-nums">{activeStatus === status ? `${activeCount} · ${activeShare}%` : counts.get(status) ?? 0}</span>
                </button>
              </li>
            ))}
          </ul>
        </div>
      </section>
    </div>
  );
}
