import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { AppointmentsRoute } from '@/features/appointments/AppointmentsRoute';
import { apiClient } from '@/services/api/apiClient';

const { authMock } = vi.hoisted(() => ({ authMock: vi.fn() }));
vi.mock('@/features/auth/auth-hooks', () => ({ useAuth: authMock }));

function booking(uuid: string, title: string, start: string, end: string, status = 'scheduled') {
  return { uuid, title, description: null, organizer: { id: 1, name: 'Amina' }, start_time: start, end_time: end, timezone: 'UTC', status };
}

function renderCalendar(view: string) {
  return render(
    <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
      <MemoryRouter initialEntries={[`/appointments?view=${view}`]}><AppointmentsRoute /></MemoryRouter>
    </QueryClientProvider>,
  );
}

function day(date: string) {
  const cell = document.querySelector(`li > time[datetime="${date}"]`)?.parentElement;
  if (!cell) throw new Error(`${date} is not on screen`);
  return within(cell);
}

beforeEach(() => {
  vi.useFakeTimers({ toFake: ['Date'], now: new Date('2027-01-13T09:00:00Z') });
  authMock.mockReturnValue({ user: { id: 1, timezone: 'Africa/Nairobi', roles: [], permissions: ['appointments.view'] } });
});
afterEach(() => { vi.useRealTimers(); vi.restoreAllMocks(); });

describe('AppointmentCalendar', () => {
  it('places bookings on their days in the account time zone and loads every page', async () => {
    const pages = [
      // 22:00 UTC on the 12th is 01:00 on the 13th in Nairobi; the trip ends at midnight on the 16th there.
      [booking('late', 'Late call', '2027-01-12T22:00:00Z', '2027-01-12T23:00:00Z'), booking('trip', 'Site visit', '2027-01-14T08:00:00Z', '2027-01-15T21:00:00Z')],
      [booking('last', 'Wrap up', '2027-01-31T08:00:00Z', '2027-01-31T09:00:00Z')],
    ];
    const get = vi.spyOn(apiClient, 'get').mockImplementation(async (_path, config) => {
      const { page } = config?.params as { page: number };
      return { data: { data: pages[page - 1], meta: { last_page: 2 } } };
    });
    renderCalendar('month');

    expect(await screen.findByRole('heading', { name: 'January 2027' })).toBeInTheDocument();
    expect(await screen.findByRole('button', { name: /Wrap up/ })).toBeInTheDocument();
    expect(day('2027-01-13').getByRole('button', { name: /Late call/ })).toBeInTheDocument();
    expect(day('2027-01-12').queryByRole('button')).not.toBeInTheDocument();
    expect(day('2027-01-15').getByRole('button', { name: /Continues Site visit/ })).toBeInTheDocument();
    expect(day('2027-01-16').queryByRole('button')).not.toBeInTheDocument();
    expect(get).toHaveBeenCalledTimes(2);
    expect(get).toHaveBeenCalledWith('/appointments/calendar', expect.objectContaining({
      params: expect.objectContaining({ from: '2026-12-27T21:00:00Z', to: '2027-01-31T21:00:00Z' }),
    }));
  });

  it('opens the week of a busy day and shows the chosen booking', async () => {
    const items = [1, 2, 3, 4].map((hour) => booking(`b${hour}`, `Booking ${hour}`, `2027-01-20T0${hour}:00:00Z`, `2027-01-20T0${hour}:30:00Z`));
    vi.spyOn(apiClient, 'get').mockImplementation(async (path) => ({
      data: path === '/appointments/calendar' ? { data: items, meta: { last_page: 1 } } : { data: { ...items[3], participants: [] } },
    }));
    renderCalendar('month');

    fireEvent.click(await screen.findByRole('button', { name: '+2 more' }));
    expect(screen.getByRole('button', { name: 'Week' })).toHaveAttribute('aria-pressed', 'true');
    fireEvent.click(await screen.findByRole('button', { name: /Booking 4/ }));

    expect(await screen.findByRole('dialog', { name: 'Booking 4' })).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Close' }));
    await waitFor(() => expect(screen.getByRole('button', { name: 'Week' })).toHaveAttribute('aria-pressed', 'true'));
    fireEvent.click(screen.getByRole('button', { name: 'Next week' }));
    await waitFor(() => expect(document.querySelector('time[datetime="2027-01-31"]')).toBeInTheDocument());
    expect(document.querySelector('time[datetime="2027-01-24"]')).not.toBeInTheDocument();
  });

  it('shows who replied, sends a reply and returns to the month after deleting', async () => {
    const meeting = {
      ...booking('b1', 'Design review', '2027-01-20T08:00:00Z', '2027-01-20T09:00:00Z'),
      description: 'Bring the sketches', meeting_link: 'https://meet.example.test/review', capabilities: { update: true, delete: true },
      participants: [{ user_id: 1, name: 'Amina', status: 'pending' }, { user_id: 2, name: 'Bashir', status: 'accepted' }],
    };
    vi.spyOn(apiClient, 'get').mockImplementation(async (path) => ({
      data: path === '/appointments/calendar' ? { data: [meeting], meta: { last_page: 1 } } : { data: meeting },
    }));
    const request = vi.spyOn(apiClient, 'request').mockResolvedValue({ data: { data: {} } });
    renderCalendar('month&appointment=b1');

    const details = within(await screen.findByRole('dialog', { name: 'Design review' }));
    expect(details.getByText('Africa/Nairobi time').parentElement).toHaveTextContent(/11:00.*12:00/);
    expect(details.getByRole('link', { name: 'Join meeting' })).toHaveAttribute('href', meeting.meeting_link);
    expect(details.getAllByRole('listitem').map((person) => person.textContent)).toEqual(['AAminaNo reply yet', 'BBashirAccepted']);
    fireEvent.click(details.getByRole('button', { name: 'Accept' }));
    await waitFor(() => expect(request).toHaveBeenCalledWith({ url: '/appointments/b1/rsvp', method: 'put', data: { status: 'accepted' } }));

    fireEvent.click(details.getByRole('button', { name: 'Delete appointment' }));
    fireEvent.click(within(await screen.findByRole('alertdialog')).getByRole('button', { name: 'Delete appointment' }));
    await waitFor(() => expect(screen.queryByRole('dialog', { name: 'Design review' })).not.toBeInTheDocument());
    expect(request).toHaveBeenLastCalledWith(expect.objectContaining({ url: '/appointments/b1', method: 'delete' }));
    expect(await screen.findByRole('button', { name: 'Month' })).toHaveAttribute('aria-pressed', 'true');
  });
});
