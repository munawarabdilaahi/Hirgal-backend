import { chooseOption } from '@/test/choose-option';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { AppProviders } from '@/app/providers/AppProviders';
import { apiClient } from '@/services/api/apiClient';
import { habitApi } from '@/services/api/habitApi';
import { userApi } from '@/services/api/userApi';
import type { ApiUser } from '@/services/api/contracts';
import Workspace from './Workspace';

const user = {
  id: 42,
  name: 'Amina Hassan',
  email: 'amina@example.com',
  account_status: 'active',
  avatar_url: null,
  timezone: 'UTC',
  roles: [],
  permissions: ['tasks.view'],
} as ApiUser;

afterEach(() => {
  vi.restoreAllMocks();
});

describe('session workspace appointments and habits', () => {
  it('keeps the workspace shell mounted when navigating through the sidebar', async () => {
    window.history.replaceState(null, '', '/dashboard');
    vi.spyOn(apiClient, 'get').mockResolvedValue({
      data: { data: [], meta: { current_page: 1, last_page: 1, total: 0, per_page: 15 } },
    });

    render(<AppProviders><Workspace user={{ ...user, permissions: ['appointments.view'] }}
      frontendUrl="https://legacy.example" /></AppProviders>);

    const sidebar = screen.getByRole('complementary');
    const header = screen.getByRole('navigation', { name: 'Breadcrumb' }).closest('header');
    fireEvent.click(screen.getByRole('link', { name: 'Appointments' }));
    expect(await screen.findByText('No appointments in this range.')).toBeInTheDocument();
    expect(window.location.pathname).toBe('/appointments');
    expect(screen.getByRole('complementary')).toBe(sidebar);
    expect(screen.getByRole('navigation', { name: 'Breadcrumb' }).closest('header')).toBe(header);

    fireEvent.click(screen.getByRole('link', { name: 'Hirgal dashboard' }));
    await waitFor(() => expect(window.location.pathname).toBe('/dashboard'));
    expect(screen.getByRole('navigation', { name: 'Breadcrumb' }).closest('header')).toBe(header);
  });


  it('resizes and collapses the desktop sidebar while retaining its width', () => {
    window.history.replaceState(null, '', '/tasks');
    vi.spyOn(apiClient, 'get').mockResolvedValue({
      data: { data: [], meta: { current_page: 1, last_page: 1, total: 0, per_page: 15 } },
    });
    render(<AppProviders><Workspace user={user} frontendUrl="https://legacy.example" /></AppProviders>);

    const resize = screen.getByRole('separator', { name: 'Resize sidebar' });
    Object.defineProperty(resize, 'setPointerCapture', { value: vi.fn() });
    const pointer = (type: string, clientX: number) => Object.assign(new Event(type, { bubbles: true }), {
      pointerId: 1, clientX, isPrimary: true, button: 0,
    });
    fireEvent(resize, pointer('pointerdown', 256));
    fireEvent(resize, pointer('pointermove', 296));
    expect(resize).toHaveAttribute('aria-valuenow', '296');
    fireEvent(resize, pointer('lostpointercapture', 296));

    fireEvent.keyDown(resize, { key: 'ArrowRight' });
    expect(resize).toHaveAttribute('aria-valuenow', '312');
    fireEvent.keyDown(resize, { key: 'End' });
    fireEvent.keyDown(resize, { key: 'ArrowRight' });
    expect(resize).toHaveAttribute('aria-valuenow', '360');

    fireEvent.click(screen.getByRole('button', { name: 'Collapse sidebar' }));
    const expand = screen.getByRole('button', { name: 'Expand sidebar' });
    expect(expand).toHaveAttribute('aria-expanded', 'false');
    fireEvent.click(expand);
    expect(screen.getByRole('button', { name: 'Collapse sidebar' })).toHaveAttribute('aria-expanded', 'true');
    expect(resize).toHaveAttribute('aria-valuenow', '360');
  });

  it('opens the appointments calendar through the session workspace', async () => {
    window.history.replaceState(null, '', '/appointments');
    const get = vi.spyOn(apiClient, 'get').mockResolvedValue({
      data: { data: [], meta: { current_page: 1, last_page: 1, total: 0, per_page: 15 } },
    });

    render(<AppProviders><Workspace user={{ ...user, permissions: ['appointments.view'] }} frontendUrl="https://legacy.example" /></AppProviders>);

    expect(await screen.findByText('No appointments in this range.')).toBeInTheDocument();
    expect(get).toHaveBeenCalledWith('/appointments/calendar', expect.any(Object));
    expect(screen.getByRole('link', { name: 'Appointments' })).toHaveAttribute('href', '/appointments');
  });

  it('books an appointment in the time zone of the account without asking for an offset', async () => {
    window.history.replaceState(null, '', '/appointments');
    const get = vi.spyOn(apiClient, 'get').mockResolvedValue({
      data: { data: [], meta: { current_page: 1, last_page: 1, total: 0, per_page: 15 } },
    });
    const request = vi.spyOn(apiClient, 'request').mockResolvedValue({ data: { data: {} } });

    render(<AppProviders><Workspace user={{ ...user, timezone: 'Africa/Mogadishu', permissions: ['appointments.view', 'appointments.create'] }}
      frontendUrl="https://legacy.example" /></AppProviders>);

    fireEvent.click(await screen.findByRole('button', { name: 'Add booking' }));
    expect(screen.queryByText(/UTC offset/)).not.toBeInTheDocument();
    expect(screen.getByText(/Times are in Africa\/Mogadishu/)).toBeInTheDocument();
    fireEvent.change(screen.getByRole('textbox', { name: 'Title' }), { target: { value: 'Planning' } });
    for (const [field, time] of [['Starts at', '14:00'], ['Ends at', '15:00']]) {
      fireEvent.change(screen.getByRole('textbox', { name: `${field} date` }), { target: { value: '2027-01-05' } });
      fireEvent.change(screen.getByRole('textbox', { name: `${field} time` }), { target: { value: time } });
    }
    fireEvent.click(screen.getByRole('button', { name: 'Save appointment' }));

    await waitFor(() => expect(request).toHaveBeenCalledWith(expect.objectContaining({
      url: '/appointments', method: 'post',
      data: expect.objectContaining({
        timezone: 'Africa/Mogadishu', start_time: '2027-01-05T14:00:00+03:00', end_time: '2027-01-05T15:00:00+03:00',
      }),
    })));
    expect(get).toHaveBeenCalledWith('/appointments/calendar', {
      params: expect.objectContaining({ from: expect.stringMatching(/T21:00:00Z$/), to: expect.stringMatching(/T21:00:00Z$/) }),
    });
  });

  it('opens the habits list and navigates to the new habit form', async () => {
    window.history.replaceState(null, '', '/habits');
    const activity = vi.spyOn(habitApi, 'activity').mockResolvedValue({ from: '2025-11-15', through: '2026-11-14', days: [] });
    const list = vi.spyOn(habitApi, 'list').mockResolvedValue({
      success: true,
      message: 'ok',
      data: [],
      meta: { current_page: 1, last_page: 1, per_page: 12, total: 0 },
    });

    render(<AppProviders><Workspace user={{ ...user, permissions: ['habits.manage'] }} frontendUrl="https://legacy.example" /></AppProviders>);

    expect(await screen.findByText('No habits found')).toBeInTheDocument();
    expect(list).toHaveBeenCalled();
    expect(activity).toHaveBeenCalled();
    expect(screen.getByRole('link', { name: 'Habits' })).toHaveAttribute('href', '/habits');
    fireEvent.click(screen.getByRole('link', { name: 'New habit' }));
    expect(await screen.findByRole('dialog', { name: 'Create habit' })).toBeInTheDocument();
    expect(window.location.pathname).toBe('/habits');
    fireEvent.click(screen.getByRole('button', { name: 'Cancel' }));
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    expect(screen.getByRole('heading', { name: 'Habit activity' })).toBeInTheDocument();
  });
});

