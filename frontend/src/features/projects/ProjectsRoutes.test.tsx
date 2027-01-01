import { chooseOption } from '@/test/choose-option';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { ProjectsRoute, ProjectDetailsRoute, ProjectFormRoute } from './ProjectsRoutes';

const { projectApi, teamApi, userApi, authState } = vi.hoisted(() => ({
  projectApi: {
    list: vi.fn(), get: vi.fn(), members: vi.fn(), teams: vi.fn(), create: vi.fn(), update: vi.fn(), archive: vi.fn(), remove: vi.fn(), addMember: vi.fn(), updateMember: vi.fn(), removeMember: vi.fn(), allocateTeam: vi.fn(), deallocateTeam: vi.fn(),
    milestones: vi.fn(), saveMilestone: vi.fn(), deleteMilestone: vi.fn(), files: vi.fn(), activity: vi.fn(),
  },
  teamApi: { list: vi.fn() },
  userApi: { listDirectory: vi.fn() },
  authState: { user: null as null | { id: number; name: string; email: string; account_status: 'active'; avatar_url: null; timezone: string; roles: { id: number; name: string; slug: string; description: null; is_system: true }[]; permissions: string[] } },
}));

vi.mock('@/services/api/projectApi', () => ({ projectApi }));
vi.mock('@/services/api/teamApi', () => ({ teamApi }));
vi.mock('@/services/api/userApi', () => ({ userApi }));
vi.mock('@/features/auth/auth-hooks', () => ({ useAuth: () => authState }));

const project = {
  id: 9, uuid: 'project-uuid', name: 'Atlas rollout', slug: 'atlas-rollout', description: 'Coordinate the launch.', status: 'active' as const, priority: 'high' as const,
  owner: { id: 7, name: 'Amina Hassan', email: 'amina@example.com', avatar_url: null, timezone: 'UTC', job_title: 'Manager', department: 'Delivery' },
  start_date: '2026-01-01', due_date: '2026-12-01', completed_at: null, settings: null, members_count: 1, created_at: null, updated_at: null,
};
const projectMember = { id: 18, project_id: 9, user: project.owner, role: 'owner' as const, joined_at: null, created_at: null, updated_at: null };

function renderWithProviders(ui: React.ReactNode, initialEntry = '/') {
  const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false }, mutations: { retry: false } } });
  return render(<QueryClientProvider client={queryClient}><MemoryRouter initialEntries={[initialEntry]}>{ui}</MemoryRouter></QueryClientProvider>);
}

beforeEach(() => {
  vi.clearAllMocks();
  authState.user = { id: 7, name: 'Amina Hassan', email: 'amina@example.com', account_status: 'active', avatar_url: null, timezone: 'UTC', roles: [{ id: 1, name: 'Project Manager', slug: 'project-manager', description: null, is_system: true }], permissions: ['projects.view', 'projects.create', 'projects.update', 'projects.archive', 'projects.delete', 'projects.invite', 'users.view_directory', 'teams.view'] };
  projectApi.list.mockResolvedValue({ success: true, message: 'ok', data: [project], meta: { current_page: 1, last_page: 1, per_page: 12, total: 1 } });
  projectApi.get.mockResolvedValue(project);
  projectApi.members.mockResolvedValue({ success: true, message: 'ok', data: [projectMember], meta: { current_page: 1, last_page: 1, per_page: 100, total: 1 } });
  projectApi.teams.mockResolvedValue({ success: true, message: 'ok', data: [] });
  projectApi.milestones.mockResolvedValue([]);
  teamApi.list.mockResolvedValue({ success: true, message: 'ok', data: [], meta: { current_page: 1, last_page: 1, per_page: 12, total: 0 } });
  userApi.listDirectory.mockResolvedValue({ success: true, message: 'ok', data: [{ ...project.owner, id: 8, name: 'Omar Ali' }], meta: { current_page: 1, last_page: 1, per_page: 100, total: 1 } });
});

