import { SearchInput } from '@/components/ui/search-input';
import { ConfirmRemoveButton } from '@/components/ui/action-confirmation';
import { DateField } from '@/components/ui/date-field';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { formatCalendarDate, isCalendarDate } from '@/lib/calendar-date';
import { formatZonedTime } from '@/lib/zoned-time';
import { FormField } from '@/components/ui/form-field';
import { FormDialog, FormDialogActions } from '@/components/ui/form-dialog';
import { ChoiceOption, ChoiceSelect } from '@/components/ui/choice-select';
import { PageHeader } from '@/components/layout/primitives';
import { useEffect, useState, type ReactNode } from 'react';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { Link, useNavigate, useParams, useSearchParams } from 'react-router-dom';
import { Controller, useForm } from 'react-hook-form';
import { z } from 'zod';
import { Archive, FolderKanban, MoreHorizontal, Plus, Trash2 } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '@/components/ui/alert-dialog';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { EmptyState } from '@/components/feedback/EmptyState';
import { ErrorState } from '@/components/feedback/ErrorState';
import { LoadingState } from '@/components/feedback/LoadingState';
import { Input } from '@/components/ui/input';
import { Pagination } from '@/components/ui/pagination';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { WorkStatusBadge } from '@/components/ui/work-status-badge';
import { capitalize, cn } from '@/lib/utils';
import { Textarea } from '@/components/ui/textarea';
import { useAuth } from '@/features/auth/auth-hooks';
import { hasGlobalRole, hasPermission } from '@/features/auth/permissions';
import { useDebouncedValue } from '@/features/users/use-debounced-value';
import { DirectoryUserPicker } from '@/features/users/DirectoryUserPicker';
import { teamKeys } from '@/features/teams/team-queries';
import { TasksView } from '@/features/tasks/TasksRoute';
import { ProjectActivity } from './ProjectActivity';
import { ProjectFiles } from './ProjectFiles';
import { ProjectMilestones } from './ProjectMilestones';
import { ProjectProgress } from './ProjectProgress';
import { ProjectTeamAllocationPicker } from './ProjectTeamAllocationPicker';
import { projectKeys, useProject, useProjectAction, useProjectMembers, useProjectMilestones, useProjectTeams, useProjects, useSaveProject } from './project-queries';
import type { ApiDirectoryUser, ApiProject, ApiTeam, ProjectStatus, SaveProjectRequest } from '@/services/api/contracts';
import { projectApi } from '@/services/api/projectApi';

const formSchema = z.object({
  name: z.string().trim().min(1, 'Enter a project name.').max(255, 'Use 255 characters or fewer.'),
  description: z.string().max(5000, 'Use 5000 characters or fewer.'),
  status: z.enum(['planning', 'active', 'paused', 'completed']),
  priority: z.enum(['urgent', 'high', 'medium', 'low']),
  start_date: z.string().refine((value) => value === '' || isCalendarDate(value), 'Enter a valid date (YYYY-MM-DD).'),
  due_date: z.string().refine((value) => value === '' || isCalendarDate(value), 'Enter a valid date (YYYY-MM-DD).'),
});
type ProjectFormValues = z.infer<typeof formSchema>;

function errorMessage(error: unknown): string {
  if (typeof error === 'object' && error !== null && 'status' in error) {
    const status = error.status;
    if (status === 403) return 'You no longer have permission to access this project.';
    if (status === 404) return 'This project is unavailable or outside your access scope.';
    if (status === 422) return 'The project details were rejected. Review the fields and try again.';
  }
  return 'Hirgal could not complete this request. Check your connection and try again.';
}

