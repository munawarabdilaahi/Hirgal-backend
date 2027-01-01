import type { ApiDashboardTasks } from '@/services/api/contracts';
import { formatCalendarDate } from '@/lib/calendar-date';
import { cn } from '@/lib/utils';
import './overview-motion.css';

const weekLabel = new Intl.DateTimeFormat(undefined, { month: 'short', day: 'numeric', timeZone: 'UTC' });
const overdueAges = [
  { age: 'week', label: '1–7 days late' },
  { age: 'month', label: '8–30 days late' },
  { age: 'older', label: 'Over 30 days late' },
] as const;
const cardClass = 'dashboard-enter dashboard-metric min-w-0 rounded-xl border bg-card p-4 sm:p-5';

export function TaskProgress({ overdue, overdueByAge, weeks }: {
  overdue: number;
  overdueByAge: ApiDashboardTasks['overdue_by_age'];
  weeks: ApiDashboardTasks['weekly_completed'];
}) {
  const mostOverdue = Math.max(1, ...Object.values(overdueByAge));
  const mostCompleted = Math.max(1, ...weeks.map((week) => week.count));
  const completed = weeks.reduce((total, week) => total + week.count, 0);

  return (
    <div className="grid gap-4 xl:grid-cols-[minmax(0,1.8fr)_minmax(0,1fr)]">
      <section aria-labelledby="weekly-progress" className={cardClass}>
        <h2 className="font-semibold" id="weekly-progress">Weekly progress</h2>
        <p className="mt-1 text-sm text-muted-foreground">
          {completed} assigned {completed === 1 ? 'task' : 'tasks'} finished in the last {weeks.length} weeks
        </p>
        <ol aria-label="Tasks finished each week" className="mt-6 grid auto-cols-fr grid-flow-col">
          {weeks.map(({ week_start: start, count }, index) => (
            <li className="min-w-0 text-center" key={start} title={`Week of ${formatCalendarDate(start)}: ${count} finished`}>
              <div className="flex h-40 flex-col items-center justify-end border-b">
                <span className="text-xs font-medium tabular-nums">{count}</span>
                <span aria-hidden="true" className="mt-1 w-6 max-w-[70%] rounded-t-sm bg-primary"
                  style={{ height: `calc((100% - 1.5rem) * ${count / mostCompleted})` }} />
              </div>
              <time className={cn('mt-2 block text-[11px] whitespace-nowrap', index === weeks.length - 1 ? 'font-semibold text-foreground' : 'text-muted-foreground', (weeks.length - index) % 2 === 0 && 'max-sm:invisible')} dateTime={start}>
                <span className="sr-only"> finished, week of </span>{weekLabel.format(new Date(`${start}T00:00:00Z`))}
              </time>
            </li>
          ))}
        </ol>
      </section>
      <section aria-labelledby="overdue-work" className={cardClass}>
        <h2 className="font-semibold" id="overdue-work">Overdue work</h2>
        <p className="mt-1 text-sm text-muted-foreground">
          {overdue === 0 ? 'Nothing assigned to you is late' : `How late your ${overdue} overdue ${overdue === 1 ? 'task is' : 'tasks are'}`}
        </p>
        <ul aria-label="Overdue tasks by how late they are" className="mt-6 grid gap-5 text-sm">
          {overdueAges.map(({ age, label }) => (
            <li key={age}>
              <div className="flex justify-between gap-3">
                <span className="text-muted-foreground">{label}</span>
                <span className="font-medium tabular-nums">{overdueByAge[age]}</span>
              </div>
              <div aria-hidden="true" className="mt-1.5 h-2.5 rounded-r-sm bg-muted">
                <div className="h-full rounded-r-sm bg-destructive" style={{ width: `${overdueByAge[age] / mostOverdue * 100}%` }} />
              </div>
            </li>
          ))}
        </ul>
      </section>
    </div>
  );
}
