import { useState } from 'react';
import { useMutation, useQuery } from '@tanstack/react-query';
import { CircleCheck, Download, ListTodo, Percent, TriangleAlert } from 'lucide-react';
import { Link } from 'react-router-dom';
import { toast } from 'sonner';
import { EmptyState } from '@/components/feedback/EmptyState';
import { ErrorState } from '@/components/feedback/ErrorState';
import { LoadingState } from '@/components/feedback/LoadingState';
import { OverviewMetrics } from '@/components/layout/OverviewMetrics';
import { PageHeader } from '@/components/layout/primitives';
import { Button } from '@/components/ui/button';
import { ChoiceOption, ChoiceSelect } from '@/components/ui/choice-select';
import { DateField } from '@/components/ui/date-field';
import { Progress } from '@/components/ui/progress';
import { Table, TableBody, TableCell, TableFooter, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { useAuth } from '@/features/auth/auth-hooks';
import { getSafeErrorMessage } from '@/features/auth/auth-validation';
import { hasPermission } from '@/features/auth/permissions';
import { formatCalendarDate, isCalendarDate } from '@/lib/calendar-date';
import { saveBlob } from '@/lib/save-blob';
import { reportApi } from '@/services/api/reportApi';
import type { ApiTaskReportRow, TaskReportFilters } from '@/services/api/contracts';

const groups = {
  project: { label: 'Projects', heading: 'Project', permission: 'projects.view', link: '/projects/', note: null },
  team: { label: 'Teams', heading: 'Team', permission: 'teams.view', link: '/teams/', note: 'A team’s tasks are those in the projects it works on. A task shared by several teams counts for each team, but only once in “All tasks”.' },
  person: { label: 'People', heading: 'Person', permission: 'users.view', link: '/users/', note: 'A task given to several people counts for each person, but only once in “All tasks”.' },
} as const;
const dateChoices = { due: 'Due date', created: 'Date created', completed: 'Date finished' } as const;
const countColumns = [
  ['total', 'Total'], ['done', 'Done'], ['open', 'Open'], ['overdue', 'Overdue'], ['cancelled', 'Cancelled'],
] as const;

type ReportGroup = keyof typeof groups;
type DateChoice = keyof typeof dateChoices;

function periodLabel(from: string, to: string): string {
  if (from && to) return `${formatCalendarDate(from)} to ${formatCalendarDate(to)}`;
  if (from) return `from ${formatCalendarDate(from)}`;
  return to ? `up to ${formatCalendarDate(to)}` : 'any time';
}

export function ReportsRoute() {
  const { user } = useAuth();
  const [group, setGroup] = useState<ReportGroup>('project');
  const [dateBy, setDateBy] = useState<DateChoice>('due');
  const [from, setFrom] = useState('');
  const [to, setTo] = useState('');
  const datesAreComplete = [from, to].every((date) => date === '' || isCalendarDate(date));
  const datesAreReversed = datesAreComplete && from !== '' && to !== '' && from > to;
  const filters: TaskReportFilters = { group, date_by: dateBy, ...(from ? { from } : {}), ...(to ? { to } : {}) };
  const report = useQuery({
    queryKey: ['tasks', 'report', user?.id, filters],
    queryFn: () => reportApi.tasks(filters),
    enabled: datesAreComplete && !datesAreReversed,
  });
  const download = useMutation({
    mutationFn: () => reportApi.exportTasks(filters),
    onSuccess: (file) => saveBlob(file, `tasks-by-${group}.csv`),
    onError: (error) => toast.error(getSafeErrorMessage(error)),
  });
  const { heading, label, link, note, permission } = groups[group];
  const canOpen = hasPermission(user, permission);

  function cells(row: ApiTaskReportRow) {
    return (
      <>
        {countColumns.map(([key]) => <TableCell className="text-right tabular-nums" key={key}>{row[key]}</TableCell>)}
        <TableCell>
          {row.completion === null ? <span className="text-muted-foreground">—</span> : (
            <div className="flex items-center gap-3">
              <Progress aria-label={`${row.name}: ${row.completion}% done`} className="min-w-20 flex-1" value={row.completion} />
              <span className="w-10 text-right tabular-nums">{row.completion}%</span>
            </div>
          )}
        </TableCell>
      </>
    );
  }

  return (
    <section aria-labelledby="reports-title" className="grid grid-cols-1 gap-4">
      <PageHeader>
        <div className="space-y-1">
          <h1 className="text-2xl font-semibold tracking-tight" id="reports-title">Reports</h1>
          <p className="text-sm text-muted-foreground">Results for the tasks you can see, by project, team or person.</p>
        </div>
        <Button disabled={!report.data || report.data.rows.length === 0 || download.isPending} onClick={() => download.mutate()} variant="outline">
          <Download aria-hidden="true" className="size-4" />{download.isPending ? 'Preparing file…' : 'Export CSV'}
        </Button>
      </PageHeader>

      <div className="grid items-end gap-3 rounded-xl border bg-card p-4 sm:grid-cols-2 lg:grid-cols-[repeat(4,minmax(0,1fr))_auto]">
        <label className="grid gap-2 text-sm font-medium">Show results by
          <ChoiceSelect aria-label="Show results by" onValueChange={(value) => setGroup(value as ReportGroup)} value={group}>
            {(Object.keys(groups) as ReportGroup[]).filter((key) => key !== 'team' || hasPermission(user, 'teams.view'))
              .map((key) => <ChoiceOption key={key} value={key}>{groups[key].label}</ChoiceOption>)}
          </ChoiceSelect>
        </label>
        <label className="grid gap-2 text-sm font-medium">Filter dates by
          <ChoiceSelect aria-label="Filter dates by" onValueChange={(value) => setDateBy(value as DateChoice)} value={dateBy}>
            {(Object.keys(dateChoices) as DateChoice[]).map((key) => <ChoiceOption key={key} value={key}>{dateChoices[key]}</ChoiceOption>)}
          </ChoiceSelect>
        </label>
        <div className="grid gap-2 text-sm font-medium"><label htmlFor="report-from">From</label><DateField aria-label="From" id="report-from" onValueChange={setFrom} value={from} /></div>
        <div className="grid gap-2 text-sm font-medium"><label htmlFor="report-to">To</label><DateField aria-label="To" id="report-to" onValueChange={setTo} value={to} /></div>
        <Button disabled={!from && !to} onClick={() => { setFrom(''); setTo(''); }} type="button" variant="ghost">Clear dates</Button>
      </div>
      {datesAreReversed ? <p className="text-sm text-destructive" role="alert">Choose an end date on or after the start date.</p> : null}
      {!datesAreComplete ? <p className="text-sm text-muted-foreground" role="status">Enter full dates as YYYY-MM-DD to update the report.</p> : null}

      {report.isLoading ? <LoadingState label="Loading report" /> : null}
      {report.isError ? <ErrorState description={getSafeErrorMessage(report.error)} onRetry={() => void report.refetch()} title="Could not load the report" /> : null}
      {report.data && !report.isError ? (
        <>
          <OverviewMetrics label="Report overview" metrics={[
            { title: 'All tasks', description: 'Each task counted once', value: report.data.totals.total, icon: ListTodo, color: 'text-primary' },
            { title: 'Done', description: 'Finished tasks', value: report.data.totals.done, icon: CircleCheck, color: 'text-info' },
            { title: 'Overdue', description: 'Open and past their due date', value: report.data.totals.overdue, icon: TriangleAlert, color: 'text-warning' },
            { title: 'Percent done', description: 'Cancelled tasks left out', value: report.data.totals.completion ?? undefined, icon: Percent, color: 'text-success' },
          ]} />
          {report.data.rows.length === 0 ? <EmptyState title="No tasks match these dates." /> : (
            <div className="min-w-0 overflow-hidden rounded-xl border bg-card">
              <div className="border-b px-4 py-3">
                <h2 className="font-semibold">{label}</h2>
                <p className="text-sm text-muted-foreground">{dateChoices[dateBy]}: {periodLabel(from, to)}{note ? `. ${note}` : ''}</p>
              </div>
              <Table aria-label={`Task results by ${heading.toLowerCase()}`} className="min-w-[48rem]">
                <TableHeader>
                  <TableRow>
                    <TableHead>{heading}</TableHead>
                    {countColumns.map(([key, title]) => <TableHead className="text-right" key={key}>{title}</TableHead>)}
                    <TableHead className="w-48">Percent done</TableHead>
                  </TableRow>
                </TableHeader>
                <TableBody>
                  {report.data.rows.map((row) => (
                    <TableRow key={row.id ?? 'none'}>
                      <TableCell className="max-w-72 font-medium wrap-anywhere">
                        {row.id === null ? <span className="text-muted-foreground">{row.name}</span>
                          : canOpen ? <Link className="hover:underline" to={link + row.id}>{row.name}</Link> : row.name}
                      </TableCell>
                      {cells(row)}
                    </TableRow>
                  ))}
                </TableBody>
                <TableFooter><TableRow><TableCell>{report.data.totals.name}</TableCell>{cells(report.data.totals)}</TableRow></TableFooter>
              </Table>
            </div>
          )}
        </>
      ) : null}
    </section>
  );
}