describe('session workspace task actions', () => {
  it('posts a plain-text comment and replies to it in the open task discussion', async () => {
    window.history.replaceState(null, '', '/tasks?task=discussion-task');
    const task = { uuid: 'discussion-task', title: 'Draft report', project: null, assignees: [], status: 'todo', priority: 'medium' };
    const comment = { id: 1, author_name: 'Amina Hassan', body: 'How is the draft coming along?', created_at: '2026-12-30T10:00:00Z' };
    const reply = { id: 2, author_name: 'Amina Hassan', body: 'The draft is ready.', created_at: comment.created_at, reply_to: { id: comment.id, author_name: comment.author_name, excerpt: comment.body } };
    const posted: Array<typeof comment | typeof reply> = [];
    vi.spyOn(apiClient, 'get').mockImplementation(async (path) => ({
      data: path === '/tasks/discussion-task' ? { data: task } : {
        data: path === '/tasks/discussion-task/comments' ? [...posted] : [],
        meta: { current_page: 1, last_page: 1, total: 0, per_page: 15 },
      },
    }));
    const post = vi.spyOn(apiClient, 'post').mockImplementation(async () => {
      const entry = posted.length ? reply : comment;
      posted.unshift(entry);
      return { data: { data: entry } };
    });

    render(<AppProviders><Workspace user={user} frontendUrl="https://legacy.example" /></AppProviders>);

    expect(await screen.findByRole('heading', { name: 'Discussion' })).toBeInTheDocument();
    fireEvent.change(await screen.findByRole('textbox', { name: 'Add a comment' }), {
      target: { value: comment.body },
    });
    fireEvent.click(screen.getByRole('button', { name: 'Post comment' }));

    expect(await screen.findByText(comment.body)).toBeInTheDocument();
    expect(post).toHaveBeenCalledWith('/tasks/discussion-task/comments', { body: comment.body });
    expect(screen.getByRole('textbox', { name: 'Add a comment' })).toHaveValue('');

    fireEvent.click(screen.getByRole('button', { name: 'Reply to comment by Amina Hassan' }));
    const replyInput = screen.getByRole('textbox', { name: 'Reply to Amina Hassan' });
    expect(replyInput).toHaveFocus();
    fireEvent.change(replyInput, { target: { value: reply.body } });
    fireEvent.click(screen.getByRole('button', { name: 'Post reply' }));

    expect(await screen.findByText(reply.body)).toBeInTheDocument();
    expect(screen.getByText('Reply to Amina Hassan')).toBeInTheDocument();
    expect(post).toHaveBeenLastCalledWith('/tasks/discussion-task/comments', { body: reply.body, parent_id: comment.id });
  });

  it('keeps the same Add task button and creation wizard in list and board views', async () => {
    window.history.replaceState(null, '', '/tasks');
    vi.spyOn(apiClient, 'get').mockResolvedValue({
      data: { data: [], meta: { current_page: 1, last_page: 1, total: 0, per_page: 15 } },
    });

    render(<AppProviders><Workspace user={{ ...user, permissions: ['tasks.view', 'projects.view'] }}
      frontendUrl="https://legacy.example" /></AppProviders>);

    const addTask = await screen.findByRole('button', { name: 'Add task' });
    for (const view of ['Board view', 'List view']) {
      fireEvent.click(addTask);
      expect(await screen.findByRole('dialog', { name: 'Create task' })).toBeInTheDocument();
      expect(screen.getByRole('textbox', { name: 'Task name' })).toBeRequired();
      expect(screen.getByRole('navigation', { name: 'Creation steps' })).toBeInTheDocument();
      fireEvent.click(screen.getByRole('button', { name: 'Cancel' }));
      fireEvent.click(screen.getByRole('button', { name: view }));
      expect(screen.getByRole('button', { name: 'Add task' })).toBe(addTask);
    }
  });

  it('lets a user without task or project permissions create and open a private task', async () => {
    window.history.replaceState(null, '', '/tasks');
    const task = { uuid: 'private-work', title: 'Private work', project: null, assignees: [], status: 'todo', priority: 'medium', description: 'Owner only' };
    let created = false;
    const get = vi.spyOn(apiClient, 'get').mockImplementation(async (path) => ({
      data: path === '/tasks/private-work' ? { data: task } :
        { data: created && !path.startsWith('/tasks/private-work/') ? [task] : [], meta: { current_page: 1, last_page: 1, total: Number(created), per_page: 15 } },
    }));
    const post = vi.spyOn(apiClient, 'post').mockImplementation(async () => {
      created = true;
      return { data: { data: task } };
    });

    render(<AppProviders><Workspace user={{ ...user, permissions: [] }} frontendUrl="https://legacy.example" /></AppProviders>);

    fireEvent.click(await screen.findByRole('button', { name: 'Add task' }));
    fireEvent.change(screen.getByRole('textbox', { name: 'Task name' }), { target: { value: 'Private work' } });
    fireEvent.click(screen.getByRole('button', { name: 'Continue' }));
    expect(screen.getByRole('button', { name: 'Other' })).toHaveAttribute('aria-pressed', 'true');
    fireEvent.click(screen.getByRole('button', { name: 'Continue' }));
    fireEvent.click(screen.getByRole('button', { name: 'Create task' }));
    await waitFor(() => expect(post).toHaveBeenCalledWith('/tasks', expect.objectContaining({ title: 'Private work', context: 'other' })));
    fireEvent.click(await screen.findByRole('button', { name: 'Private work' }));
    expect(await screen.findByRole('dialog', { name: 'Private work' })).toBeInTheDocument();
    expect(screen.getByText('Owner only')).toBeInTheDocument();
    expect(get.mock.calls.every(([path]) => path === '/tasks' || path === '/tasks/private-work' || path === '/tasks/private-work/comments' || path === '/tasks/private-work/attachments' || path === '/notifications/unread-count')).toBe(true);
  });

  it('opens task details in a dialog and restores focus when it closes', async () => {
    window.history.replaceState(null, '', '/tasks');
    const task = {
      uuid: 'release', title: 'Review release', description: 'Check the rollout plan.', status: 'todo',
      priority: 'medium', project: { uuid: 'project', name: 'Platform' }, assignees: [],
      capabilities: { update: true, delete: false, assign: false, create_subtask: false },
    };
    vi.spyOn(apiClient, 'get').mockImplementation(async (path, options) => {
      if (path === '/tasks/release') {
        return { data: { data: task } };
      }

      const params = options?.params as { schedule?: string; with_schedule?: number } | undefined;
      const isToday = params?.schedule === 'today';
      return {
        data: {
          data: isToday ? [task] : [],
          meta: {
            current_page: 1,
            last_page: 1,
            total: isToday ? 1 : 0,
            ...(params?.with_schedule && {
              schedule: { overdue: 0, today: 1, tomorrow: 0, upcoming: 0, other: 0, due_today: 1, due_tomorrow: 0, done_today: 0 },
            }),
          },
        },
      };
    });
    render(<AppProviders><Workspace user={user} frontendUrl="https://legacy.example" /></AppProviders>);
    const trigger = await screen.findByRole('button', { name: 'Review release' });
    fireEvent.click(trigger);
    const detailsDialog = await screen.findByRole('dialog', { name: 'Review release' });
    expect(detailsDialog).toHaveTextContent('Check the rollout plan.');
    expect(window.location.search).toBe('?task=release');

    fireEvent.click(screen.getByRole('button', { name: 'Edit task' }));
    expect(await screen.findByRole('dialog', { name: 'Edit task' })).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Cancel' }));
    expect(await screen.findByRole('dialog', { name: 'Review release' })).toBeInTheDocument();

    fireEvent.keyDown(screen.getByRole('dialog', { name: 'Review release' }), { key: 'Escape' });
    await waitFor(() => expect(trigger).toHaveFocus());
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    expect(window.location.search).toBe('');
  });

  it('searches assigned work without dropping the assignee scope', async () => {
    window.history.replaceState(null, '', '/my-work');
    const get = vi.spyOn(apiClient, 'get').mockResolvedValue({
      data: { data: [], meta: { current_page: 1, last_page: 1 } },
    });

    render(<AppProviders><Workspace user={user} frontendUrl="https://legacy.example" /></AppProviders>);
    fireEvent.change(await screen.findByRole('textbox', { name: 'Search tasks' }), { target: { value: 'release' } });
    await chooseOption(screen.getByRole('combobox', { name: 'Filter by priority' }), 'High');
    await chooseOption(screen.getByRole('combobox', { name: 'Sort tasks' }), 'Title A–Z');

    await waitFor(() => expect(get).toHaveBeenCalledWith('/tasks', {
      params: expect.objectContaining({ assignee: user.id, page: 1, search: 'release', priority: 'high', sort_by: 'title', sort_direction: 'asc' }),
    }));
  });
});

