import type { ReactNode } from 'react';
import { ExternalLink, Pencil, UserPlus } from 'lucide-react';
import { ErrorState } from '@/components/feedback/ErrorState';
import { LoadingState } from '@/components/feedback/LoadingState';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { UserIdentity } from '@/components/ui/user-identity';
import { WorkStatusBadge } from '@/components/ui/work-status-badge';
import { getSafeErrorMessage } from '@/features/auth/auth-validation';
import { capitalize } from '@/lib/utils';
import { timeZoneLabel } from '@/lib/zoned-time';
import type { Appointment } from './AppointmentsRoute';

export type AppointmentReply = 'accepted' | 'tentative' | 'declined';

const replies: { status: AppointmentReply; label: string }[] = [
  { status: 'accepted', label: 'Accept' },
  { status: 'tentative', label: 'Tentative' },
  { status: 'declined', label: 'Decline' },
];
const replyLabels: Record<string, string> = { pending: 'No reply yet', accepted: 'Accepted', tentative: 'Tentative', declined: 'Declined' };

function Fact({ label, children }: { label: string; children: ReactNode }) {
  return (
    <div className="min-w-0">
      <dt className="mb-1 text-xs text-muted-foreground">{label}</dt>
      <dd className="wrap-anywhere">{children}</dd>
    </div>
  );
}

export function AppointmentDetailsDialog({ appointment, canInvite, error, loadError, notice, onCancel, onClose, onDelete, onEdit, onInvite, onReply, onRestoreFocus, onRetry, pending, timeZone, userId }: {
  appointment: Appointment | undefined;
  canInvite: boolean;
  error: string | null;
  loadError: unknown;
  notice: string | null;
  onCancel: () => void;
  onClose: () => void;
  onDelete: () => void;
  onEdit: () => void;
  onInvite: () => void;
  onReply: (status: AppointmentReply) => void;
  onRestoreFocus: () => void;
  onRetry: () => void;
  pending: boolean;
  timeZone: string;
  userId: number | undefined;
}) {
  const active = appointment?.status === 'scheduled' || appointment?.status === 'confirmed';
  const canUpdate = active && appointment?.capabilities?.update === true;
  const participants = appointment?.participants ?? [];
  const ownReply = participants.find((person) => person.user_id === userId)?.status;
  const period = new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short', timeZone });

  return (
    <Dialog open onOpenChange={(open) => { if (!open) onClose(); }}>
      <DialogContent className="max-w-2xl grid-rows-[auto_minmax(0,1fr)] gap-0 overflow-hidden p-0" id="appointment-details"
        onCloseAutoFocus={(event) => { event.preventDefault(); onRestoreFocus(); }}>
        <DialogHeader className="border-b px-5 py-4 pr-12 sm:px-6 sm:pr-12">
          <DialogTitle className="text-section-title wrap-anywhere">{appointment?.title ?? 'Appointment details'}</DialogTitle>
          <DialogDescription>{appointment ? `${capitalize(appointment.context?.type ?? 'personal')} appointment` : 'View the booking and available actions.'}</DialogDescription>
        </DialogHeader>
        <div className="min-h-0 overflow-y-auto overscroll-contain px-5 py-5 sm:px-6">
          {!appointment && (loadError
            ? <ErrorState description={getSafeErrorMessage(loadError)} onRetry={onRetry} title="Could not load appointment" />
            : <LoadingState label="Loading appointment details" layout="list" rows={2} />)}
          {appointment && (
            <div className="space-y-5">
              <div className="flex flex-wrap items-center gap-2 border-b pb-4 empty:hidden">
                {canUpdate && <Button onClick={onEdit} size="sm" variant="outline"><Pencil aria-hidden="true" className="size-4" />Edit appointment</Button>}
                {canUpdate && canInvite && <Button onClick={onInvite} size="sm" variant="outline"><UserPlus aria-hidden="true" className="size-4" />Invite participant</Button>}
                {canUpdate && <Button className="text-destructive hover:text-destructive sm:ml-auto" onClick={onCancel} size="sm" variant="ghost">Cancel appointment</Button>}
                {appointment.capabilities?.delete && <Button aria-label="Delete appointment" className="text-destructive hover:text-destructive" onClick={onDelete} size="sm" variant="ghost">Delete</Button>}
              </div>
              {notice && <p className="text-sm text-muted-foreground" role="status">{notice}</p>}
              {error && <p className="text-sm text-destructive" role="alert">{error}</p>}

              <dl className="grid gap-x-4 gap-y-4 rounded-xl border bg-card p-4 text-sm sm:grid-cols-2">
                <Fact label="When">
                  <span className="font-medium">{period.formatRange(new Date(appointment.start_time), new Date(appointment.end_time))}</span>
                  <span className="block text-xs text-muted-foreground">{timeZoneLabel(timeZone)} time</span>
                </Fact>
                <Fact label="Status"><WorkStatusBadge status={appointment.status} /></Fact>
                <Fact label="Organizer">{appointment.organizer.name}</Fact>
                {appointment.location_address && <Fact label="Place">{appointment.location_address}</Fact>}
                {appointment.meeting_link && <Fact label="Online meeting">
                  {/^https?:\/\//i.test(appointment.meeting_link)
                    ? <a className="inline-flex items-center gap-1 font-medium text-primary hover:underline" href={appointment.meeting_link} rel="noopener noreferrer" target="_blank">Join meeting<ExternalLink aria-hidden="true" className="size-3.5" /></a>
                    : appointment.meeting_link}
                </Fact>}
              </dl>

              {ownReply && active && (
                <section aria-labelledby="appointment-reply" className="flex flex-wrap items-center justify-between gap-2">
                  <h3 className="text-sm font-semibold" id="appointment-reply">Will you attend?</h3>
                  <div className="flex flex-wrap gap-2">
                    {replies.map(({ status, label }) => (
                      <Button aria-pressed={ownReply === status} disabled={pending} key={status} onClick={() => onReply(status)} size="sm" variant={ownReply === status ? 'default' : 'outline'}>{label}</Button>
                    ))}
                  </div>
                </section>
              )}

              {appointment.description && (
                <section aria-labelledby="appointment-description" className="space-y-1.5">
                  <h3 className="text-sm font-semibold" id="appointment-description">Description</h3>
                  <p className="text-sm whitespace-pre-wrap text-muted-foreground wrap-anywhere">{appointment.description}</p>
                </section>
              )}

              <section aria-labelledby="appointment-participants" className="space-y-2">
                <h3 className="text-sm font-semibold" id="appointment-participants">Participants{participants.length > 0 ? ` (${participants.length})` : ''}</h3>
                {participants.length === 0 ? <p className="text-sm text-muted-foreground">No one has been invited yet.</p> : (
                  <ul className="divide-y rounded-xl border bg-card">
                    {participants.map((person) => (
                      <li className="flex items-center justify-between gap-3 px-4 py-2.5" key={person.user_id}>
                        <UserIdentity name={person.name ?? 'Participant'} />
                        <span className="shrink-0 text-xs text-muted-foreground">{replyLabels[person.status] ?? capitalize(person.status)}</span>
                      </li>
                    ))}
                  </ul>
                )}
              </section>
            </div>
          )}
        </div>
      </DialogContent>
    </Dialog>
  );
}
