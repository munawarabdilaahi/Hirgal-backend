import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { OverviewMetrics } from '@/components/layout/OverviewMetrics';
import { CalendarDays, CircleCheck, Clock } from 'lucide-react';
import { SearchInput } from '@/components/ui/search-input';
import { DateField } from '@/components/ui/date-field';
import { DateTimeField } from '@/components/ui/date-time-field';
import { ActionConfirmation } from '@/components/ui/action-confirmation';
import { FormDialog, FormDialogActions } from '@/components/ui/form-dialog';
import { EmptyState } from '@/components/feedback/EmptyState';
import { ChoiceOption, ChoiceSelect } from '@/components/ui/choice-select';
import { PageHeader } from '@/components/layout/primitives';
import { WorkStatusBadge } from '@/components/ui/work-status-badge';
import { isCalendarDate } from '@/lib/calendar-date';
import { cn } from '@/lib/utils';
import { formatZonedTime, startOfDay, timeZoneLabel } from '@/lib/zoned-time';
import { useRef, useState, type FormEvent } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { toast } from 'sonner';
import { useSearchParams } from 'react-router-dom';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Pagination } from '@/components/ui/pagination';
import { ErrorState } from '@/components/feedback/ErrorState';
import { LoadingState } from '@/components/feedback/LoadingState';
import { useAuth } from '@/features/auth/auth-hooks';
import { hasPermission } from '@/features/auth/permissions';
import { getApiValidationErrors, getSafeErrorMessage } from '@/features/auth/auth-validation';
import { apiClient } from '@/services/api/apiClient';
import { projectApi } from '@/services/api/projectApi';
import { teamApi } from '@/services/api/teamApi';
import { AppointmentDetailsDialog } from './AppointmentDetailsDialog';
import { AppointmentCalendar, type CalendarView } from './AppointmentCalendar';
import { DirectoryUserPicker } from '@/features/users/DirectoryUserPicker';
import type { ApiDirectoryUser, ApiPaginatedResponse, ApiSuccess, ApiUser } from '@/services/api/contracts';

export interface Appointment {
  uuid: string;
  title: string;
  description: string | null;
  organizer: { id: number; name: string };
  start_time: string;
  end_time: string;
  timezone: string;
  status: string;
  context?: { type: string };
  meeting_link?: string | null;
  location_address?: string | null;
  capabilities?: { update: boolean; delete: boolean };
  participants?: { user_id: number; name?: string; status: string }[];
}

function upcomingRange(timeZone: string) {
  const today = formatZonedTime(Date.now(), timeZone).slice(0, 10);
  const end = new Date(`${today}T00:00:00Z`);
  end.setUTCDate(end.getUTCDate() + 30);
  return { from: today, to: end.toISOString().slice(0, 10) };
}

const views = { list: 'List', month: 'Month', week: 'Week' } as const;

function formatDateTime(value: string, timeZone: string) {
  return new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short', timeZone }).format(new Date(value));
}

export function AppointmentsRoute() {
  const { user } = useAuth();
  return <AppointmentsView user={user} />;
}

export function BookingCreateDialog({ user, onClose }: { user: ApiUser; onClose: () => void }) {
  return <AppointmentsView user={user} closeCreateDialog={onClose} />;
}

