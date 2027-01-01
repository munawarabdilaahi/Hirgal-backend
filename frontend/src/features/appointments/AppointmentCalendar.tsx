import { useQuery } from '@tanstack/react-query';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { ErrorState } from '@/components/feedback/ErrorState';
import { LoadingState } from '@/components/feedback/LoadingState';
import { Button } from '@/components/ui/button';
import { getSafeErrorMessage } from '@/features/auth/auth-validation';
import type { Appointment } from '@/features/appointments/AppointmentsRoute';
import { cn } from '@/lib/utils';
import { formatZonedTime, startOfDay } from '@/lib/zoned-time';
import { apiClient } from '@/services/api/apiClient';
import type { ApiPaginatedResponse } from '@/services/api/contracts';

export type CalendarView = 'month' | 'week';

const visiblePerDay = 3;
const weekdayLabel = new Intl.DateTimeFormat(undefined, { weekday: 'short', timeZone: 'UTC' });
const monthLabel = new Intl.DateTimeFormat(undefined, { month: 'long', year: 'numeric', timeZone: 'UTC' });
const fullLabel = new Intl.DateTimeFormat(undefined, { dateStyle: 'full', timeZone: 'UTC' });
const mediumLabel = new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeZone: 'UTC' });

const atMidnight = (date: string) => new Date(`${date}T00:00:00Z`);
const dateKey = (date: Date) => date.toISOString().slice(0, 10);

function addDays(date: string, days: number): string {
  const next = atMidnight(date);
  next.setUTCDate(next.getUTCDate() + days);
  return dateKey(next);
}

function addMonths(date: string, months: number): string {
  const next = atMidnight(`${date.slice(0, 7)}-01`);
  next.setUTCMonth(next.getUTCMonth() + months);
  return dateKey(next);
}

function startOfWeek(date: string): string {
  return addDays(date, -((atMidnight(date).getUTCDay() + 6) % 7));
}

/** The days on screen, in whole weeks from Monday to Sunday. */
function visibleDays(view: CalendarView, date: string): string[] {
  const first = startOfWeek(view === 'month' ? `${date.slice(0, 7)}-01` : date);
  const afterLast = view === 'month' ? addDays(startOfWeek(addDays(addMonths(date, 1), -1)), 7) : addDays(first, 7);
  const days: string[] = [];
  for (let day = first; day < afterLast; day = addDays(day, 1)) days.push(day);
  return days;
}