export function ProjectsRoute() {
  const [searchParams, setSearchParams] = useSearchParams();
  const closeEditor = () => setSearchParams((current) => { const next = new URLSearchParams(current); next.delete('editor'); return next; }, { replace: true });
  const { user } = useAuth();
  const [search, setSearch] = useState('');
  const [status, setStatus] = useState('');
  const [priority, setPriority] = useState('');
  const [page, setPage] = useState(1);
  const [sort, setSort] = useState<'default' | 'name' | 'due_date'>('default');
  const debouncedSearch = useDebouncedValue(search.trim());
  const searchIsSettled = search.trim() === debouncedSearch;
  const query = useProjects({ page, per_page: 12, ...(sort === 'default' ? {} : { sort_by: sort, sort_direction: 'asc' }), ...(debouncedSearch ? { search: debouncedSearch } : {}), ...(status ? { status: status as ProjectStatus } : {}), ...(priority ? { priority: priority as 'urgent' | 'high' | 'medium' | 'low' } : {}) }, searchIsSettled);
  const projects = query.data?.data ?? [];
  return (
    <section aria-labelledby="projects-title" className="space-y-6">
      <PageHeader>
        <div className="space-y-2"><p className="text-sm font-medium text-primary">Workspaces</p><h1 className="text-2xl font-semibold tracking-tight" id="projects-title">Projects</h1><p className="max-w-2xl text-sm leading-6 text-muted-foreground">Browse projects you own or have joined.</p></div>
        {hasPermission(user, 'projects.create') ? <Button asChild><Link to="?editor=create"><Plus aria-hidden="true" className="size-4" />New project</Link></Button> : null}
      </PageHeader>
      <Card className="@container">
        <CardContent className="grid gap-3 pt-6 @min-[25rem]:grid-cols-2 @min-[48rem]:grid-cols-[minmax(0,1fr)_repeat(3,minmax(0,10rem))]">
          <label className="relative min-w-0 @min-[25rem]:col-span-2 @min-[48rem]:col-span-1">
            <span className="sr-only">Search projects</span>
            <SearchInput maxLength={100} onChange={(event) => { setSearch(event.target.value); setPage(1); }} placeholder="Search projects" value={search} />
          </label>
          <label className="min-w-0">
            <span className="sr-only">Filter by status</span>
            <ChoiceSelect aria-label="Filter by status" className="w-full" onValueChange={(nextValue) => { setStatus(nextValue); setPage(1); }} value={status}>
              <ChoiceOption value="">All statuses</ChoiceOption>
              {(['planning', 'active', 'paused', 'completed', 'archived'] as const).map((value) => <ChoiceOption key={value} value={value}>{capitalize(value)}</ChoiceOption>)}
            </ChoiceSelect>
          </label>
          <label className="min-w-0">
            <span className="sr-only">Filter by priority</span>
            <ChoiceSelect aria-label="Filter by priority" className="w-full" onValueChange={(nextValue) => { setPriority(nextValue); setPage(1); }} value={priority}>
              <ChoiceOption value="">All priorities</ChoiceOption>
              {(['urgent', 'high', 'medium', 'low'] as const).map((value) => <ChoiceOption key={value} value={value}>{capitalize(value)}</ChoiceOption>)}
            </ChoiceSelect>
          </label>
          <ChoiceSelect aria-label="Sort projects" value={sort} onValueChange={(nextValue) => { setSort(nextValue as typeof sort); setPage(1); }}>
            <ChoiceOption value="default">Newest first</ChoiceOption><ChoiceOption value="name">Name A–Z</ChoiceOption><ChoiceOption value="due_date">Due date</ChoiceOption>
          </ChoiceSelect>
        </CardContent>
      </Card>
      {query.isPending ? <LoadingState label="Loading projects" layout="cards" /> : query.isError ? <ErrorState description={errorMessage(query.error)} onRetry={() => void query.refetch()} title="Projects could not be loaded" /> : projects.length === 0 ? <EmptyState description="Projects you can access will appear here. Try a different search or create a project if you have permission." title="No projects found" /> : <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">{projects.map((project) => <ProjectCard key={project.uuid} project={project} />)}</div>}
      {query.data?.meta ? <Pagination currentPage={query.data.meta.current_page} onPageChange={setPage} totalPages={query.data.meta.last_page} /> : null}
    {searchParams.get('editor') === 'create' && <ProjectFormDialog onClose={closeEditor} />}
    </section>
  );
}

function ProjectCard({ project }: { project: ApiProject }) {
  return <Card className="transition-shadow hover:shadow-md"><CardHeader className="gap-3"><div className="flex items-start justify-between gap-3"><FolderKanban aria-hidden="true" className="size-5 text-primary" /><WorkStatusBadge status={project.status} /></div><CardTitle><Link className="hover:text-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" to={`/projects/${project.uuid}`}>{project.name}</Link></CardTitle><CardDescription>{project.description || 'No description provided.'}</CardDescription></CardHeader><CardContent className="space-y-3 text-sm"><div className="flex justify-between gap-3 text-muted-foreground"><span>{project.owner?.name ? `Owner: ${project.owner.name}` : 'Owner not listed'}</span><span>{project.members_count ?? 0} members</span></div><div className="flex justify-between gap-3 text-xs text-muted-foreground"><span>Priority: {capitalize(project.priority)}</span><span>{project.due_date ? `Due ${project.due_date}` : 'No due date'}</span></div>{project.progress && <ProjectProgress label={`${project.name} progress`} progress={project.progress} />}</CardContent></Card>;
}

const projectTabs = [
  { value: 'overview', label: 'Overview' },
  { value: 'tasks', label: 'Tasks' },
  { value: 'milestones', label: 'Milestones' },
  { value: 'files', label: 'Files' },
  { value: 'team', label: 'Team' },
  { value: 'activity', label: 'Activity' },
];

function NextMilestones({ projectUuid, today }: { projectUuid: string; today: string }) {
  const milestones = useProjectMilestones(projectUuid);
  const next = milestones.data?.filter((milestone) => milestone.completed_at === null).slice(0, 3) ?? [];
  return (
    <Card>
      <CardHeader><CardTitle>Next milestones</CardTitle></CardHeader>
      <CardContent className="space-y-3 text-sm">
        {milestones.isPending ? <LoadingState label="Loading milestones" layout="list" rows={2} />
          : milestones.isError ? <p className="text-muted-foreground">Milestones could not be loaded.</p>
          : next.length === 0 ? <p className="text-muted-foreground">No upcoming milestones.</p>
          : <ul className="space-y-2">{next.map((milestone) => (
            <li className="flex items-baseline justify-between gap-3" key={milestone.uuid}>
              <span className="min-w-0 font-medium wrap-anywhere">{milestone.title}</span>
              <span className={cn('shrink-0 text-xs', milestone.due_date < today ? 'font-medium text-destructive' : 'text-muted-foreground')}>
                {milestone.due_date < today && 'Overdue · '}{formatCalendarDate(milestone.due_date)}
              </span>
            </li>
          ))}</ul>}
        <Link className="inline-block text-primary hover:underline" to="?tab=milestones">View milestones</Link>
      </CardContent>
    </Card>
  );
}

export function ProjectDetailsRoute() {
  const [openedAt] = useState(() => Date.now());
  const [memberDialogOpen, setMemberDialogOpen] = useState(false);
  const [allocationOpen, setAllocationOpen] = useState(false);
  const [searchParams, setSearchParams] = useSearchParams();
  const closeEditor = () => setSearchParams((current) => { const next = new URLSearchParams(current); next.delete('editor'); return next; }, { replace: true });
  const { projectUuid = '' } = useParams();
  const { user } = useAuth();
  const navigate = useNavigate();
  const projectQuery = useProject(projectUuid);
  const [membersPageState, setMembersPageState] = useState<{ projectUuid: string; page: number } | null>(null);
  const membersPage = membersPageState?.projectUuid === projectUuid ? membersPageState.page : 1;
  function setMembersPage(page: number): void {
    setMembersPageState({ projectUuid, page });
  }
  const membersQuery = useProjectMembers(projectUuid, membersPage);
  const teamsQuery = useProjectTeams(projectUuid, searchParams.get('tab') === 'team' && hasPermission(user, 'teams.view'));
  const queryClient = useQueryClient();
  const memberMutation = useMutation({
    mutationFn: async (request: { memberId: number; role?: 'lead' | 'member' | 'viewer'; remove?: boolean }) => {
      if (request.remove) {
        await projectApi.removeMember(projectUuid, request.memberId);
        return;
      }
      await projectApi.updateMember(projectUuid, request.memberId, request.role ?? 'member');
    },
    onSuccess: async () => {
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: projectKeys.all }),
        queryClient.invalidateQueries({ queryKey: teamKeys.all }),
      ]);
    },
  });
  const addMember = useMutation({
    mutationFn: (request: { user_id: number; role: 'lead' | 'member' | 'viewer' }) => projectApi.addMember(projectUuid, request),
    onSuccess: async () => {
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: projectKeys.all }),
      ]);
    },
  });
  const teamMutation = useMutation({
    mutationFn: async (request: { teamUuid: string; remove?: boolean }) => {
      if (request.remove) {
        await projectApi.deallocateTeam(projectUuid, request.teamUuid);
        return;
      }
      await projectApi.allocateTeam(projectUuid, request.teamUuid);
    },
    onSuccess: async () => {
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: projectKeys.teams(projectUuid) }),
        queryClient.invalidateQueries({ queryKey: projectKeys.all }),
        queryClient.invalidateQueries({ queryKey: teamKeys.all }),
      ]);
    },
  });
  const [candidateUser, setCandidateUser] = useState<ApiDirectoryUser | null>(null);
  const [candidateTeamState, setCandidateTeamState] = useState<{ projectUuid: string; team: ApiTeam } | null>(null);
  const [candidateRole, setCandidateRole] = useState<'lead' | 'member' | 'viewer'>('member');
  const action = useProjectAction('archive');
  const remove = useProjectAction('remove');
  const [confirmAction, setConfirmAction] = useState<'archive' | 'remove' | null>(null);
  const project = projectQuery.data;
  const candidateTeam = candidateTeamState?.projectUuid === projectUuid ? candidateTeamState.team : null;
  function selectCandidateTeam(team: ApiTeam | null): void {
    setCandidateTeamState(team ? { projectUuid, team } : null);
  }
  if (projectQuery.isPending) return <LoadingState label="Loading project" layout="detail" />;
  if (projectQuery.isError || !project) return <ErrorState description={errorMessage(projectQuery.error)} onRetry={() => void projectQuery.refetch()} title="Project unavailable" />;
  const actorRole = hasGlobalRole(user, 'system-admin') || project.owner?.id === user?.id ? 'owner' : membersQuery.data?.data.find((member) => member.user.id === user?.id)?.role;
  const canLead = actorRole === 'owner' || actorRole === 'lead';
  const canEdit = hasPermission(user, 'projects.update') && canLead;
  const canArchive = hasPermission(user, 'projects.archive') && canLead && project.status !== 'archived';
  const canDelete = hasGlobalRole(user, 'system-admin') || (hasPermission(user, 'projects.delete') && actorRole === 'owner');
  const canManageMembers = hasPermission(user, 'projects.invite') && (actorRole === 'owner' || actorRole === 'lead');
  const canAllocateTeams = hasPermission(user, 'projects.update') && (actorRole === 'owner' || actorRole === 'lead') && hasPermission(user, 'teams.view');
  const canViewTasks = hasPermission(user, 'tasks.view');
  const tabs = projectTabs.filter(({ value }) => canViewTasks || (value !== 'tasks' && value !== 'files'));
  const tab = tabs.find(({ value }) => value === searchParams.get('tab'))?.value ?? 'overview';
  const today = formatZonedTime(openedAt, user?.timezone || 'UTC').slice(0, 10);
  function changeTab(value: string): void {
    setSearchParams({ tab: value }, { replace: true, preventScrollReset: true });
  }
  async function confirm(): Promise<void> {
    try {
      if (confirmAction === 'archive') await action.mutateAsync(projectUuid);
      if (confirmAction === 'remove') { await remove.mutateAsync(projectUuid); navigate('/projects'); }
      setConfirmAction(null);
    } catch {
      // Keep the confirmation open so the user can read the mutation error and retry or cancel.
    }
  }
  return <section aria-labelledby="project-detail-title" className="space-y-6">
    <PageHeader className="items-start"><div className="space-y-2"><Link className="text-sm text-primary hover:underline" to="/projects">Projects</Link><h1 className="text-2xl font-semibold tracking-tight" id="project-detail-title">{project.name}</h1><p className="max-w-3xl text-sm leading-6 text-muted-foreground">{project.description || 'No description provided.'}</p></div><div className="flex flex-wrap gap-2">{canEdit ? <Button asChild variant="outline"><Link to={`?tab=${tab}&editor=edit`}>Edit project</Link></Button> : null}{canArchive || canDelete ? <DropdownMenu><DropdownMenuTrigger asChild><Button aria-label="More project actions" size="icon" variant="outline"><MoreHorizontal aria-hidden="true" className="size-4" /></Button></DropdownMenuTrigger><DropdownMenuContent align="end">{canArchive ? <DropdownMenuItem onSelect={() => setConfirmAction('archive')}><Archive aria-hidden="true" />Archive project</DropdownMenuItem> : null}{canDelete ? <DropdownMenuItem className="text-destructive focus:text-destructive" onSelect={() => setConfirmAction('remove')}><Trash2 aria-hidden="true" />Delete project</DropdownMenuItem> : null}</DropdownMenuContent></DropdownMenu> : null}</div></PageHeader>
    {(action.isError || remove.isError) ? <p className="rounded-md border border-destructive/30 bg-destructive/5 p-3 text-sm text-destructive" role="alert">{errorMessage(action.error ?? remove.error)}</p> : null}
    <Tabs onValueChange={changeTab} value={tab}>
      <div className="overflow-x-auto"><TabsList aria-label="Project sections" className="justify-start">{tabs.map(({ value, label }) => <TabsTrigger key={value} value={value}>{label}</TabsTrigger>)}</TabsList></div>
      <TabsContent value="overview"><div className="grid items-start gap-4 lg:grid-cols-[minmax(0,1.3fr)_minmax(18rem,0.7fr)]">
        <Card><CardHeader><CardTitle>Project overview</CardTitle><CardDescription>Status, ownership and key dates.</CardDescription></CardHeader><CardContent className="grid gap-5 sm:grid-cols-2"><Detail label="Status" value={<WorkStatusBadge status={project.status} />} /><Detail label="Priority" value={project.priority} /><Detail label="Owner" value={project.owner?.name ?? 'Not listed'} /><Detail label="Members" value={membersQuery.data?.meta.total ?? project.members_count ?? 'Not available'} /><Detail label="Start date" value={project.start_date ?? 'Not set'} /><Detail label="Due date" value={project.due_date ?? 'Not set'} /></CardContent></Card>
        <div className="grid gap-4">
          {project.progress && <Card><CardHeader><CardTitle>Progress</CardTitle><CardDescription>Cancelled tasks are not counted.</CardDescription></CardHeader><CardContent className="space-y-4">
            <ProjectProgress label="Project progress" progress={project.progress} />
            <dl className="grid grid-cols-3 gap-2 text-center">{([['Done', project.progress.done], ['Open', project.progress.open], ['Overdue', project.progress.overdue]] as const).map(([label, count]) => <div className="rounded-lg border p-2" key={label}><dt className="text-xs text-muted-foreground">{label}</dt><dd className={cn('text-lg font-semibold tabular-nums', label === 'Overdue' && count > 0 && 'text-destructive')}>{count}</dd></div>)}</dl>
          </CardContent></Card>}
          <NextMilestones projectUuid={projectUuid} today={today} />
        </div>
      </div></TabsContent>
      {canViewTasks && <TabsContent value="tasks"><TasksView key={projectUuid} project={{ uuid: projectUuid, name: project.name }} user={user} /></TabsContent>}
      <TabsContent value="milestones"><ProjectMilestones key={projectUuid} canManage={canEdit} projectUuid={projectUuid} today={today} /></TabsContent>
      {canViewTasks && <TabsContent value="files"><ProjectFiles key={projectUuid} projectUuid={projectUuid} /></TabsContent>}
      <TabsContent value="team"><div className="grid items-start gap-4 lg:grid-cols-[minmax(0,1.3fr)_minmax(18rem,0.7fr)]">
    <Card><CardHeader><CardTitle>Project members</CardTitle><CardDescription>People on this project and what they can do here.</CardDescription></CardHeader><CardContent>{membersQuery.isPending ? <LoadingState label="Loading project members" /> : membersQuery.isError ? <ErrorState description={errorMessage(membersQuery.error)} onRetry={() => void membersQuery.refetch()} title="Members could not be loaded" /> : <><ul className="divide-y">{membersQuery.data?.data.map((member) => {
      const isProjectOwner = member.user.id === project.owner?.id;
      const assignableRoles = actorRole === 'owner' ? ['lead', 'member', 'viewer'] as const : ['member', 'viewer'] as const;
      return <li className="flex flex-wrap items-center justify-between gap-3 py-3 text-sm" key={member.id}><span className="font-medium">{member.user.name}<span className="ml-2 font-normal text-muted-foreground">{member.user.email}</span></span><div className="flex items-center gap-2"><span className="capitalize text-muted-foreground">{member.role}</span>{canManageMembers && !isProjectOwner ? <><ChoiceSelect aria-label={`Change ${member.user.name} project role`} className="h-9" onValueChange={(nextValue) => void memberMutation.mutateAsync({ memberId: member.id, role: nextValue as 'lead' | 'member' | 'viewer' })} value={member.role}>{assignableRoles.map((role) => <ChoiceOption key={role} value={role}>{capitalize(role)}</ChoiceOption>)}</ChoiceSelect><ConfirmRemoveButton disabled={memberMutation.isPending} title={`Remove ${member.user.name} from this project?`} onRemove={() => memberMutation.mutateAsync({ memberId: member.id, remove: true })} /></> : null}</div></li>;
    })}</ul>{membersQuery.data?.meta ? <Pagination currentPage={membersQuery.data.meta.current_page} onPageChange={setMembersPage} totalPages={membersQuery.data.meta.last_page} /> : null}{canManageMembers && hasPermission(user, 'users.view_directory') ? <><Button variant="outline" onClick={() => { addMember.reset(); setCandidateUser(null); setMemberDialogOpen(true); }}>Invite member</Button>{memberDialogOpen && <FormDialog title="Invite member" description="Choose a person and their workspace role." pending={addMember.isPending} onClose={() => setMemberDialogOpen(false)}><form className="mt-5 space-y-2 border-t pt-5" onSubmit={(event) => { event.preventDefault(); if (candidateUser) void addMember.mutateAsync({ user_id: candidateUser.id, role: candidateRole }).then(() => { setCandidateUser(null); setMemberDialogOpen(false); }).catch(() => {}); }}><div className="flex flex-wrap items-end gap-2"><div className="min-w-48 flex-1"><DirectoryUserPicker ariaLabel="Select a person to add" enabled={canManageMembers} excludeIds={(membersQuery.data?.data ?? []).map((member) => member.user.id)} onSelect={setCandidateUser} selectedId={candidateUser ? String(candidateUser.id) : ''} selectedUser={candidateUser} /></div><label className="text-sm"><span className="sr-only">New project role</span><ChoiceSelect aria-label="New project role" onValueChange={(nextValue) => setCandidateRole(nextValue as 'lead' | 'member' | 'viewer')} value={candidateRole}><ChoiceOption value="member">Member</ChoiceOption><ChoiceOption value="viewer">Viewer</ChoiceOption>{actorRole === 'owner' ? <ChoiceOption value="lead">Lead</ChoiceOption> : null}</ChoiceSelect></label></div>{addMember.isError && <p className="text-sm text-destructive" role="alert">{errorMessage(addMember.error)}</p>}<FormDialogActions pending={addMember.isPending} submitDisabled={!candidateUser} submitLabel="Add member" /></form></FormDialog>}</> : null}{canManageMembers && !hasPermission(user, 'users.view_directory') ? <p className="mt-4 text-sm text-muted-foreground">The people directory permission is required to choose a member.</p> : null}{addMember.isError || memberMutation.isError ? <p className="mt-3 text-sm text-destructive" role="alert">{errorMessage(addMember.error ?? memberMutation.error)}</p> : null}</>}</CardContent></Card>
    <Card><CardHeader><CardTitle>Project teams</CardTitle><CardDescription>Teams working on this project.</CardDescription></CardHeader><CardContent className="space-y-3">{!hasPermission(user, 'teams.view') ? <p className="text-sm text-muted-foreground">Your account cannot view allocated team details.</p> : teamsQuery.isPending ? <LoadingState label="Loading project teams" /> : teamsQuery.isError ? <p className="text-sm text-muted-foreground">{errorMessage(teamsQuery.error)}</p> : teamsQuery.data?.data.length ? teamsQuery.data.data.map((team) => <div className="flex items-center justify-between gap-2 rounded-md border p-3 text-sm" key={team.uuid}><Link className="min-w-0 hover:text-primary" to={`/teams/${team.uuid}`}><span className="block truncate font-medium">{team.name}</span><span className="mt-1 block text-muted-foreground">{team.leader?.name ?? 'No team lead listed'}</span></Link>{canAllocateTeams ? <ConfirmRemoveButton disabled={teamMutation.isPending} title={`Remove ${team.name} from this project?`} onRemove={() => teamMutation.mutateAsync({ teamUuid: team.uuid, remove: true })} /> : null}</div>) : <p className="text-sm text-muted-foreground">No teams are allocated to this project.</p>}{canAllocateTeams ? <><Button variant="outline" onClick={() => { teamMutation.reset(); selectCandidateTeam(null); setAllocationOpen(true); }}>Add team</Button>{allocationOpen && <FormDialog title="Allocate team" description="Choose a team to allocate to this project." pending={teamMutation.isPending} onClose={() => setAllocationOpen(false)}><form className="space-y-3" onSubmit={(event) => { event.preventDefault(); if (candidateTeam) teamMutation.mutate({ teamUuid: candidateTeam.uuid }, { onSuccess: () => { selectCandidateTeam(null); setAllocationOpen(false); } }); }}><ProjectTeamAllocationPicker allocatedTeamUuids={(teamsQuery.data?.data ?? []).map((team) => team.uuid)} enabled={canAllocateTeams} onSelect={selectCandidateTeam} selectedTeam={candidateTeam} />{teamMutation.isError && <p role="alert" className="text-sm text-destructive">{errorMessage(teamMutation.error)}</p>}<FormDialogActions pending={teamMutation.isPending} submitDisabled={!candidateTeam} submitLabel="Allocate team" /></form></FormDialog>}</> : null}{teamMutation.isError ? <p className="text-sm text-destructive" role="alert">{errorMessage(teamMutation.error)}</p> : null}</CardContent></Card>
      </div></TabsContent>
      <TabsContent value="activity"><ProjectActivity key={projectUuid} projectUuid={projectUuid} /></TabsContent>
    </Tabs>
    <AlertDialog onOpenChange={(open) => { if (!open && !action.isPending && !remove.isPending) setConfirmAction(null); }} open={Boolean(confirmAction)}>
      <AlertDialogContent>
        <AlertDialogHeader><AlertDialogTitle>{confirmAction === 'archive' ? 'Archive this project?' : 'Delete this project?'}</AlertDialogTitle><AlertDialogDescription>{confirmAction === 'archive' ? 'The project status will change to archived and its data will remain available.' : 'The project will be soft-deleted and disappear from normal project access.'}</AlertDialogDescription></AlertDialogHeader>
        {(action.isError || remove.isError) ? <p className="text-sm text-destructive" role="alert">{errorMessage(action.error ?? remove.error)}</p> : null}
        <AlertDialogFooter><AlertDialogCancel asChild><Button disabled={action.isPending || remove.isPending} variant="outline">Cancel</Button></AlertDialogCancel><AlertDialogAction asChild><Button disabled={action.isPending || remove.isPending} onClick={(event) => { event.preventDefault(); void confirm(); }} variant="destructive">{action.isPending || remove.isPending ? 'Working…' : confirmAction === 'archive' ? 'Archive project' : 'Delete project'}</Button></AlertDialogAction></AlertDialogFooter>
      </AlertDialogContent>
    </AlertDialog>
  {searchParams.get('editor') === 'edit' && <ProjectFormDialog onClose={closeEditor} />}
  </section>;
}