describe('ProjectsRoute', () => {
  it('renders authorized projects and the create action', async () => {
    renderWithProviders(<ProjectsRoute />);
    expect(await screen.findByRole('link', { name: 'Atlas rollout' })).toHaveAttribute('href', '/projects/project-uuid');
    expect(screen.getByRole('link', { name: /new project/i })).toBeInTheDocument();
  });

  it('shows the task progress returned with each project', async () => {
    projectApi.list.mockResolvedValue({ success: true, message: 'ok', data: [{ ...project, progress: { done: 3, open: 1, overdue: 1 } }], meta: { current_page: 1, last_page: 1, per_page: 12, total: 1 } });
    renderWithProviders(<ProjectsRoute />);
    expect(await screen.findByRole('progressbar', { name: 'Atlas rollout progress' })).toBeInTheDocument();
    expect(screen.getByText('3 of 4 tasks done')).toBeInTheDocument();
    expect(screen.getByText('1 overdue')).toBeInTheDocument();
  });

  it('shows loading, empty, error and retry states', async () => {
    const empty = { success: true, message: 'ok', data: [], meta: { current_page: 1, last_page: 1, per_page: 12, total: 0 } };
    // The overview cards also list projects, so only answer the page's own request here.
    let answerList: () => Promise<unknown>;
    projectApi.list.mockImplementation(({ per_page }: { per_page: number }) => per_page === 1 ? Promise.resolve(empty) : answerList());
    const listCalls = () => projectApi.list.mock.calls.filter(([filters]) => filters.per_page === 12).length;
    let resolveList: ((value: unknown) => void) | undefined;
    answerList = () => new Promise((resolve) => { resolveList = resolve; });
    const first = renderWithProviders(<ProjectsRoute />);
    expect(screen.getByRole('status', { name: 'Loading projects' })).toBeInTheDocument();
    resolveList?.(empty);
    expect(await screen.findByText('No projects found')).toBeInTheDocument();
    first.unmount();

    answerList = () => Promise.reject(new Error('network'));
    renderWithProviders(<ProjectsRoute />);
    expect(await screen.findByText('Projects could not be loaded')).toBeInTheDocument();
    answerList = () => Promise.resolve(empty);
    fireEvent.click(screen.getByRole('button', { name: 'Try again' }));
    expect(await screen.findByText('No projects found')).toBeInTheDocument();
    expect(listCalls()).toBe(3);
  });

  it('submits supported search, status and pagination filters', async () => {
    renderWithProviders(<ProjectsRoute />);
    await screen.findByRole('link', { name: 'Atlas rollout' });
    fireEvent.change(screen.getByPlaceholderText('Search projects'), { target: { value: 'Atlas' } });
    await chooseOption(screen.getByRole('combobox', { name: 'Filter by status' }), 'Active');
    await waitFor(() => expect(projectApi.list).toHaveBeenLastCalledWith({ page: 1, per_page: 12, search: 'Atlas', status: 'active' }));
  });

  it('hides creation when the backend permission is absent', async () => {
    authState.user!.permissions = ['projects.view'];
    renderWithProviders(<ProjectsRoute />);
    await screen.findByRole('link', { name: 'Atlas rollout' });
    expect(screen.queryByRole('link', { name: /new project/i })).not.toBeInTheDocument();
  });
});

