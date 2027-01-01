import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { ReportsRoute } from '@/features/reports/ReportsRoute';
import { apiClient } from '@/services/api/apiClient';

const { authMock, saveBlob } = vi.hoisted(() => ({ authMock: vi.fn(), saveBlob: vi.fn() }));
vi.mock('@/features/auth/auth-hooks', () => ({ useAuth: authMock }));
vi.mock('@/lib/save-blob', () => ({ saveBlob }));

const report = {
  rows: [
    { id: 'atlas', name: 'Atlas', total: 5, done: 1, open: 2, overdue: 1, cancelled: 2, completion: 33 },
    { id: null, name: 'Personal tasks', total: 1, done: 0, open: 0, overdue: 0, cancelled: 1, completion: null },
  ],
  totals: { id: null, name: 'All tasks', total: 6, done: 1, open: 2, overdue: 1, cancelled: 3, completion: 33 },
};

function renderReports(permissions: string[]) {
  authMock.mockReturnValue({ user: { id: 8, timezone: 'UTC', roles: [], permissions } });
  return render(
    <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
      <MemoryRouter><ReportsRoute /></MemoryRouter>
    </QueryClientProvider>,
  );
}

afterEach(() => { vi.restoreAllMocks(); saveBlob.mockReset(); });

describe('ReportsRoute', () => {
  it('shows each row, the totals and a link to the project', async () => {
    vi.spyOn(apiClient, 'get').mockResolvedValue({ data: { data: report } });
    renderReports(['tasks.view', 'projects.view']);

    const table = await screen.findByRole<HTMLTableElement>('table', { name: 'Task results by project' });
    const rows = [...table.rows].map((row) => [...row.cells].map((cell) => cell.textContent));
    expect(rows).toEqual([
      ['Project', 'Total', 'Done', 'Open', 'Overdue', 'Cancelled', 'Percent done'],
      ['Atlas', '5', '1', '2', '1', '2', '33%'],
      ['Personal tasks', '1', '0', '0', '0', '1', '—'],
      ['All tasks', '6', '1', '2', '1', '3', '33%'],
    ]);
    expect(screen.getByRole('link', { name: 'Atlas' })).toHaveAttribute('href', '/projects/atlas');
  });

  it('asks for complete dates in order and exports the results on screen', async () => {
    const file = new Blob(['csv']);
    const get = vi.spyOn(apiClient, 'get').mockImplementation(async (path) => ({ data: path.endsWith('/export') ? file : { data: report } }));
    renderReports(['tasks.view']);
    await screen.findByRole('table');

    fireEvent.change(screen.getByRole('textbox', { name: 'From' }), { target: { value: '2027-01-10' } });
    await waitFor(() => expect(get).toHaveBeenLastCalledWith('/reports/tasks', { params: { group: 'project', date_by: 'due', from: '2027-01-10' } }));
    await screen.findByRole('table');
    const requests = get.mock.calls.length;
    fireEvent.change(screen.getByRole('textbox', { name: 'To' }), { target: { value: '2027-01' } });
    expect(screen.getByRole('status')).toHaveTextContent('Enter full dates');
    fireEvent.change(screen.getByRole('textbox', { name: 'To' }), { target: { value: '2027-01-09' } });
    expect(screen.getByRole('alert')).toHaveTextContent('on or after the start date');
    expect(get).toHaveBeenCalledTimes(requests);

    fireEvent.change(screen.getByRole('textbox', { name: 'To' }), { target: { value: '2027-01-12' } });
    await screen.findByRole('table');
    fireEvent.click(screen.getByRole('button', { name: 'Export CSV' }));
    await waitFor(() => expect(saveBlob).toHaveBeenCalledWith(file, 'tasks-by-project.csv'));
    expect(get).toHaveBeenLastCalledWith('/reports/tasks/export', expect.objectContaining({
      params: { group: 'project', date_by: 'due', from: '2027-01-10', to: '2027-01-12' },
    }));
  });
});
