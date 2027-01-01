export interface ApiMeta {
  current_page?: number;
  last_page?: number;
  per_page?: number;
  total?: number;
}

export interface ApiSuccess<TData> {
  success: true;
  message: string;
  data: TData;
  meta?: ApiMeta;
}

export interface ApiErrorResponse {
  success: false;
  message: string;
  errors: unknown;
  error_code?: string;
}

export type ApiResponse<TData> = ApiSuccess<TData> | ApiErrorResponse;

export type AccountStatus = 'active' | 'suspended' | 'pending';

export interface ApiRole {
  id: number;
  name: string;
  slug: string;
  description: string | null;
  is_system: boolean;
}

export interface ApiUserProfile {
  id: number;
  phone: string | null;
  job_title: string | null;
  department: string | null;
  bio: string | null;
  notification_preferences: Record<string, unknown>;
  theme_preference: string;
  locale: string;
  date_format: string;
  time_format: string;
  created_at: string | null;
  updated_at: string | null;
}

export type GlobalRoleSlug =
  | 'system-admin'
  | 'project-manager'
  | 'team-leader'
  | 'member';

export type ProjectContextRole = 'owner' | 'lead' | 'member' | 'viewer';

export interface ApiUser {
  id: number;
  name: string;
  email: string;
  account_status: AccountStatus;
  avatar_url: string | null;
  timezone: string;
  email_verified_at?: string | null;
  pending_email?: string | null;
  two_factor_enabled?: boolean;
  recovery_codes_remaining?: number;
  last_login_at?: string | null;
  created_at?: string | null;
  updated_at?: string | null;
  profile?: ApiUserProfile | null;
  roles?: ApiRole[];
  permissions?: string[];
}

export interface ApiDirectoryUser {
  id: number;
  name: string;
  email: string;
  avatar_url: string | null;
  timezone: string;
  job_title: string | null;
  department: string | null;
  role?: string | null;
}

export interface ApiPaginatedResponse<TData> extends ApiSuccess<TData[]> {
  meta: Required<ApiMeta>;
}

export interface UserListFilters {
  page?: number;
  per_page?: number;
  search?: string;
  status?: AccountStatus;
  role?: string;
  sort_by?: 'id' | 'name' | 'email' | 'created_at' | 'last_login_at';
  sort_direction?: 'asc' | 'desc';
}

export interface UserDirectoryFilters {
  page?: number;
  per_page?: number;
  search?: string;
  department?: string;
}

export interface CreateUserRequest {
  name: string;
  email: string;
  password: string;
  password_confirmation: string;
}

export interface UpdateUserRequest {
  name?: string;
  email?: string;
  timezone?: string | null;
  role_id?: number;
}

export interface AuthTokenData {
  access_token: string;
  token_type: 'Bearer';
  two_factor_required?: false;
  user: ApiUser;
}

export interface TwoFactorChallengeResponse {
  two_factor_required: true;
  challenge_token: string;
  expires_at: string;
}

export type LoginResponseData = AuthTokenData | TwoFactorChallengeResponse;

export interface VerifyTwoFactorRequest {
  challenge_token: string;
  code?: string;
  recovery_code?: string;
  device_name?: string;
}

export interface LoginRequest {
  email: string;
  password: string;
  device_name?: string;
  two_factor_code?: string;
}

export interface ForgotPasswordRequest {
  email: string;
}

export interface ResetPasswordRequest {
  email: string;
  token: string;
  password: string;
  password_confirmation: string;
}

export interface ChangePasswordRequest {
  current_password: string;
  password: string;
  password_confirmation: string;
  logout_other_devices?: boolean;
}

export interface UpdateProfileRequest {
  name?: string;
  timezone?: string | null;
  avatar_url?: string | null;
  phone?: string | null;
  job_title?: string | null;
  department?: string | null;
  bio?: string | null;
  theme_preference?: 'light' | 'dark' | 'system';
  locale?: 'en';
  date_format?: 'Y-m-d' | 'd/m/Y' | 'm/d/Y';
  time_format?: '12h' | '24h';
  notification_preferences?: Record<string, unknown>;
}

export interface AccountSession {
  id: string;
  kind: 'browser' | 'token';
  label: string;
  ip_address: string | null;
  last_active_at: string | null;
  created_at: string | null;
  current: boolean;
}