describe('Project details and form', () => {
  it('loads real detail, project teams and contextual members', async () => {
    renderWithProviders(<Routes><Route path="/projects/:projectUuid" element={<ProjectDetailsRoute />} /></Routes>, '/projects/project-uuid?tab=team');
    expect(await screen.findByRole('heading', { name: 'Atlas rollout' })).toBeInTheDocument();
    expect((await screen.findAllByText('Amina Hassan')).length).toBeGreaterThan(0);
    expect(screen.getByText('No teams are allocated to this project.')).toBeInTheDocument();
  });

  it('does not fetch cross-scope project details after a 404', async () => {
    projectApi.get.mockRejectedValueOnce({ status: 404 });
    renderWithProviders(<Routes><Route path="/projects/:projectUuid" element={<ProjectDetailsRoute />} /></Routes>, '/projects/private');
    expect(await screen.findByText('This project is unavailable or outside your access scope.')).toBeInTheDocument();
  });

  it('requires confirmation before archiving and calls the backend action afterward', async () => {
    projectApi.archive.mockResolvedValue({ ...project, status: 'archived' });
    renderWithProviders(<Routes><Route path="/projects/:projectUuid" element={<ProjectDetailsRoute />} /></Routes>, '/projects/project-uuid');
    await screen.findByRole('heading', { name: 'Atlas rollout' });
    fireEvent.keyDown(screen.getByRole('button', { name: 'More project actions' }), { key: 'Enter' });
    fireEvent.click(await screen.findByRole('menuitem', { name: 'Archive project' }));
    expect(projectApi.archive).not.toHaveBeenCalled();
    fireEvent.click(await screen.findByRole('button', { name: 'Archive project' }));
    await waitFor(() => expect(projectApi.archive).toHaveBeenCalledWith('project-uuid'));
  });

  it('allocates an eligible team using the existing project-team endpoint', async () => {
    const availableTeam = { id: 6, uuid: 'team-uuid', name: 'Platform team', slug: 'platform-team', description: null, leader: null, members_count: 1, created_at: null, updated_at: null };
    teamApi.list.mockResolvedValue({ success: true, message: 'ok', data: [availableTeam], meta: { current_page: 1, last_page: 1, per_page: 12, total: 1 } });
    projectApi.allocateTeam.mockResolvedValue(availableTeam);
    renderWithProviders(<Routes><Route path="/projects/:projectUuid" element={<ProjectDetailsRoute />} /></Routes>, '/projects/project-uuid?tab=team');
    fireEvent.click(await screen.findByRole('button', { name: 'Add team' }));
    await screen.findByText('No teams are allocated to this project.');
    await chooseOption(await screen.findByRole('combobox', { name: 'Select a team to allocate' }), 'Platform team');
    fireEvent.click(screen.getByRole('button', { name: 'Allocate team' }));
    await waitFor(() => expect(projectApi.allocateTeam).toHaveBeenCalledWith('project-uuid', 'team-uuid'));
  });

  it('shows loading and empty states for accessible teams', async () => {
    let resolveTeams: ((value: unknown) => void) | undefined;
    teamApi.list.mockImplementationOnce(() => new Promise((resolve) => { resolveTeams = resolve; }));
    renderWithProviders(<Routes><Route path="/projects/:projectUuid" element={<ProjectDetailsRoute />} /></Routes>, '/projects/project-uuid?tab=team');
    fireEvent.click(await screen.findByRole('button', { name: 'Add team' }));
    expect(await screen.findByRole('status', { name: 'Loading available teams' })).toBeInTheDocument();
    resolveTeams?.({ success: true, message: 'ok', data: [], meta: { current_page: 1, last_page: 1, per_page: 12, total: 0 } });
    expect(await screen.findByText('No available teams')).toBeInTheDocument();
  });

  it('shows a retryable error when accessible teams cannot be loaded', async () => {
    teamApi.list.mockRejectedValueOnce(new Error('network')).mockResolvedValueOnce({ success: true, message: 'ok', data: [], meta: { current_page: 1, last_page: 1, per_page: 12, total: 0 } });
    renderWithProviders(<Routes><Route path="/projects/:projectUuid" element={<ProjectDetailsRoute />} /></Routes>, '/projects/project-uuid?tab=team');
    fireEvent.click(await screen.findByRole('button', { name: 'Add team' }));
    expect(await screen.findByText('Available teams could not be loaded')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Try again' }));
    expect(await screen.findByText('No available teams')).toBeInTheDocument();
  });

  it('searches and paginates accessible teams while preserving the selected team', async () => {
    const firstTeam = { id: 6, uuid: 'team-a', name: 'Platform team', slug: 'platform-team', description: null, leader: null, members_count: 1, created_at: null, updated_at: null };
    const secondTeam = { ...firstTeam, id: 7, uuid: 'team-b', name: 'Core team', slug: 'core-team' };
    teamApi.list.mockImplementation(async (filters: { page?: number; search?: string }) => ({
      success: true,
      message: 'ok',
      data: filters.page === 2 ? [secondTeam] : [firstTeam],
      meta: { current_page: filters.page ?? 1, last_page: filters.search ? 1 : 2, per_page: 12, total: 2 },
    }));
    projectApi.allocateTeam.mockResolvedValue(firstTeam);
    renderWithProviders(<Routes><Route path="/projects/:projectUuid" element={<ProjectDetailsRoute />} /></Routes>, '/projects/project-uuid?tab=team');
    fireEvent.click(await screen.findByRole('button', { name: 'Add team' }));

    const select = await screen.findByRole('combobox', { name: 'Select a team to allocate' });
    await chooseOption(select, 'Platform team');
    const nextPageButton = screen.getAllByRole('button', { name: 'Go to next page' }).find((button) => !button.hasAttribute('disabled'));
    fireEvent.click(nextPageButton!);
    await waitFor(() => expect(teamApi.list).toHaveBeenLastCalledWith({ page: 2, per_page: 12 }));
    expect(select).toHaveTextContent('Platform team');
    expect(teamApi.list).toHaveBeenLastCalledWith({ page: 2, per_page: 12 });

    fireEvent.change(screen.getByRole('textbox', { name: 'Search available teams' }), { target: { value: 'Core' } });
    await waitFor(() => expect(teamApi.list).toHaveBeenLastCalledWith({ page: 1, per_page: 12, search: 'Core' }));
    expect(select).toHaveTextContent('Platform team');
    fireEvent.click(screen.getByRole('button', { name: 'Allocate team' }));
    await waitFor(() => expect(projectApi.allocateTeam).toHaveBeenCalledWith('project-uuid', firstTeam.uuid));
  });

  it('creates a validated project and navigates to its UUID route', async () => {
    projectApi.create.mockResolvedValue(project);
    renderWithProviders(<Routes><Route path="/projects/new" element={<ProjectFormRoute />} /><Route path="/projects/:projectUuid" element={<h1>Created project destination</h1>} /></Routes>, '/projects/new');
    fireEvent.click(await screen.findByRole('button', { name: 'Create project' }));
    expect(await screen.findByText('Enter a project name.')).toBeInTheDocument();
    fireEvent.change(document.querySelector('[name="name"]')!, { target: { value: 'Atlas rollout' } });
    fireEvent.change(document.querySelector('[name="description"]')!, { target: { value: 'Coordinate the launch.' } });
    fireEvent.click(screen.getByRole('button', { name: 'Create project' }));
    await waitFor(() => expect(projectApi.create).toHaveBeenCalledWith(expect.objectContaining({ name: 'Atlas rollout', status: 'planning', priority: 'medium' })));
    expect(await screen.findByRole('heading', { name: 'Created project destination' })).toBeInTheDocument();
  });

  it('keeps an edited draft when discarding is declined, then saves from the project list', async () => {
    projectApi.create.mockResolvedValue(project);
    renderWithProviders(<Routes><Route path="/projects" element={<ProjectsRoute />} /></Routes>, '/projects');
      fireEvent.click(await screen.findByRole('link', { name: 'New project' }));
      expect(await screen.findByRole('dialog', { name: 'Create project' })).toBeInTheDocument();
      fireEvent.change(screen.getByRole('textbox', { name: 'Project name' }), { target: { value: 'Atlas rollout' } });
      fireEvent.click(screen.getByRole('button', { name: 'Cancel' }));
      expect(screen.getByRole('alertdialog', { name: 'Discard unsaved changes?' })).toBeInTheDocument();
      fireEvent.click(screen.getByRole('button', { name: 'Keep editing' }));
      expect(screen.getByRole('textbox', { name: 'Project name' })).toHaveValue('Atlas rollout');

      fireEvent.click(screen.getByRole('button', { name: 'Create project' }));
      await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
      expect(screen.getByRole('heading', { name: 'Projects' })).toBeInTheDocument();
      expect(projectApi.create).toHaveBeenCalledWith(expect.objectContaining({ name: 'Atlas rollout' }));
  });

  it('preserves an archived project status when editing its metadata', async () => {
    const archivedProject = { ...project, status: 'archived' as const };
    projectApi.get.mockResolvedValueOnce(archivedProject);
    projectApi.members.mockResolvedValueOnce({ success: true, message: 'ok', data: [projectMember], meta: { current_page: 1, last_page: 1, per_page: 100, total: 1 } });
    projectApi.update.mockResolvedValueOnce(archivedProject);
    renderWithProviders(<Routes><Route path="/projects/:projectUuid/edit" element={<ProjectFormRoute />} /><Route path="/projects/:projectUuid" element={<h1>Project destination</h1>} /></Routes>, '/projects/project-uuid/edit');

    expect(await screen.findByText('Archived (unchanged when editing)')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Save changes' }));
    await waitFor(() => expect(projectApi.update).toHaveBeenCalled());
    const [, request] = projectApi.update.mock.calls[0] as [string, Record<string, unknown>];
    expect(request).not.toHaveProperty('status');
  });

  it('renders role management only for authorized project leads and invalidates after adding a member', async () => {
    projectApi.addMember.mockResolvedValue({ ...projectMember, id: 19, user: { ...project.owner, id: 8, name: 'Omar Ali' }, role: 'member' });
    renderWithProviders(<Routes><Route path="/projects/:projectUuid" element={<ProjectDetailsRoute />} /></Routes>, '/projects/project-uuid?tab=team');
    fireEvent.click(await screen.findByRole('button', { name: 'Invite member' }));
    await chooseOption(screen.getByRole('combobox', { name: 'Select a person to add' }), /Omar Ali/);
    fireEvent.click(screen.getByRole('button', { name: 'Add member' }));
    await waitFor(() => expect(projectApi.addMember).toHaveBeenCalledWith('project-uuid', { user_id: 8, role: 'member' }));
  });

  it('prevents self or nonmember access to editing controls', async () => {
    authState.user!.id = 99;
    renderWithProviders(<Routes><Route path="/projects/:projectUuid" element={<ProjectDetailsRoute />} /></Routes>, '/projects/project-uuid');
    await screen.findByRole('heading', { name: 'Atlas rollout' });
    expect(screen.queryByRole('link', { name: 'Edit project' })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'More project actions' })).not.toBeInTheDocument();
  });
});

