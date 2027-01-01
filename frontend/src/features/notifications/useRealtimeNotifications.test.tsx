import { QueryClient, QueryClientProvider, useQuery } from '@tanstack/react-query';
import { act, renderHook, waitFor } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import {
  normalizeRealtimePayload,
  useRealtimeNotifications,
} from './useRealtimeNotifications';
import { getEcho } from '@/services/realtime/echo';

const mockToast = vi.fn();
vi.mock('sonner', () => ({
  toast: (...args: unknown[]) => mockToast(...args),
}));

const mockChannel = {
  subscribed: vi.fn().mockReturnThis(),
  listen: vi.fn().mockReturnThis(),
  notification: vi.fn().mockReturnThis(),
  stopListening: vi.fn().mockReturnThis(),
};

const mockEcho = {
  private: vi.fn().mockReturnValue(mockChannel),
  leave: vi.fn(),
  disconnect: vi.fn(),
};

vi.mock('@/services/realtime/echo', () => ({
  getEcho: vi.fn(),
}));

function createWrapper(queryClient: QueryClient) {
  return function Wrapper({ children }: { children: React.ReactNode }) {
    return (
      <QueryClientProvider client={queryClient}>
        <MemoryRouter>{children}</MemoryRouter>
      </QueryClientProvider>
    );
  };
}

