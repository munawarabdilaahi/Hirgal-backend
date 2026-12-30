import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { ApiError } from '@/services/api/ApiError';
import { TaskFiles } from './TaskFiles';

const { apiClient } = vi.hoisted(() => ({ apiClient: { get: vi.fn(), post: vi.fn(), delete: vi.fn() } }));
vi.mock('@/services/api/apiClient', () => ({ apiClient }));

const file = { id: 4, file_name: 'Budget.csv', file_size: 2048, uploader_name: 'Omar Ali', task: { uuid: 'task-uuid', title: 'Plan budget' }, can_delete: true, created_at: null };

function renderFiles(canUpload = true) {
  const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false }, mutations: { retry: false } } });
  render(<QueryClientProvider client={queryClient}><MemoryRouter><TaskFiles canUpload={canUpload} taskUuid="task-uuid" /></MemoryRouter></QueryClientProvider>);
}

beforeEach(() => {
  vi.clearAllMocks();
  apiClient.get.mockResolvedValue({ data: { data: [file] } });
});

describe('TaskFiles', () => {
  it('uploads the chosen file and shows why the server rejected one', async () => {
    apiClient.post.mockResolvedValueOnce({}).mockRejectedValueOnce(new ApiError('Validation failed.', 422, null, { file: ['This file type is not allowed.'] }));
    renderFiles();
    const input = screen.getByLabelText('Choose a file to upload');
    const chosen = new File(['a,b'], 'Budget.csv');
    fireEvent.change(input, { target: { files: [chosen] } });
    await waitFor(() => expect(apiClient.post).toHaveBeenCalledTimes(1));
    const [path, body] = apiClient.post.mock.calls[0] as [string, FormData];
    expect(path).toBe('/tasks/task-uuid/attachments');
    expect((body.get('file') as File).name).toBe('Budget.csv');

    await waitFor(() => expect(screen.getByRole('button', { name: 'Upload file' })).toBeEnabled());
    fireEvent.change(input, { target: { files: [new File(['x'], 'page.html')] } });
    expect(await screen.findByText('This file type is not allowed.')).toBeInTheDocument();
  });

  it('refuses a file over 10 MB without sending it', async () => {
    renderFiles();
    const large = new File(['x'], 'large.pdf');
    Object.defineProperty(large, 'size', { value: 10 * 1024 * 1024 + 1 });
    fireEvent.change(screen.getByLabelText('Choose a file to upload'), { target: { files: [large] } });
    expect(await screen.findByText('Choose a file of 10 MB or less.')).toBeInTheDocument();
    expect(apiClient.post).not.toHaveBeenCalled();
  });

  it('deletes a file only after confirmation', async () => {
    apiClient.delete.mockResolvedValue({});
    renderFiles(false);
    expect(screen.queryByRole('button', { name: 'Upload file' })).not.toBeInTheDocument();
    fireEvent.click(await screen.findByRole('button', { name: 'Delete Budget.csv' }));
    expect(apiClient.delete).not.toHaveBeenCalled();
    fireEvent.click(await screen.findByRole('button', { name: 'Delete file' }));
    await waitFor(() => expect(apiClient.delete).toHaveBeenCalledWith('/tasks/task-uuid/attachments/4'));
  });
});