export interface AccountSessionList {
  sessions: AccountSession[];
  tracks_browser_sessions: boolean;
}

export interface AccountSecurityEvent {
  id: number;
  action: string;
  description: string;
  created_at: string;
}

export interface TwoFactorSetup {
  secret: string;
  provisioning_uri: string;
  issuer: string;
}

export interface TwoFactorConfirmation {
  recovery_codes: string[];
}

export interface AccountExport {
  exported_at?: string;
  identity?: Record<string, unknown>;
  profile?: Record<string, unknown> | null;
  roles?: string[];
  security?: Record<string, unknown>;
  [key: string]: unknown;
}

export interface AccountNotificationPreferences {
  email_notifications?: boolean;
  in_app_notifications?: boolean;
  security_alerts?: boolean;
  login_alerts?: boolean;
  workspace_invitations?: boolean;
  system_announcements?: boolean;
  activity_notifications?: boolean;
  email?: boolean;
  in_app?: boolean;
}

export type ProjectStatus = 'planning' | 'active' | 'paused' | 'completed' | 'archived';
export type ProjectPriority = 'urgent' | 'high' | 'medium' | 'low';
export type ProjectMemberRoleName = 'owner' | 'lead' | 'member' | 'viewer';
export type TeamMemberRoleName = 'leader' | 'member';

export type ApiTaskStatus = 'backlog' | 'todo' | 'in_progress' | 'in_review' | 'done' | 'cancelled';

export interface ApiDashboardTasks {
  by_status: Record<ApiTaskStatus, number>;
  due_today: number;
  overdue: number;
  overdue_by_age: { week: number; month: number; older: number };
  deadlines: { date: string; count: number }[];
  weekly_completed: { week_start: string; count: number }[];
  needs_action: { uuid: string; title: string; status: ApiTaskStatus; due_date: string | null; project: string | null }[];
}

export interface ApiDashboardSummary {
  today: string;
  active_projects: number | null;
  tasks: ApiDashboardTasks | null;
}

export interface TaskReportFilters {
  group: 'project' | 'team' | 'person';
  date_by: 'due' | 'created' | 'completed';
  from?: string;
  to?: string;
}

export interface ApiTaskReportRow {
  id: string | null;
  name: string;
  total: number;
  done: number;
  open: number;
  overdue: number;
  cancelled: number;
  completion: number | null;
}

export interface ApiTaskReport {
  rows: ApiTaskReportRow[];
  totals: ApiTaskReportRow;
}

export interface ApiSearchResults {
  tasks: { uuid: string; title: string; status: ApiTaskStatus; project: string | null }[];
  projects: { uuid: string; name: string; status: string }[];
  people: { id: number; name: string; job_title: string | null; avatar_url: string | null }[];
}

export interface ApiTaskProgress {
  done: number;
  open: number;
  overdue: number;
}

export interface ApiMilestone {
  uuid: string;
  title: string;
  description: string | null;
  due_date: string;
  completed_at: string | null;
  progress?: ApiTaskProgress;
}

export interface SaveMilestoneRequest {
  title?: string;
  description?: string | null;
  due_date?: string;
  completed?: boolean;
}

export interface ApiTaskFile {
  id: number;
  file_name: string;
  file_size: number;
  uploader_name: string | null;
  task: { uuid: string; title: string };
  can_delete: boolean;
  created_at: string | null;
}

export interface ApiActivityItem {
  id: number;
  action: string;
  actor_name: string | null;
  description: string | null;
  created_at: string | null;
}

export interface ApiProject {
  id: number;
  uuid: string;
  name: string;
  slug: string;
  description: string | null;
  status: ProjectStatus;
  priority: ProjectPriority;
  owner?: ApiDirectoryUser | null;
  start_date: string | null;
  due_date: string | null;
  completed_at: string | null;
  settings: Record<string, unknown> | null;
  members_count?: number;
  /** Absent when the account cannot view tasks. */
  progress?: ApiTaskProgress;
  created_at: string | null;
  updated_at: string | null;
}

export interface ApiTeam {
  id: number;
  uuid: string;
  name: string;
  slug: string;
  description: string | null;
  leader?: ApiDirectoryUser | null;
  capabilities?: { update: boolean; manage_members: boolean };
  members_count?: number;
  created_at: string | null;
  updated_at: string | null;
}