const milestone = { uuid: 'milestone-uuid', title: 'Beta launch', description: null, due_date: '2020-02-01', completed_at: null, progress: { done: 1, open: 2, overdue: 1 } };

function renderProject(search = '') {
  return renderWithProviders(<Routes><Route path="/projects/:projectUuid" element={<ProjectDetailsRoute />} /></Routes>, `/projects/project-uuid${search}`);
}

describe('Project tabs', () => {
  it('shows task progress and the next milestones on the overview', async () => {
    projectApi.get.mockResolvedValue({ ...project, progress: { done: 3, open: 1, overdue: 1 } });
    projectApi.milestones.mockResolvedValue([{ ...milestone, title: 'Kick-off', completed_at: '2020-01-01T00:00:00Z' }, milestone]);
    renderProject();
    expect(await screen.findByRole('progressbar', { name: 'Project progress' })).toHaveAttribute('aria-valuenow', '75');
    expect(screen.getByText('3 of 4 tasks done')).toBeInTheDocument();
    expect(await screen.findByText('Beta launch')).toBeInTheDocument();
    expect(screen.queryByText('Kick-off')).not.toBeInTheDocument();
  });

  it('offers tasks and files only to accounts that can view tasks', async () => {
    const view = renderProject('?tab=files');
    expect(await screen.findByRole('tab', { name: 'Overview' })).toHaveAttribute('aria-selected', 'true');
    expect(screen.queryByRole('tab', { name: 'Tasks' })).not.toBeInTheDocument();
    expect(projectApi.files).not.toHaveBeenCalled();
    view.unmount();

    authState.user!.permissions.push('tasks.view');
    projectApi.files.mockResolvedValue({ success: true, message: 'ok', data: [{ id: 4, file_name: 'Budget.csv', file_size: 2048, uploader_name: 'Omar Ali', task: { uuid: 'task-uuid', title: 'Plan budget' }, can_delete: false, created_at: null }], meta: { current_page: 1, last_page: 1, per_page: 25, total: 1 } });
    renderProject('?tab=files');
    expect(await screen.findByText('Budget.csv')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Plan budget' })).toHaveAttribute('href', '/projects/project-uuid?tab=tasks&task=task-uuid');
    expect(screen.queryByRole('button', { name: 'Delete Budget.csv' })).not.toBeInTheDocument();
  });

  it('adds a milestone and completes an existing one', async () => {
    projectApi.milestones.mockResolvedValue([milestone]);
    projectApi.saveMilestone.mockResolvedValue(milestone);
    renderProject('?tab=milestones');
    expect(await screen.findByRole('link', { name: 'View linked tasks' })).toHaveAttribute('href', '/projects/project-uuid?tab=tasks&milestone=milestone-uuid');
    fireEvent.click(screen.getByRole('button', { name: 'Complete Beta launch' }));
    await waitFor(() => expect(projectApi.saveMilestone).toHaveBeenCalledWith('project-uuid', { completed: true }, 'milestone-uuid'));

    fireEvent.click(screen.getByRole('button', { name: 'Add milestone' }));
    const dialog = within(await screen.findByRole('dialog'));
    fireEvent.change(dialog.getByRole('textbox', { name: 'Milestone name' }), { target: { value: ' Go live ' } });
    fireEvent.change(dialog.getByRole('textbox', { name: 'Date' }), { target: { value: '2027-03-01' } });
    fireEvent.click(dialog.getByRole('button', { name: 'Add milestone' }));
    await waitFor(() => expect(projectApi.saveMilestone).toHaveBeenLastCalledWith('project-uuid', { title: 'Go live', description: null, due_date: '2027-03-01' }, undefined));
  });

  it('hides milestone controls from project members', async () => {
    authState.user = { ...authState.user!, id: 99 };
    projectApi.milestones.mockResolvedValue([milestone]);
    renderProject('?tab=milestones');
    expect(await screen.findByText('Beta launch')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Add milestone' })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Edit Beta launch' })).not.toBeInTheDocument();
  });

  it('shows who changed what on the activity tab', async () => {
    projectApi.activity.mockResolvedValue({ success: true, message: 'ok', data: [{ id: 1, action: 'task.created', actor_name: 'Omar Ali', description: 'Created task "Plan budget".', created_at: null }], meta: { current_page: 1, last_page: 1, per_page: 20, total: 1 } });
    renderProject('?tab=activity');
    expect(await screen.findByText('Created task "Plan budget".')).toBeInTheDocument();
    expect(screen.getByText('Omar Ali')).toBeInTheDocument();
  });
});