describe('useRealtimeNotifications', () => {
  let queryClient: QueryClient;

  beforeEach(() => {
    vi.clearAllMocks();
    queryClient = new QueryClient({
      defaultOptions: {
        queries: { retry: false },
      },
    });
    vi.mocked(getEcho).mockReturnValue(mockEcho as unknown as ReturnType<typeof getEcho>);
  });

  describe('normalizeRealtimePayload', () => {
    it('normalizes flat payload into a NotificationItem', () => {
      const payload = {
        id: 'notif-1',
        title: 'Task Assigned',
        message: 'You have been assigned to Hirgal QA',
        task_uuid: 'task-123',
      };

      const item = normalizeRealtimePayload(payload);

      expect(item.id).toBe('notif-1');
      expect(item.data.title).toBe('Task Assigned');
      expect(item.data.message).toBe('You have been assigned to Hirgal QA');
      expect(item.data.task_uuid).toBe('task-123');
      expect(item.read_at).toBeNull();
    });

    it('normalizes nested data payload', () => {
      const payload = {
        id: 'notif-2',
        data: {
          title: 'Project Update',
          description: 'Project settings were updated',
          project_uuid: 'project-456',
        },
      };

      const item = normalizeRealtimePayload(payload);

      expect(item.id).toBe('notif-2');
      expect(item.data.title).toBe('Project Update');
      expect(item.data.message).toBe('Project settings were updated');
      expect(item.data.project_uuid).toBe('project-456');
    });
  });

  describe('hook subscription lifecycle', () => {
    it('does not subscribe if user is not provided', () => {
      const { result } = renderHook(() => useRealtimeNotifications({ user: null }), {
        wrapper: createWrapper(queryClient),
      });

      expect(mockEcho.private).not.toHaveBeenCalled();
      expect(result.current.isSubscribed).toBe(false);
      expect(result.current.channelName).toBeNull();
    });

    it('does not subscribe if enabled is false', () => {
      const { result } = renderHook(
        () => useRealtimeNotifications({ user: { id: 7 }, enabled: false }),
        { wrapper: createWrapper(queryClient) },
      );

      expect(mockEcho.private).not.toHaveBeenCalled();
      expect(result.current.isSubscribed).toBe(false);
    });

    it('subscribes to users.{userId} private channel and listens for .notification.created', () => {
      const { result } = renderHook(
        () => useRealtimeNotifications({ user: { id: 42 } }),
        { wrapper: createWrapper(queryClient) },
      );

      expect(mockEcho.private).toHaveBeenCalledWith('users.42');
      expect(mockChannel.listen).toHaveBeenCalledWith(
        '.notification.created',
        expect.any(Function),
      );
      expect(mockChannel.notification).toHaveBeenCalledWith(expect.any(Function));
      expect(result.current.isSubscribed).toBe(true);
      expect(result.current.channelName).toBe('users.42');
    });

    it('refreshes the open timeline after joining and leaving a project', async () => {
      const fetchActivity = vi.fn()
        .mockResolvedValueOnce([])
        .mockResolvedValueOnce(['project.created', 'task.created'])
        .mockResolvedValueOnce([]);
      const { result } = renderHook(() => {
        useRealtimeNotifications({ id: 42 });
        return useQuery({ queryKey: ['activity-logs', 42, false, 1], queryFn: fetchActivity });
      }, { wrapper: createWrapper(queryClient) });
      const handler = mockChannel.listen.mock.calls.find(
        ([event]) => event === '.activity.access-changed',
      )?.[1] as () => void;
      await waitFor(() => expect(result.current.data).toEqual([]));

      act(handler);
      await waitFor(() => expect(result.current.data).toEqual(['project.created', 'task.created']));
      act(handler);
      await waitFor(() => expect(result.current.data).toEqual([]));
    });

    it('refreshes open personal, system and project feeds without a reload', async () => {
      const fetchActivity = vi.fn().mockResolvedValue(['created']);
      const { result, unmount } = renderHook(() => {
        useRealtimeNotifications({ id: 42 });
        const personal = useQuery({ queryKey: ['activity-logs', 42, false, 1], queryFn: fetchActivity });
        const system = useQuery({ queryKey: ['activity-logs', 42, true, 1], queryFn: fetchActivity });
        const project = useQuery({ queryKey: ['projects', 'activity', 'demo', 1], queryFn: fetchActivity });
        return [personal.data, system.data, project.data];
      }, { wrapper: createWrapper(queryClient) });
      const handler = mockChannel.listen.mock.calls.find(
        ([event]) => event === '.activity.changed',
      )?.[1] as () => void;
      await waitFor(() => expect(result.current).toEqual(Array(3).fill(['created'])));
      for (const action of ['updated', 'deleted']) {
        fetchActivity.mockResolvedValue([action]);
        act(handler);
        await waitFor(() => expect(result.current).toEqual(Array(3).fill([action])));
      }
      unmount();
      expect(mockChannel.stopListening).toHaveBeenCalledWith('.activity.changed', handler);
    });

    it('clears only the affected personal activity pages when access changes', () => {
      const personal = ['activity-logs', 42, false, 2];
      const other = ['activity-logs', 43, false, 1];
      queryClient.setQueryData(personal, ['old']);
      queryClient.setQueryData(other, ['other']);
      const { unmount } = renderHook(() => useRealtimeNotifications({ id: 42 }), {
        wrapper: createWrapper(queryClient),
      });
      const handler = mockChannel.listen.mock.calls.find(
        ([event]) => event === '.activity.access-changed',
      )?.[1] as () => void;

      handler();

      expect(queryClient.getQueryData(personal)).toBeUndefined();
      expect(queryClient.getQueryData(other)).toEqual(['other']);
      unmount();
      expect(mockChannel.stopListening).toHaveBeenCalledWith('.activity.access-changed', handler);
    });

    it('invalidates queries, triggers callback, and displays toast upon event', async () => {
      const invalidateSpy = vi.spyOn(queryClient, 'invalidateQueries');
      const onNotification = vi.fn();

      renderHook(
        () =>
          useRealtimeNotifications({
            user: { id: 10 },
            onNotification,
          }),
        { wrapper: createWrapper(queryClient) },
      );

      // Find the event listener passed to channel.listen
      const listenCall = mockChannel.listen.mock.calls.find(
        ([eventName]) => eventName === '.notification.created',
      );
      expect(listenCall).toBeDefined();
      const handler = listenCall?.[1] as (payload: unknown) => void;

      handler({
        id: 'notif-99',
        title: 'New Appointment',
        message: 'Team Sync at 10:00 AM',
        appointment_uuid: 'appt-123',
      });

      await waitFor(() => {
        expect(invalidateSpy).toHaveBeenCalledWith({ queryKey: ['notifications'] });
        expect(onNotification).toHaveBeenCalledTimes(1);
        expect(mockToast).toHaveBeenCalledWith(
          'New Appointment',
          expect.objectContaining({
            description: 'Team Sync at 10:00 AM',
            action: expect.objectContaining({
              label: 'View',
            }),
          }),
        );
      });
    });

    it('cleans up and leaves channel on unmount', () => {
      const { unmount } = renderHook(
        () => useRealtimeNotifications({ user: { id: 15 } }),
        { wrapper: createWrapper(queryClient) },
      );

      unmount();

      expect(mockChannel.stopListening).toHaveBeenCalledWith(
        '.notification.created',
        expect.any(Function),
      );
      expect(mockEcho.leave).toHaveBeenCalledWith('users.15');
    });
  });
});