function Detail({ label, value }: { label: string; value: ReactNode }) { return <div><p className="text-xs font-medium uppercase tracking-wide text-muted-foreground">{label}</p><div className="mt-1 text-sm font-medium capitalize">{value}</div></div>; }

export function ProjectFormRoute() {
  const { projectUuid } = useParams();
  return <>
    {projectUuid ? <ProjectDetailsRoute /> : <ProjectsRoute />}
    <ProjectFormDialog />
  </>;
}

function ProjectFormDialog({ onClose }: { onClose?: () => void }) {
  const { projectUuid } = useParams();
  const navigate = useNavigate();
  const { user } = useAuth();
  const existing = useProject(projectUuid ?? '');
  const projectMembers = useProjectMembers(projectUuid ?? '');
  const save = useSaveProject(projectUuid);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const form = useForm<ProjectFormValues>({ defaultValues: { name: '', description: '', status: 'planning', priority: 'medium', start_date: '', due_date: '' } });
  const seeded = existing.data;
  const resetForm = form.reset;
  const close = onClose ?? (() => navigate(projectUuid ? `/projects/${projectUuid}` : '/projects', { replace: true }));
  const dialog = (content: React.ReactNode) => (
    <FormDialog title={projectUuid ? 'Edit project' : 'Create project'} description="Set the project details." pending={save.isPending} onClose={close} wide>
      {content}
    </FormDialog>
  );
  useEffect(() => {
    if (seeded) {
      resetForm({ name: seeded.name, description: seeded.description ?? '', status: seeded.status === 'archived' ? 'completed' : seeded.status, priority: seeded.priority, start_date: seeded.start_date ?? '', due_date: seeded.due_date ?? '' });
    }
  }, [resetForm, seeded]);
  if (projectUuid && existing.isPending) return dialog(<LoadingState label="Loading project" layout="form" className="mx-auto max-w-3xl" />);
  if (projectUuid && existing.isError) return dialog(<ErrorState description={errorMessage(existing.error)} onRetry={() => void existing.refetch()} title="Project unavailable" />);
  if (projectUuid && !seeded) return dialog(<ErrorState description="This project is unavailable." title="Project unavailable" />);
  const actorRole = hasGlobalRole(user, 'system-admin') || seeded?.owner?.id === user?.id ? 'owner' : projectMembers.data?.data.find((member) => member.user.id === user?.id)?.role;
  if (projectUuid && projectMembers.isPending && !existing.isPending) return dialog(<LoadingState label="Checking project access" layout="form" className="mx-auto max-w-3xl" />);
  if (projectUuid && seeded && !(hasPermission(user, 'projects.update') && (actorRole === 'owner' || actorRole === 'lead'))) return dialog(<ErrorState description="Project editing requires the project update permission and project owner or lead authority." title="Editing unavailable" />);
  if (!projectUuid && !hasPermission(user, 'projects.create')) return dialog(<ErrorState description="Your account cannot create projects." title="Creation unavailable" />);
  async function submit(values: ProjectFormValues): Promise<void> {
    const parsed = formSchema.safeParse(values);
    if (!parsed.success) { setErrors(Object.fromEntries(parsed.error.issues.map((issue) => [String(issue.path[0]), issue.message]))); return; }
    setErrors({});
    const request: SaveProjectRequest = { name: parsed.data.name, description: parsed.data.description || null, ...(seeded?.status === 'archived' ? {} : { status: parsed.data.status }), priority: parsed.data.priority, start_date: parsed.data.start_date || null, due_date: parsed.data.due_date || null };
    try { const project = await save.mutateAsync(request); if (onClose) onClose(); else navigate(`/projects/${project.uuid}`, { replace: true }); } catch { /* Mutation error is rendered below. */ }
  }
  return dialog(
    <form className="space-y-5" noValidate onSubmit={form.handleSubmit(submit)}>
      <Field label="Project name" error={errors.name}>
        <Input {...form.register('name')} autoComplete="off" />
      </Field>
      <Field label="Description" error={errors.description}>
        <Textarea {...form.register('description')} rows={4} />
      </Field>
      <div className="grid gap-4 sm:grid-cols-2">
        {seeded?.status === 'archived' ? (
          <Field label="Status" error={undefined}>
            <p className="flex h-10 items-center rounded-md border bg-muted px-3 text-sm">Archived (unchanged when editing)</p>
          </Field>
        ) : (
          <FormField label="Status" error={errors.status} htmlFor="project-status">
            {(props) => <Controller control={form.control} name="status" render={({ field }) => (
              <ChoiceSelect {...props} name={field.name} value={field.value} onValueChange={field.onChange}>
                <ChoiceOption value="planning">Planning</ChoiceOption>
                <ChoiceOption value="active">Active</ChoiceOption>
                <ChoiceOption value="paused">Paused</ChoiceOption>
                <ChoiceOption value="completed">Completed</ChoiceOption>
              </ChoiceSelect>
            )} />}
          </FormField>
        )}
        <FormField label="Priority" error={errors.priority} htmlFor="project-priority">
          {(props) => <Controller control={form.control} name="priority" render={({ field }) => (
            <ChoiceSelect {...props} name={field.name} value={field.value} onValueChange={field.onChange}>
              <ChoiceOption value="urgent">Urgent</ChoiceOption>
              <ChoiceOption value="high">High</ChoiceOption>
              <ChoiceOption value="medium">Medium</ChoiceOption>
              <ChoiceOption value="low">Low</ChoiceOption>
            </ChoiceSelect>
          )} />}
        </FormField>
        {([{ name: 'start_date', label: 'Start date' }, { name: 'due_date', label: 'Due date' }] as const).map(({ name, label }) => (
          <FormField key={name} label={label} error={errors[name]} htmlFor={'project-' + name}>
            {(props) => <Controller control={form.control} name={name} render={({ field }) => (
              <DateField {...props} aria-label={label} name={name} value={field.value} onValueChange={field.onChange} />
            )} />}
          </FormField>
        ))}
      </div>
      {save.isError && <p className="text-sm text-destructive" role="alert">{errorMessage(save.error)}</p>}
      <FormDialogActions pending={save.isPending} submitLabel={projectUuid ? 'Save changes' : 'Create project'} />
    </form>
  );
}

function Field({ label, error, children }: { label: string; error: string | undefined; children: React.ReactNode }) { return <label className="block space-y-1.5 text-sm font-medium">{label}{children}{error ? <span className="block text-xs font-normal text-destructive" role="alert">{error}</span> : null}</label>; }