export function AppointmentCalendar({ date, onOpen, onShow, status, timeZone, view }: {
  date: string;
  onOpen: (uuid: string) => void;
  onShow: (view: CalendarView, date: string) => void;
  status: string;
  timeZone: string;
  view: CalendarView;
}) {
  const days = visibleDays(view, date);
  const firstDay = days[0] ?? date;
  const lastDay = days.at(-1) ?? date;
  const appointments = useQuery({
    queryKey: ['appointments', 'calendar', view, firstDay, lastDay, timeZone, status],
    queryFn: async ({ signal }) => {
      const items: Appointment[] = [];
      let page = 1;
      let lastPage: number;
      do {
        const { data } = await apiClient.get<ApiPaginatedResponse<Appointment>>('/appointments/calendar', {
          params: {
            from: startOfDay(firstDay, timeZone), to: startOfDay(addDays(lastDay, 1), timeZone),
            status: status || undefined, page, per_page: 100,
          },
          signal,
        });
        items.push(...data.data);
        lastPage = data.meta.last_page;
        page++;
      } while (page <= lastPage);
      return items.map((item) => ({
        ...item,
        firstDay: formatZonedTime(item.start_time, timeZone).slice(0, 10),
        // A booking that ends at midnight does not reach into the next day.
        lastDay: formatZonedTime(Math.max(Date.parse(item.start_time), Date.parse(item.end_time) - 1), timeZone).slice(0, 10),
      }));
    },
  });
  const today = formatZonedTime(Date.now(), timeZone).slice(0, 10);
  const timeLabel = new Intl.DateTimeFormat(undefined, { timeStyle: 'short', timeZone });
  const title = view === 'month' ? monthLabel.format(atMidnight(date)) : mediumLabel.formatRange(atMidnight(firstDay), atMidnight(lastDay));
  const move = (step: number) => onShow(view, view === 'month' ? addMonths(date, step) : addDays(date, step * 7));

  return (
    <section aria-labelledby="calendar-title" className="min-w-0 rounded-xl border bg-card">
      <div className="flex flex-wrap items-center justify-between gap-2 border-b p-3">
        <h2 aria-live="polite" className="text-base font-semibold" id="calendar-title">{title}</h2>
        <div className="flex items-center gap-1">
          <Button aria-label={`Previous ${view}`} onClick={() => move(-1)} size="icon" variant="ghost"><ChevronLeft aria-hidden="true" className="size-4" /></Button>
          <Button onClick={() => onShow(view, today)} size="sm" variant="outline">Today</Button>
          <Button aria-label={`Next ${view}`} onClick={() => move(1)} size="icon" variant="ghost"><ChevronRight aria-hidden="true" className="size-4" /></Button>
        </div>
      </div>
      {appointments.isPending ? <div className="p-3"><LoadingState label="Loading calendar" /></div> : null}
      {appointments.isError ? <div className="p-3"><ErrorState description={getSafeErrorMessage(appointments.error)} onRetry={() => void appointments.refetch()} title="Could not load the calendar" /></div> : null}
      {appointments.data && !appointments.isError ? (
        <>
          <div aria-hidden="true" className={cn('grid-cols-7 border-b text-center text-xs font-medium text-muted-foreground', view === 'month' ? 'grid' : 'hidden md:grid')}>
            {days.slice(0, 7).map((day) => <span className="py-2" key={day}>{weekdayLabel.format(atMidnight(day))}</span>)}
          </div>
          <ol aria-label={`Appointments, ${title}`} className={cn('grid gap-px overflow-hidden rounded-b-xl bg-border', view === 'month' ? 'grid-cols-7' : 'md:grid-cols-7')}>
            {days.map((day) => {
              const items = appointments.data.filter((item) => item.firstDay <= day && item.lastDay >= day);
              const shown = view === 'month' && items.length > visiblePerDay ? items.slice(0, visiblePerDay - 1) : items;
              const outside = view === 'month' && day.slice(0, 7) !== date.slice(0, 7);
              const openWeek = () => onShow('week', day);

              return (
                <li className={cn('min-w-0 bg-card p-1 sm:p-1.5', view === 'month' ? 'min-h-16 sm:min-h-28' : 'md:min-h-72', outside && 'bg-background')} key={day}>
                  <time className="flex items-center gap-2 text-xs" dateTime={day}>
                    <span className="sr-only">{fullLabel.format(atMidnight(day))}{day === today ? ', today' : ''}</span>
                    <span aria-hidden="true" className={cn('grid size-6 place-items-center rounded-full tabular-nums', outside && 'text-muted-foreground', day === today && 'bg-primary font-semibold text-primary-foreground')}>{Number(day.slice(8))}</span>
                    {view === 'week' ? <span aria-hidden="true" className="text-muted-foreground md:hidden">{weekdayLabel.format(atMidnight(day))}</span> : null}
                  </time>
                  {view === 'month' && items.length > 0 ? (
                    <button aria-label={`${items.length} ${items.length === 1 ? 'appointment' : 'appointments'}, open week`} className="mt-1 w-full rounded-sm bg-primary/10 py-0.5 text-xs font-medium tabular-nums sm:hidden" onClick={openWeek} type="button">{items.length}</button>
                  ) : null}
                  {view === 'week' && items.length === 0 ? <p className="px-1 py-1 text-xs text-muted-foreground md:sr-only">No appointments</p> : null}
                  <ul className={cn('mt-1 grid gap-1', view === 'month' && 'hidden sm:grid')}>
                    {shown.map((item) => {
                      const time = item.firstDay === day ? timeLabel.format(new Date(item.start_time)) : 'Continues';
                      return (
                        <li className="min-w-0" key={item.uuid}>
                          <button className={cn('w-full rounded-sm bg-primary/10 px-1.5 py-1 text-left text-xs hover:bg-primary/20', item.status === 'cancelled' && 'bg-muted text-muted-foreground line-through')}
                            onClick={() => onOpen(item.uuid)} title={`${time} · ${item.title} (${item.status})`} type="button">
                            <span className={cn('tabular-nums', view === 'week' && 'block')}>{time}</span>{' '}
                            <span className={cn('font-medium', view === 'week' ? 'wrap-anywhere' : 'block truncate')}>{item.title}</span>
                            <span className="sr-only">, {item.status}</span>
                          </button>
                        </li>
                      );
                    })}
                    {items.length > shown.length ? (
                      <li><button className="w-full rounded-sm px-1.5 py-0.5 text-left text-xs font-medium text-primary hover:underline" onClick={openWeek} type="button">+{items.length - shown.length} more</button></li>
                    ) : null}
                  </ul>
                </li>
              );
            })}
          </ol>
        </>
      ) : null}
    </section>
  );
}
