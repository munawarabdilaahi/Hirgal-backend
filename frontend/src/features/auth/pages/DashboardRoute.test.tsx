import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { DashboardRoute } from '@/features/auth/pages/DashboardRoute';
import { apiClient } from '@/services/api/apiClient';
import type { ApiDashboardSummary, ApiUser } from '@/services/api/contracts';

const { authMock } = vi.hoisted(() => ({ authMock: vi.fn() }));
vi.mock('@/features/auth/auth-hooks', () => ({ useAuth: authMock }));

const baseUser: ApiUser = {
  id: 8,
  name: 'Amina Noor',
  email: 'amina@example.test',
  account_status: 'active',
  avatar_url: null,
  timezone: 'Africa/Nairobi',
  profile: {
    id: 8,
    phone: null,
    job_title: 'Designer',
    department: 'Product',
    bio: null,
    notification_preferences: {},
    theme_preference: 'system',
    locale: 'en',
    date_format: 'Y-m-d',
    time_format: '24h',
    created_at: null,
    updated_at: null,
  },
  roles: [],
  permissions: [],
};

function renderDashboard() {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  return render(
    <QueryClientProvider client={client}>
      <MemoryRouter><DashboardRoute /></MemoryRouter>
    </QueryClientProvider>,
  );
}

afterEach(() => vi.restoreAllMocks());

describe('DashboardRoute', () => {
  it('preserves account shortcuts and does not request data without permission', () => {
    authMock.mockReturnValue({ user: { ...baseUser, permissions: ['users.view_directory'] } });
    const get = vi.spyOn(apiClient, 'get');

    renderDashboard();

    expect(screen.getByRole('heading', { name: "Today’s Workspace Agenda" })).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Manage profile' })).toHaveAttribute('href', '/profile');
    expect(screen.getByRole('link', { name: 'People & access' })).toHaveAttribute('href', '/users');
    expect(screen.queryByRole('region', { name: 'Workspace overview' })).not.toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Add task' })).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Add booking' })).not.toBeInTheDocument();
    expect(get).not.toHaveBeenCalled();
  });

  it('shows every count and chart from one summary request', async () => {
    authMock.mockReturnValue({
      user: { ...baseUser, permissions: ['projects.view', 'tasks.view', 'tasks.create', 'appointments.view', 'appointments.create'] },
    });
    const summary: ApiDashboardSummary = {
      today: '2027-01-14',
      active_projects: 12,
      tasks: {
        by_status: { backlog: 0, todo: 2, in_progress: 1, in_review: 4, done: 9, cancelled: 1 },
        due_today: 3,
        overdue: 6,
        overdue_by_age: { week: 1, month: 2, older: 3 },
        deadlines: [11, 12, 13, 14, 15, 16, 17].map((day) => ({ date: `2027-01-${day}`, count: day === 14 ? 3 : 0 })),
        weekly_completed: [{ week_start: '2027-01-04', count: 5 }, { week_start: '2027-01-11', count: 2 }],
        needs_action: [
          { uuid: 'late', title: 'Close feedback', status: 'in_progress', due_date: '2027-01-13', project: 'Workspace refresh' },
          { uuid: 'review', title: 'Review copy', status: 'in_review', due_date: '2027-01-14', project: null },
        ],
      },
    };
    const get = vi.spyOn(apiClient, 'get').mockImplementation(async (path, config) => {
      if (path === '/dashboard/summary') return { data: { data: summary } };
      const params = config?.params as { status?: string } | undefined;
      const start = new Date(Date.now() + (params?.status === 'confirmed' ? 3600 : 7200) * 1000);
      return { data: { data: [{
        uuid: params?.status,
        title: params?.status === 'confirmed' ? 'Design review' : 'Planning session',
        start_time: start.toISOString(),
        organizer: { name: 'Amina Noor' },
      }], meta: { last_page: 1 } } };
    });

    renderDashboard();

    expect(await screen.findByText('12')).toBeInTheDocument();
    expect(await screen.findByRole('link', { name: 'Review copy' })).toHaveAttribute('href', '/my-work?task=review#task-details');
    expect(screen.getByRole('heading', { name: 'Due today' }).parentElement?.parentElement).toHaveTextContent('3');
    expect(screen.getByRole('heading', { name: 'Overdue tasks' }).parentElement?.parentElement).toHaveTextContent('6');
    expect(screen.getByRole('heading', { name: 'Pending reviews' }).parentElement?.parentElement).toHaveTextContent('4');
    expect(screen.getByRole('button', { name: 'Done: 9 tasks, 53 percent' })).toBeInTheDocument();
    expect(within(screen.getByRole('list', { name: 'Tasks finished each week' })).getAllByRole('listitem').map((week) => week.title)).toEqual([
      expect.stringMatching(/: 5 finished$/), expect.stringMatching(/: 2 finished$/),
    ]);
    expect(screen.getByRole('list', { name: 'Overdue tasks by how late they are' })).toHaveTextContent('1–7 days late18–30 days late2Over 30 days late3');
    expect(screen.getAllByText('Overdue')).toHaveLength(1);
    expect(await screen.findByText('Design review')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'View appointment' })).toHaveAttribute('href', '/appointments?appointment=confirmed#appointment-details');
    expect(screen.getByRole('button', { name: 'Add booking' })).toBeInTheDocument();
    expect(get.mock.calls.filter(([path]) => path !== '/appointments').map(([path]) => path)).toEqual(['/dashboard/summary']);
    fireEvent.click(screen.getByRole('button', { name: 'Add task' }));
    expect(screen.getByRole('dialog', { name: 'Create task' })).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Cancel' }));
    expect(screen.getByRole('heading', { name: 'Today’s Workspace Agenda' })).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Add booking' }));
    expect(screen.getByRole('dialog', { name: 'Schedule an appointment' })).toBeInTheDocument();
  });

  it('offers a retry when the summary cannot be loaded', async () => {
    authMock.mockReturnValue({ user: { ...baseUser, permissions: ['tasks.view'] } });
    const get = vi.spyOn(apiClient, 'get').mockRejectedValue(new Error('Offline'));

    renderDashboard();

    expect(await screen.findByText('Could not load your summary')).toBeInTheDocument();
    expect(screen.queryByText('No assigned tasks need action.')).not.toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: /try again|retry/i }));
    await waitFor(() => expect(get).toHaveBeenCalledTimes(2));
  });

  it('renders nothing without an authenticated user', () => {
    authMock.mockReturnValue({ user: null });
    expect(renderDashboard().container).toBeEmptyDOMElement();
  });
});
