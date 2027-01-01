import {
  createBrowserRouter,
  Navigate,
  type RouteObject,
} from 'react-router-dom';
import { AuthenticatedRouteLayout } from '@/app/router/routes/AuthenticatedRouteLayout';
import { DesignSystemLoadingFallback } from '@/app/router/routes/DesignSystemLoadingFallback';
import { NotFoundRoute } from '@/app/router/routes/NotFoundRoute';
import {
  AcceptInvitationPage,
  AccountSettingsPage,
  ActivityPage,
  AppointmentsPage,
  ChangePasswordPage,
  DashboardPage,
  ForgotPasswordPage,
  HabitDetailsPage,
  HabitFormPage,
  HabitsPage,
  LoginPage,
  MyWorkPage,
  NotificationsPage,
  ProjectDetailsPage,
  ProjectFormPage,
  ProjectsPage,
  ReportsPage,
  ResetPasswordPage,
  TeamDetailsPage,
  TeamFormPage,
  TeamsPage,
  TasksPage,
  TwoFactorChallengePage,
  UserDetailsPage,
  UsersPage,
} from '@/app/router/routes/LazyPages';
import {
  RequireAnyPermission,
  RedirectAuthenticatedUser,
  RequirePermission,
  RequireAuthenticated,
} from '@/features/auth/components/AuthRouteGuards';

const routes: RouteObject[] = [
  {
    path: '/',
    element: <Navigate to="/dashboard" replace />,
  },
  {
    path: '/login',
    element: (
      <RedirectAuthenticatedUser>
      <LoginPage />
      </RedirectAuthenticatedUser>
    ),
  },
  {
    path: '/two-factor-challenge',
    element: (
      <RedirectAuthenticatedUser>
        <TwoFactorChallengePage />
      </RedirectAuthenticatedUser>
    ),
  },
  { path: '/forgot-password', element: <ForgotPasswordPage /> },
  { path: '/reset-password', element: <ResetPasswordPage /> },
  { path: '/invitations/accept', element: <RedirectAuthenticatedUser><AcceptInvitationPage /></RedirectAuthenticatedUser> },
  {
    element: (
      <RequireAuthenticated>
        <AuthenticatedRouteLayout />
      </RequireAuthenticated>
    ),
    children: [
      { path: '/dashboard', element: <DashboardPage /> },
      { path: '/profile', element: <AccountSettingsPage /> },
      { path: '/settings/account', element: <AccountSettingsPage /> },
      { path: '/change-password', element: <ChangePasswordPage /> },
      { path: '/notifications', element: <NotificationsPage /> },
      { path: '/activity', element: <ActivityPage /> },
      { path: '/my-work', element: <RequirePermission permission="tasks.view"><MyWorkPage /></RequirePermission> },
      { path: '/reports', element: <RequirePermission permission="tasks.view"><ReportsPage /></RequirePermission> },
      { path: '/appointments', element: <RequirePermission permission="appointments.view"><AppointmentsPage /></RequirePermission> },
      {
        path: '/users',
        element: (
          <RequireAnyPermission permissions={['users.view_directory', 'users.view']}>
            <UsersPage />
          </RequireAnyPermission>
        ),
      },
      {
        path: '/users/:userId',
        element: (
          <RequirePermission permission="users.view">
            <UserDetailsPage />
          </RequirePermission>
        ),
      },
      {
        path: '/projects',
        element: <RequirePermission permission="projects.view"><ProjectsPage /></RequirePermission>,
      },
      { path: '/projects/new', element: <ProjectFormPage /> },
      { path: '/projects/:projectUuid/edit', element: <ProjectFormPage /> },
      { path: '/projects/:projectUuid', element: <RequirePermission permission="projects.view"><ProjectDetailsPage /></RequirePermission> },
      {
        path: '/teams',
        element: <RequirePermission permission="teams.view"><TeamsPage /></RequirePermission>,
      },
      { path: '/teams/new', element: <TeamFormPage /> },
      { path: '/teams/:teamUuid/edit', element: <TeamFormPage /> },
      { path: '/teams/:teamUuid', element: <RequirePermission permission="teams.view"><TeamDetailsPage /></RequirePermission> },
      {
        path: '/habits',
        element: <RequirePermission permission="habits.manage"><HabitsPage /></RequirePermission>,
      },
      {
        path: '/habits/new',
        element: <RequirePermission permission="habits.manage"><HabitFormPage /></RequirePermission>,
      },
      {
        path: '/habits/:habitUuid/edit',
        element: <RequirePermission permission="habits.manage"><HabitFormPage /></RequirePermission>,
      },
      {
        path: '/habits/:habitUuid',
        element: <RequirePermission permission="habits.manage"><HabitDetailsPage /></RequirePermission>,
      },
      {
        path: '/tasks',
        element: <TasksPage />,
      },
    ],
  },
  {
    path: '*',
    element: <NotFoundRoute />,
  },
];

if (import.meta.env.DEV) {
  routes.push({
    path: '/dev/design-system',
    HydrateFallback: DesignSystemLoadingFallback,
    lazy: async () => {
      const { DesignSystemShowcaseRoute } = await import(
        '@/app/router/routes/DesignSystemShowcaseRoute'
      );

      return { Component: DesignSystemShowcaseRoute };
    },
  });
}

export const router = createBrowserRouter(routes);
