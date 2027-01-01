import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { MemoryRouter, useLocation } from 'react-router-dom';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { GlobalSearch } from '@/features/search/GlobalSearch';
import { apiClient } from '@/services/api/apiClient';
import type { ApiUser } from '@/services/api/contracts';

const results = {
  tasks: [{ uuid: 'task-1', title: 'Prepare atlas launch', status: 'todo', project: null }],
  projects: [{ uuid: 'project-1', name: 'Atlas rollout', status: 'active' }],
  people: [{ id: 4, name: 'Atlas Omar', job_title: 'Designer', avatar_url: null }],
};

function Location() {
  const { pathname, search, hash, state } = useLocation() as ReturnType<typeof useLocation> & { state: unknown };
  return <output>{pathname + search + hash + (state ? JSON.stringify(state) : '')}</output>;
}

function renderSearch(permissions: string[] = []) {
  const user = { id: 8, roles: [], permissions } as unknown as ApiUser;
  return render(
    <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
      <MemoryRouter><GlobalSearch user={user} /><Location /></MemoryRouter>
    </QueryClientProvider>,
  );
}

async function searchFor(term: string) {
  fireEvent.keyDown(window, { key: 'k', ctrlKey: true });
  const input = screen.getByRole('combobox', { name: 'Search tasks, projects and people' });
  fireEvent.change(input, { target: { value: term } });
  await screen.findByRole('option', { name: /Atlas rollout/ });
  return input;
}

afterEach(() => vi.restoreAllMocks());

describe('GlobalSearch', () => {
  it('opens with Ctrl+K and opens the result chosen with the arrow keys', async () => {
    const get = vi.spyOn(apiClient, 'get').mockResolvedValue({ data: { data: results } });
    renderSearch();

    const input = await searchFor(' atlas ');
    expect(get).toHaveBeenCalledExactlyOnceWith('/search', expect.objectContaining({ params: { q: 'atlas' } }));
    expect(screen.getByRole('option', { name: /Prepare atlas launch/ })).toHaveAttribute('aria-selected', 'true');
    fireEvent.keyDown(input, { key: 'ArrowDown' });
    expect(input).toHaveAttribute('aria-activedescendant', screen.getByRole('option', { name: /Atlas rollout/ }).id);
    fireEvent.keyDown(input, { key: 'Enter' });

    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
    expect(screen.getByText('/projects/project-1')).toBeInTheDocument();
  });

  it('opens the directory instead of a profile the user may not view', async () => {
    vi.spyOn(apiClient, 'get').mockResolvedValue({ data: { data: results } });
    renderSearch(['users.view_directory']);

    await searchFor('atlas');
    fireEvent.click(screen.getByRole('option', { name: /Atlas Omar/ }));

    expect(screen.getByText('/users{"search":"Atlas Omar"}')).toBeInTheDocument();
  });

  it('waits for two letters and says when nothing is found', async () => {
    const get = vi.spyOn(apiClient, 'get').mockResolvedValue({ data: { data: { tasks: [], projects: [], people: [] } } });
    renderSearch();

    fireEvent.click(screen.getByRole('button', { name: 'Search tasks, projects and people' }));
    const input = screen.getByRole('combobox');
    fireEvent.change(input, { target: { value: 'a' } });
    expect(screen.getByRole('status')).toHaveTextContent('Type at least two letters');
    fireEvent.change(input, { target: { value: 'zz' } });

    expect(await screen.findByText('Nothing found for “zz”.')).toBeInTheDocument();
    expect(get).toHaveBeenCalledOnce();
  });

  it('does not open over a form that is already open', () => {
    renderSearch();
    const form = document.createElement('div');
    form.setAttribute('role', 'dialog');
    document.body.append(form);

    fireEvent.keyDown(window, { key: 'k', ctrlKey: true });
    form.remove();

    expect(screen.queryByRole('combobox')).not.toBeInTheDocument();
  });
});