describe('session workspace notifications and activity', () => {
  it('loads the inbox and marks a notification as read', async () => {
    window.history.replaceState(null, '', '/notifications');
    const list = { data: { data: [{ id: 'notice-1', data: { title: 'Project invitation' }, read_at: null, created_at: null }], meta: { current_page: 1, last_page: 1 } } };
    const get = vi.spyOn(apiClient, 'get').mockImplementation(async (path) => {
      if (path === '/notifications/unread-count') {
        return { data: { data: { unread_count: 1 } } };
      }
      return list;
    });
    const patch = vi.spyOn(apiClient, 'patch').mockResolvedValue({ data: { success: true } });

    render(<AppProviders><Workspace user={user} frontendUrl="https://legacy.example" /></AppProviders>);

    expect(await screen.findByText('Project invitation')).toBeInTheDocument();
    expect(get).toHaveBeenCalledWith('/notifications', { params: { page: 1 } });
    expect(screen.getByRole('link', { name: 'Follow-up inbox' })).toHaveAttribute('href', '/notifications');
    await chooseOption(screen.getByRole('combobox', { name: 'Filter inbox by read status' }), 'Unread');
    await waitFor(() => expect(get).toHaveBeenCalledWith('/notifications', { params: { page: 1, status: 'unread' } }));
    await screen.findByText('Project invitation');
    fireEvent.click(screen.getByRole('button', { name: 'Mark as read' }));
    await waitFor(() => expect(patch).toHaveBeenCalledWith('/notifications/notice-1/read'));
  });

  it.each([false, true])('loads personal activity and limits system audit to authorized users (audit.view=%s)', async (canAudit) => {
    window.history.replaceState(null, '', '/activity');
    const get = vi.spyOn(apiClient, 'get').mockResolvedValue({
      data: { data: [], meta: { current_page: 1, last_page: 1 } },
    });
    const permissions = canAudit ? ['audit.view'] : [];

    render(<AppProviders><Workspace user={{ ...user, permissions }} frontendUrl="https://legacy.example" /></AppProviders>);

    expect(await screen.findByText('No activity on this page.')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Activity' })).toHaveAttribute('href', '/activity');
    expect(get).toHaveBeenCalledWith('/activity-logs/my', { params: { page: 1 } });
    if (canAudit) {
      fireEvent.click(screen.getByRole('checkbox', { name: 'Show system audit log' }));
      await waitFor(() => expect(get).toHaveBeenCalledWith('/activity-logs', { params: { page: 1 } }));
    } else {
      expect(screen.queryByRole('checkbox', { name: 'Show system audit log' })).not.toBeInTheDocument();
      expect(get).not.toHaveBeenCalledWith('/activity-logs', expect.anything());
    }
  });
});

describe('session workspace user administration', () => {
  it('lets an authorized system administrator replace another user’s global role', async () => {
    window.history.replaceState(null, '', '/users/43');
    const adminRole = { id: 1, name: 'System Admin', slug: 'system-admin', description: null, is_system: true };
    const memberRole = { id: 2, name: 'Member', slug: 'member', description: null, is_system: true };
    const admin = { ...user, roles: [adminRole], permissions: ['users.view', 'users.update', 'users.invite'] };
    const target = { ...user, id: 43, email: 'colleague@example.com' };
    vi.spyOn(userApi, 'getUser').mockResolvedValue(target);
    const update = vi.spyOn(userApi, 'updateUser').mockResolvedValue({ ...target, roles: [memberRole] });
    vi.spyOn(apiClient, 'get').mockResolvedValue({ data: { data: [memberRole] } });

    render(<AppProviders><Workspace user={admin} frontendUrl="https://legacy.example" /></AppProviders>);
    fireEvent.click(await screen.findByRole('button', { name: 'Edit user details' }));
    const roleSelect = await screen.findByRole('combobox', { name: 'Global role' });
    expect(roleSelect).toHaveTextContent('Keep current roles');
    await chooseOption(roleSelect, 'Member');
    fireEvent.click(screen.getByRole('button', { name: 'Save user details' }));

    await waitFor(() => expect(update).toHaveBeenCalledWith(43, expect.objectContaining({ role_id: 2 })));
    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
  });

  it('loads the collaborative directory for a directory-only user', async () => {
    window.history.replaceState(null, '', '/users');
    const directory = vi.spyOn(userApi, 'listDirectory').mockResolvedValue({
      success: true, message: 'ok', data: [],
      meta: { current_page: 1, last_page: 1, per_page: 20, total: 0 },
    });
    const users = vi.spyOn(userApi, 'listUsers');

    render(<AppProviders><Workspace user={{ ...user, permissions: ['users.view_directory'] }} frontendUrl="https://legacy.example" /></AppProviders>);

    expect(await screen.findByRole('heading', { name: 'Team directory' })).toBeInTheDocument();
    await waitFor(() => expect(directory).toHaveBeenCalled());
    expect(users).not.toHaveBeenCalled();
    expect(screen.getByRole('link', { name: 'People & access' })).toHaveAttribute('href', '/users');
  });

  it('loads the administrative list and sends an invitation', async () => {
    window.history.replaceState(null, '', '/users');
    const list = vi.spyOn(userApi, 'listUsers').mockResolvedValue({
      success: true, message: 'ok', data: [],
      meta: { current_page: 1, last_page: 1, per_page: 20, total: 0 },
    });
    const roles = vi.spyOn(apiClient, 'get').mockResolvedValue({
      data: { data: [{ id: 4, name: 'Member', slug: 'member' }] },
    });
    const invite = vi.spyOn(apiClient, 'post').mockResolvedValue({ data: { success: true } });

    render(<AppProviders><Workspace user={{ ...user, permissions: ['users.view', 'users.invite'] }} frontendUrl="https://legacy.example" /></AppProviders>);

    expect(await screen.findByRole('heading', { name: 'Users & access' })).toBeInTheDocument();
    await waitFor(() => expect(list).toHaveBeenCalled());
    fireEvent.click(screen.getByRole('button', { name: 'Invite user' }));
    expect(roles).toHaveBeenCalledWith('/invitations/roles');
    fireEvent.change(screen.getByLabelText(/Email address/), { target: { value: 'new@example.test' } });
    await chooseOption(await screen.findByRole('combobox', { name: /System role/ }), 'Member');
    fireEvent.click(screen.getByRole('button', { name: 'Send invitation' }));
    await waitFor(() => expect(invite).toHaveBeenCalledWith('/invitations', { email: 'new@example.test', role_id: 4 }));
  });

  it('updates the session user display after editing their own administrative details', async () => {
    window.history.replaceState(null, '', '/users/42');
    const admin = { ...user, permissions: ['users.view', 'users.update'] };
    vi.spyOn(userApi, 'getUser').mockResolvedValue(admin);
    const update = vi.spyOn(userApi, 'updateUser').mockResolvedValue({ ...admin, name: 'Amina Updated' });

    render(<AppProviders><Workspace user={admin} frontendUrl="https://legacy.example" /></AppProviders>);

    expect(await screen.findByRole('heading', { name: 'User details for Amina Hassan' }, { timeout: 5000 })).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Edit user details' }));
    fireEvent.change(screen.getByLabelText(/^Name/), { target: { value: 'Amina Updated' } });
    fireEvent.click(screen.getByRole('button', { name: 'Save user details' }));
    await waitFor(() => expect(update).toHaveBeenCalled());
    expect(await screen.findByRole('button', { name: 'Open account menu for Amina Updated' })).toBeInTheDocument();
  });
});

describe('session workspace tasks', () => {
  it.each([
    ['/tasks', 'Tasks', undefined],
    ['/my-work', 'My work', 42],
  ] as const)('opens %s and requests the expected task list', async (path, heading, assignee) => {
    window.history.replaceState(null, '', path);
    const get = vi.spyOn(apiClient, 'get').mockResolvedValue({
      data: { data: [], meta: { current_page: 1, last_page: 1, total: 0, per_page: 15 } },
    });

    render(<AppProviders><Workspace user={user} frontendUrl="https://legacy.example" /></AppProviders>);

    expect(await screen.findByRole('heading', { name: heading })).toBeInTheDocument();
    expect(await screen.findByText(assignee ? 'No assigned tasks match this view.' : 'No tasks in this group.')).toBeInTheDocument();
    if (!assignee) {
      expect(screen.getByRole('region', { name: 'Task overview' })).toBeInTheDocument();
      expect(screen.getByRole('button', { name: /Today’s tasks/ })).toHaveAttribute('aria-expanded', 'true');
    }
    expect(get).toHaveBeenCalledWith('/tasks', {
      params: {
        page: 1,
        assignee,
        status: undefined,
        sort_by: assignee ? 'due_date' : 'created_at',
        sort_direction: assignee ? 'asc' : 'desc',
        ...(assignee ? {} : { with_schedule: 1 }),
      },
    });
    expect(screen.getByRole('link', { name: heading })).toHaveAttribute('href', path);
  });
});