export interface ApiProjectMember {
  id: number;
  project_id: number;
  user: ApiDirectoryUser;
  role: ProjectMemberRoleName;
  joined_at: string | null;
  created_at: string | null;
  updated_at: string | null;
}

export interface ApiTeamMember {
  id: number;
  team_id: number;
  user: ApiDirectoryUser;
  role: TeamMemberRoleName;
  joined_at: string | null;
  created_at: string | null;
  updated_at: string | null;
}

export interface ProjectFilters {
  page?: number;
  per_page?: number;
  search?: string;
  status?: ProjectStatus;
  priority?: ProjectPriority;
  sort_by?: 'name' | 'slug' | 'status' | 'priority' | 'start_date' | 'due_date' | 'created_at' | 'updated_at';
  sort_direction?: 'asc' | 'desc';
}

export interface TeamFilters {
  page?: number;
  per_page?: number;
  search?: string;
  sort_by?: 'name' | 'slug' | 'created_at' | 'updated_at';
  sort_direction?: 'asc' | 'desc';
}

export interface SaveProjectRequest {
  name: string;
  description?: string | null;
  status?: Exclude<ProjectStatus, 'archived'>;
  priority?: ProjectPriority;
  start_date?: string | null;
  due_date?: string | null;
  settings?: Record<string, unknown> | null;
}

export interface SaveTeamRequest {
  name: string;
  description?: string | null;
  leader_id?: number | null;
}

export interface SaveProjectMemberRequest {
  user_id: number;
  role: Exclude<ProjectMemberRoleName, 'owner'>;
}

export interface SaveTeamMemberRequest {
  user_id: number;
  role: TeamMemberRoleName;
}

export type HabitFrequency = 'daily' | 'custom';

export type HabitLogStatus = 'completed' | 'skipped' | 'failed';

export type HabitTargetDay = 'mon' | 'tue' | 'wed' | 'thu' | 'fri' | 'sat' | 'sun';

export interface HabitStats {
  current_streak: number;
  longest_streak: number;
  total_completed: number;
  total_skipped: number;
  total_failed: number;
  completion_rate: number;
}

export interface ApiHabitActivity {
  from: string;
  through: string;
  days: { date: string; completed: number }[];
}

export interface ApiHabitLog {
  id: number;
  logged_date: string;
  status: HabitLogStatus;
  notes: string | null;
  created_at: string | null;
  updated_at: string | null;
}

export interface ApiHabitWeekDay {
  date: string;
  is_scheduled: boolean;
  can_check_in: boolean;
  log: ApiHabitLog | null;
}

export interface ApiHabit {
  uuid: string;
  title: string;
  description: string | null;
  frequency: HabitFrequency;
  target_days: HabitTargetDay[] | null;
  color: string | null;
  is_archived: boolean;
  current_streak: number | null;
  longest_streak: number | null;
  stats: HabitStats | null;
  latest_logs?: ApiHabitLog[];
  week?: ApiHabitWeekDay[];
  created_at: string | null;
  updated_at: string | null;
}

export interface ApiHabitWithoutStats {
  uuid: string;
  title: string;
  description: string | null;
  frequency: HabitFrequency;
  target_days: HabitTargetDay[] | null;
  color: string | null;
  is_archived: boolean;
  current_streak: null;
  longest_streak: null;
  stats: null;
  created_at: string | null;
  updated_at: string | null;
}

export interface HabitFilters {
  page?: number;
  per_page?: number;
  is_archived?: boolean;
  frequency?: HabitFrequency;
  search?: string;
  week_start?: string;
}

export interface HabitLogFilters {
  page?: number;
  per_page?: number;
  from?: string;
  to?: string;
  status?: HabitLogStatus;
}

export interface SaveHabitRequest {
  title: string;
  description?: string | null;
  frequency: HabitFrequency;
  target_days?: HabitTargetDay[] | null;
  color?: string | null;
}

export interface SaveHabitLogRequest {
  logged_date: string;
  status: HabitLogStatus;
  notes?: string | null;
}

export interface HabitLogStoreResponse {
  log: ApiHabitLog;
  stats: HabitStats;
}

export interface ApiDailyOverviewItem {
  habit: ApiHabit;
  is_scheduled: boolean;
  log: ApiHabitLog | null;
}

export interface ApiDailyOverview {
  date: string;
  timezone: string;
  habits: ApiDailyOverviewItem[];
}
