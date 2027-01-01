import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { afterEach, expect, it, vi } from 'vitest';
import { apiClient } from '@/services/api/apiClient';
import type { QueryParams } from './TaskAgenda';
import { TaskBoard } from './TaskBoard';

const statuses = { backlog: 'Backlog', todo: 'To do', in_progress: 'In progress', in_review: 'In review', done: 'Done', cancelled: 'Cancelled' };
const amina = { id: 7, name: 'Amina Hassan', avatar_url: null };
const task = (uuid: string, title: string, extra = {}) => ({
  uuid, title, status: 'todo', priority: 'high', due_date: '2026-12-29', project: null, assignees: [amina], can_update: true, ...extra,
});

function renderBoard(params: QueryParams = {}) {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  render(
    <QueryClientProvider client={client}>
      <TaskBoard actorId={7} params={params} statuses={statuses} today="2026-12-30" onOpenTask={vi.fn()} />
    </QueryClientProvider>,
  );
}

function mockTasks(pages: Record<string, ReturnType<typeof task>[][]>) {
  return vi.spyOn(apiClient, 'get').mockImplementation(async (_path, config) => {
    const { status, page } = config?.params as { status: string; page: number };
    const columns = pages[status] ?? [[]];
    return { data: { data: columns[page - 1], meta: { current_page: page, last_page: columns.length, per_page: 50, total: columns.flat().length } } };
  });
}

afterEach(() => vi.restoreAllMocks());

it('shows who, when and how urgent on each card, and flags only open work as overdue', async () => {
  mockTasks({ todo: [[task('late', 'Send report')]], done: [[task('finished', 'Close books', { status: 'done', assignees: [] })]] });
  renderBoard();

  const open = await screen.findByRole('button', { name: 'Send report' });
  expect(open).toHaveAccessibleDescription(/Priority:\s*high.*Overdue, due\s*2026-12-29.*Assigned to Amina Hassan/);
  const finished = await screen.findByRole('button', { name: 'Close books' });
  expect(finished).toHaveAccessibleDescription(/Due\s*2026-12-29.*Unassigned/);
  expect(finished).not.toHaveAccessibleDescription(/Overdue/);
});

it('reports the full column size and loads the remaining tasks on request', async () => {
  mockTasks({ todo: [[task('first', 'First task')], [task('second', 'Second task')]] });
  renderBoard();

  const column = screen.getByRole('region', { name: 'To do' });
  expect(await within(column).findByText('2')).toBeInTheDocument();
  expect(screen.queryByText('Second task')).not.toBeInTheDocument();
  fireEvent.click(within(column).getByRole('button', { name: 'Show more (1 left)' }));
  expect(await within(column).findByRole('button', { name: 'Second task' })).toBeInTheDocument();
  expect(within(column).getByRole('button', { name: 'First task' })).toBeInTheDocument();
  expect(within(column).queryByRole('button', { name: /Show more/ })).not.toBeInTheDocument();
});

it('requests only the column selected by the status filter', async () => {
  const get = mockTasks({ todo: [[task('first', 'First task')]] });
  renderBoard({ status: 'todo' });

  await screen.findByRole('button', { name: 'First task' });
  expect(get).toHaveBeenCalledTimes(1);
  expect(screen.getAllByText('Hidden by the status filter')).toHaveLength(5);
});

it('moves a task to another column from the keyboard menu', async () => {
  const pages: Record<string, ReturnType<typeof task>[][]> = { todo: [[task('first', 'First task')]] };
  mockTasks(pages);
  const put = vi.spyOn(apiClient, 'put').mockImplementation(async () => {
    pages.done = [[task('first', 'First task', { status: 'done' })]];
    pages.todo = [[]];
    return { data: {} };
  });
  renderBoard();

  fireEvent.keyDown(await screen.findByRole('button', { name: 'Move First task' }), { key: 'Enter' });
  fireEvent.click(await screen.findByRole('menuitem', { name: 'Done' }));
  await waitFor(() => expect(put).toHaveBeenCalledWith('/tasks/first', { status: 'done' }));
  expect(await within(screen.getByRole('region', { name: 'Done' })).findByRole('button', { name: 'First task' })).toBeInTheDocument();
});