function AppointmentsView({ user, closeCreateDialog }: { user: ApiUser | null; closeCreateDialog?: () => void }) {
  const queryClient = useQueryClient();
  const timeZone = user?.timezone || 'UTC';
  const deviceTimeZone = Intl.DateTimeFormat().resolvedOptions().timeZone;
  const [status, setStatus] = useState('');
  const [confirmation, setConfirmation] = useState<'cancel' | 'delete' | null>(null);
  const [range, setRange] = useState(() => upcomingRange(timeZone));
  const [rangeError, setRangeError] = useState<string | null>(null);
  const [page, setPage] = useState(1);
  const [searchParams, setSearchParams] = useSearchParams();
  const selected = closeCreateDialog ? null : searchParams.get('appointment');
  const detailTrigger = useRef<Element | null>(null);
  const pageTitle = useRef<HTMLHeadingElement>(null);
  const requestedView = searchParams.get('view');
  const view: keyof typeof views = requestedView === 'month' || requestedView === 'week' ? requestedView : 'list';
  const [calendarDate, setCalendarDate] = useState(() => formatZonedTime(Date.now(), timeZone).slice(0, 10));
  const [inviteOpen, setInviteOpen] = useState(false);
  const [editing, setEditing] = useState(() => !selected && (Boolean(closeCreateDialog) || searchParams.get('new') === '1') && hasPermission(user, 'appointments.create'));
  const [context, setContext] = useState('personal');
  const [contextSearch, setContextSearch] = useState('');
  const [invitee, setInvitee] = useState<ApiDirectoryUser | null>(null);
  const [conflict, setConflict] = useState(false);
  const appointments = useQuery({
    queryKey: ['appointments', 'calendar', range, timeZone, page, status],
    enabled: !closeCreateDialog && view === 'list',
    queryFn: async () => (await apiClient.get<ApiPaginatedResponse<Appointment>>('/appointments/calendar', {
      params: { from: startOfDay(range.from, timeZone), to: startOfDay(range.to, timeZone), status: status || undefined, page },
    })).data,
  });
  const detail = useQuery({
    queryKey: ['appointments', selected],
    queryFn: async () => (await apiClient.get<ApiSuccess<Appointment>>(`/appointments/${selected}`)).data.data,
    enabled: selected !== null,
  });
  const closeEditor = () => {
    setEditing(false);
    if (closeCreateDialog) { closeCreateDialog(); return; }
    if (searchParams.has('new')) setSearchParams((current) => {
      const next = new URLSearchParams(current);
      next.delete('new');
      return next;
    }, { replace: true });
  };
  const mutation = useMutation({
    mutationFn: ({ url, method, data }: { url: string; method: 'post' | 'put' | 'delete'; data?: Record<string, unknown> }) =>
      apiClient.request<ApiSuccess<{ conflicts?: { has_conflicts: boolean } }>>({ url, method, data }),
    onSuccess: async ({ data }, { method }) => {
      setConflict(data.data?.conflicts?.has_conflicts === true);
      closeEditor();
      await queryClient.invalidateQueries({
        queryKey: ['appointments'],
        // A deleted booking can no longer be loaded.
        predicate: ({ queryKey }) => method !== 'delete' || queryKey[1] !== selected,
      });
    },
  });
  const appointment = detail.data;
  const bookingTimeZone = appointment?.timezone ?? timeZone;
  const projects = useQuery({
    queryKey: ['projects', 'appointment-picker', contextSearch],
    queryFn: () => projectApi.list({ search: contextSearch, page: 1, per_page: 20 }),
    enabled: editing && !selected && context === 'project' && hasPermission(user, 'projects.view'),
  });
  const teams = useQuery({
    queryKey: ['teams', 'appointment-picker', contextSearch],
    queryFn: () => teamApi.list({ search: contextSearch, page: 1, per_page: 20 }),
    enabled: editing && !selected && context === 'team' && hasPermission(user, 'teams.view'),
  });

  const mutationError = mutation.isError ? Object.values(getApiValidationErrors(mutation.error)).join(' ') || getSafeErrorMessage(mutation.error) : null;

  function showDetails(uuid: string | null) {
    setSearchParams((current) => {
      const params = new URLSearchParams(current);
      if (uuid) params.set('appointment', uuid); else params.delete('appointment');
      return params;
    }, { replace: uuid === null });
  }

  function openDetails(uuid: string) {
    detailTrigger.current = document.activeElement;
    setInvitee(null);
    setConflict(false);
    mutation.reset();
    showDetails(uuid);
  }

  function showView(next: keyof typeof views) {
    setSearchParams((current) => {
      const params = new URLSearchParams(current);
      if (next === 'list') params.delete('view'); else params.set('view', next);
      return params;
    }, { replace: true });
  }

  function showCalendar(next: CalendarView, date: string) {
    setCalendarDate(date);
    if (next !== view) showView(next);
  }

  function save(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const fields = new FormData(event.currentTarget);
    const data = Object.fromEntries(fields);
    mutation.mutate({
      url: appointment ? `/appointments/${appointment.uuid}` : '/appointments',
      method: appointment ? 'put' : 'post',
      data,
    }, { onSuccess: () => toast.success(appointment ? 'Appointment updated.' : 'Appointment booked.') });
  }

  const bookingForm = editing && (
        <FormDialog title={appointment ? "Edit appointment" : "Schedule an appointment"} description="Set the booking details and time." pending={mutation.isPending} onClose={closeEditor}>
        <form key={selected ?? 'new'} className="grid gap-4" onSubmit={save}>
          {!selected && (
            <>
              <label>Context
                <ChoiceSelect aria-label="Context" value={context} onValueChange={(nextValue) => { setContext(nextValue); setContextSearch(''); }}>
                  <ChoiceOption value="personal">Personal</ChoiceOption>
                  {hasPermission(user, 'projects.view') && <ChoiceOption value="project">Project</ChoiceOption>}
                  {hasPermission(user, 'teams.view') && <ChoiceOption value="team">Team</ChoiceOption>}
                </ChoiceSelect>
              </label>
              {context !== 'personal' && (
                <>
                  <SearchInput aria-label={`Search ${context}s`} placeholder={`Search ${context}s`} value={contextSearch} onChange={(event) => setContextSearch(event.target.value)} />
                  <ChoiceSelect key={context} name={`${context}_uuid`} aria-label={`Choose ${context}`} required>
                    <ChoiceOption value="">Choose {context}</ChoiceOption>
                    {(context === 'project' ? projects.data : teams.data)?.data.map((item) => (
                      <ChoiceOption key={item.uuid} value={item.uuid}>{item.name}</ChoiceOption>
                    ))}
                  </ChoiceSelect>
                  {(context === 'project' ? projects.isPending : teams.isPending) && <LoadingState label={`Loading ${context}s`} layout="inline" />}
                  {(context === 'project' ? projects.isError : teams.isError) && <p role="alert">The available contexts could not be loaded.</p>}
                </>
              )}
            </>
          )}
          <label>Title<Input name="title" defaultValue={appointment?.title} maxLength={255} required /></label>
          <label>Description<Input name="description" defaultValue={appointment?.description ?? ''} /></label>
          <input type="hidden" name="timezone" value={bookingTimeZone} />
          <DateTimeField label="Starts at" name="start_time" timeZone={bookingTimeZone} defaultValue={appointment?.start_time} />
          <DateTimeField label="Ends at" name="end_time" timeZone={bookingTimeZone} defaultValue={appointment?.end_time} />
          <p className="text-sm text-muted-foreground">
            Times are in {timeZoneLabel(bookingTimeZone)}, {appointment ? 'the time zone of this booking.' : 'the time zone in your account preferences.'}
            {!appointment && deviceTimeZone !== bookingTimeZone && ` This device is set to ${timeZoneLabel(deviceTimeZone)}.`}
          </p>
          {mutationError && <p role="alert" className="text-sm text-destructive">{mutationError}</p>}
          <FormDialogActions pending={mutation.isPending} submitLabel="Save appointment" />
        </form>
        </FormDialog>
      );
  if (closeCreateDialog) return bookingForm;

  return (
    <section className="grid grid-cols-1 gap-4">
      <PageHeader>
        <h1 className="text-2xl font-semibold tracking-tight outline-none" ref={pageTitle} tabIndex={-1}>Appointments</h1>
        {hasPermission(user, 'appointments.create') && (
          <Button onClick={() => { setContext('personal'); setContextSearch(''); setEditing(true); mutation.reset(); }}>Add booking</Button>
        )}
      </PageHeader>
      <div aria-label="Appointment view" className="inline-flex w-fit rounded-md bg-muted p-1" role="group">
        {(Object.keys(views) as (keyof typeof views)[]).map((key) => (
          <Button aria-pressed={view === key} className={cn('h-8', view === key && 'bg-background shadow-sm hover:bg-background')} key={key} onClick={() => showView(key)} size="sm" variant="ghost">{views[key]}</Button>
        ))}
      </div>
      {view === 'list' && appointments.data ? <OverviewMetrics label="Appointment overview" metrics={[
        { title: 'Matching appointments', description: 'In the selected date range', icon: CalendarDays, color: 'text-primary', value: appointments.data.meta.total },
        { title: 'Scheduled', description: 'On this page', icon: Clock, color: 'text-info', value: appointments.data.data.filter((item) => item.status === 'scheduled').length },
        { title: 'Confirmed', description: 'On this page', icon: CircleCheck, color: 'text-success', value: appointments.data.data.filter((item) => item.status === 'confirmed').length },
      ]} /> : null}

      {conflict && !selected && <p role="status">Saved with a scheduling conflict. Review participant availability.</p>}
      {!editing && !selected && mutationError && <p role="alert">{mutationError}</p>}
      <form className={cn('flex flex-wrap items-end gap-3', view === 'list' && 'rounded-xl border bg-card p-4')} onSubmit={(event) => {
        event.preventDefault();
        const fields = new FormData(event.currentTarget);
        const from = String(fields.get('from'));
        const to = String(fields.get('to'));
        const duration = isCalendarDate(from) && isCalendarDate(to)
          ? Date.parse(startOfDay(to, timeZone)) - Date.parse(startOfDay(from, timeZone)) : NaN;
        if (!Number.isFinite(duration) || duration <= 0 || duration > 90 * 86_400_000) {
          setRangeError('Choose an end date after the start date and a range of at most 90 days.');
          return;
        }
        setRangeError(null);
        setRange({ from, to });
        setPage(1);
      }}>
        {view === 'list' ? <>
        <div className="grid gap-2"><label htmlFor="appointment-from">From</label><DateField id="appointment-from" aria-label="From" name="from" defaultValue={range.from} required /></div>
        <div className="grid gap-2"><label htmlFor="appointment-to">Until</label><DateField id="appointment-to" aria-label="Until" name="to" defaultValue={range.to} required /></div>
        </> : null}
        <label className="grid gap-2 text-sm font-medium">Status
          <ChoiceSelect value={status} onValueChange={(nextValue) => { setStatus(nextValue); setPage(1); }}>
            <ChoiceOption value="">All statuses</ChoiceOption>
            <ChoiceOption value="scheduled">Scheduled</ChoiceOption><ChoiceOption value="confirmed">Confirmed</ChoiceOption>
            <ChoiceOption value="completed">Completed</ChoiceOption><ChoiceOption value="cancelled">Cancelled</ChoiceOption>
          </ChoiceSelect>
        </label>
        {view === 'list' ? <Button type="submit" variant="outline">Show date range</Button> : null}
      </form>
      {view !== 'list' ? <AppointmentCalendar date={calendarDate} onOpen={openDetails} onShow={showCalendar} status={status} timeZone={timeZone} view={view} /> : null}
      {view === 'list' && rangeError && <p role="alert" className="text-sm text-destructive">{rangeError}</p>}
      {view === 'list' && appointments.isPending && <LoadingState label="Loading appointments" />}
      {view === 'list' && appointments.isError && <ErrorState title="Could not load appointments" description={getSafeErrorMessage(appointments.error)} onRetry={() => void appointments.refetch()} />}
      {view === 'list' && appointments.data && (
        <>
          {appointments.data.data.length === 0 && <EmptyState title="No appointments in this range." />}
          {appointments.data.data.length > 0 && (
            <div className="min-w-0 overflow-hidden rounded-xl border bg-card">
              <Table aria-label="Appointments" className="min-w-[32rem]">
                <TableHeader><TableRow><TableHead>Appointment</TableHead><TableHead>Starts</TableHead><TableHead>Status</TableHead></TableRow></TableHeader>
                <TableBody>
                  {appointments.data.data.map((item) => (
                    <TableRow key={item.uuid}>
                      <TableCell>
                        <Button className="h-auto max-w-full justify-start text-left whitespace-normal wrap-anywhere" variant="ghost" onClick={() => openDetails(item.uuid)}>{item.title}</Button>
                      </TableCell>
                      <TableCell className="whitespace-nowrap"><time dateTime={item.start_time}>{formatDateTime(item.start_time, timeZone)}</time></TableCell>
                      <TableCell><WorkStatusBadge status={item.status} /></TableCell>
                    </TableRow>
                  ))}
                </TableBody>
              </Table>
            </div>
          )}
          <Pagination currentPage={page} totalPages={appointments.data.meta.last_page} onPageChange={setPage} />
        </>
      )}
      {selected && (
        <AppointmentDetailsDialog appointment={appointment} canInvite={hasPermission(user, 'users.view_directory')}
          error={!editing && !inviteOpen && !confirmation ? mutationError : null} loadError={detail.error}
          notice={conflict ? 'Saved with a scheduling conflict. Review participant availability.' : null}
          onCancel={() => { mutation.reset(); setConfirmation('cancel'); }}
          onClose={() => { setConflict(false); mutation.reset(); showDetails(null); }}
          onDelete={() => { mutation.reset(); setConfirmation('delete'); }}
          onEdit={() => { mutation.reset(); setEditing(true); }}
          onInvite={() => { mutation.reset(); setInvitee(null); setInviteOpen(true); }}
          onReply={(reply) => mutation.mutate({ url: `/appointments/${selected}/rsvp`, method: 'put', data: { status: reply } })}
          onRestoreFocus={() => {
            const trigger = detailTrigger.current;
            (trigger instanceof HTMLElement && trigger.isConnected ? trigger : pageTitle.current)?.focus();
            detailTrigger.current = null;
          }}
          onRetry={() => void detail.refetch()} pending={mutation.isPending} timeZone={timeZone} userId={user?.id} />
      )}
      {selected && confirmation && (
        <ActionConfirmation
          title={confirmation === 'cancel' ? 'Cancel this appointment?' : 'Delete this appointment?'}
          description={confirmation === 'cancel' ? 'The booking will be marked cancelled.' : 'The booking will be removed from your appointments.'}
          action={confirmation === 'cancel' ? 'Cancel appointment' : 'Delete appointment'} cancelLabel="Keep appointment"
          pending={mutation.isPending} error={mutationError}
          onCancel={() => { mutation.reset(); setConfirmation(null); }}
          onConfirm={() => mutation.mutate(
            confirmation === 'cancel' ? { url: `/appointments/${selected}/cancel`, method: 'post' }
              : { url: `/appointments/${selected}`, method: 'delete' },
            { onSuccess: () => {
              if (confirmation === 'delete') {
                setPage(1);
                showDetails(null);
              }
              setConfirmation(null);
            } },
          )}
        />
      )}
      {selected && inviteOpen && (
        <FormDialog title="Invite participant" description="Choose a person to invite to this appointment." pending={mutation.isPending} onClose={() => setInviteOpen(false)}>
          <form className="grid gap-4" onSubmit={(event) => {
            event.preventDefault();
            if (invitee) {
              mutation.mutate({
                url: `/appointments/${selected}/participants`,
                method: 'post',
                data: { user_id: invitee.id },
              }, { onSuccess: () => { setInvitee(null); setInviteOpen(false); } });
            }
          }}>
            <DirectoryUserPicker ariaLabel="Choose participant" enabled excludeIds={appointment?.participants?.map((person) => person.user_id) ?? []} selectedId={String(invitee?.id ?? '')} selectedUser={invitee} onSelect={setInvitee} />
            {mutationError && <p role="alert" className="text-sm text-destructive">{mutationError}</p>}
            <FormDialogActions pending={mutation.isPending} submitDisabled={!invitee} submitLabel="Invite participant" />
          </form>
        </FormDialog>
      )}
      {bookingForm}
    </section>
  );
}
