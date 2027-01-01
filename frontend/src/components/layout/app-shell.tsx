import './overview-motion.css';
import { Container } from '@/components/layout/primitives';
import {
  Activity,
  CalendarDays,
  ChartColumn,
  CheckSquare,
  ChevronDown,
  ClipboardList,
  FolderKanban,
  History,
  LayoutDashboard,
  Menu,
  MessageSquareText,
  Palette,
  PanelLeftClose,
  PanelLeftOpen,
  Users,
  UsersRound,
  type LucideIcon,
} from 'lucide-react';
import { Link, NavLink, useLocation } from 'react-router-dom';
import { useId, useRef, useState, type CSSProperties } from 'react';
import {
  Dialog,
  DialogClose,
  DialogContent,
  DialogDescription,
  DialogTitle,
  DialogTrigger,
} from '@/components/ui/dialog';
import { Button } from '@/components/ui/button';
import { Separator } from '@/components/ui/separator';
import { ThemeSwitcher } from '@/components/navigation/theme-switcher';
import { NotificationBell } from '@/components/navigation/NotificationBell';
import { UserMenu } from '@/components/navigation/user-menu';
import { BrandLogo } from '@/components/common/BrandLogo';
import { GlobalSearch } from '@/features/search/GlobalSearch';
import { useAuth } from '@/features/auth/auth-hooks';
import { hasPermission } from '@/features/auth/permissions';
import { hasAnyPermission } from '@/features/auth/permissions';
import { cn } from '@/lib/utils';
import type { ApiUser } from '@/services/api/contracts';

type NavigationItemConfig = {
  label: string;
  icon: LucideIcon;
  to?: string;
  status?: 'planned';
  requiredPermission?: string;
  requiredPermissions?: readonly string[];
};

type NavigationGroupConfig = {
  label: string;
  items: NavigationItemConfig[];
};

const navigationGroups: NavigationGroupConfig[] = [
  {
    label: 'Workspace',
    items: [
      { label: 'Dashboard', icon: LayoutDashboard, to: '/dashboard' },
      { label: 'My work', icon: ClipboardList, to: '/my-work', requiredPermission: 'tasks.view' },
      { label: 'Projects', icon: FolderKanban, to: '/projects', requiredPermission: 'projects.view' },
      { label: 'Teams', icon: UsersRound, to: '/teams', requiredPermission: 'teams.view' },
      { label: 'Tasks', icon: CheckSquare, to: '/tasks' },
      { label: 'Reports', icon: ChartColumn, to: '/reports', requiredPermission: 'tasks.view' },
    ],
  },
  {
    label: 'Personal',
    items: [
      { label: 'Appointments', icon: CalendarDays, to: '/appointments', requiredPermission: 'appointments.view' },
      {
        label: 'Habits',
        icon: Activity,
        to: '/habits',
        requiredPermission: 'habits.manage',
      },
      { label: 'Follow-up inbox', icon: MessageSquareText, to: '/notifications' },
    ],
  },
  {
    label: 'Administration',
    items: [
      {
        label: 'People & access',
        icon: Users,
        to: '/users',
        requiredPermissions: ['users.view_directory', 'users.view'],
      },
      { label: 'Activity', icon: History, to: '/activity' },
    ],
  },
  ...(import.meta.env.DEV
    ? [
        {
          label: 'Developer',
          items: [
            {
              label: 'Design system',
              icon: Palette,
              to: '/dev/design-system',
            },
          ],
        },
      ]
    : []),
];

interface SidebarProps {
  onNavigate?: () => void;
  session?: WorkspaceSession | undefined;
}

interface WorkspaceSession {
  user: ApiUser;
  frontendUrl: string;
  logout: () => void;
}

function Sidebar({ onNavigate, session }: SidebarProps) {
  const { pathname } = useLocation();
  const { user: apiUser } = useAuth();
  const user = session?.user ?? apiUser;

  return (
    <div className="flex h-full flex-col bg-sidebar text-sidebar-foreground">
      <div className="flex h-16 items-center gap-3 px-5">
        <Link
          aria-label="Hirgal dashboard"
          className="flex min-w-0 flex-1 items-center gap-3 rounded-md focus-visible:outline-2 focus-visible:outline-ring"
          onClick={onNavigate}
          to="/dashboard"
        >
          <BrandLogo className="shrink-0 object-contain" height={36} variant="compact" width={36} />
          <span className="truncate text-sm font-semibold tracking-[0.08em]">HIRGAL</span>
        </Link>
        <Button
          aria-label="Select workspace"
          className="size-8 text-sidebar-muted hover:text-sidebar-foreground"
          disabled
          size="icon"
          variant="ghost"
        >
          <ChevronDown aria-hidden="true" className="size-4" />
        </Button>
      </div>
      <Separator className="bg-border/80" />
      <nav aria-label="Main navigation" className="flex-1 space-y-7 overflow-y-auto px-3 py-5">
        {navigationGroups.map((group) => {
          const visibleItems = group.items.filter((item) => {
            if (!item.requiredPermission) {
              return item.requiredPermissions
                ? user
                  ? hasAnyPermission(user, item.requiredPermissions)
                  : true
                : true;
            }

            return user ? hasPermission(user, item.requiredPermission) : true;
          });

          if (visibleItems.length === 0) {
            return null;
          }

          return (
          <section aria-label={group.label} key={group.label}>
            <h2 className="mb-2 px-2 text-xs font-semibold uppercase tracking-[0.12em] text-sidebar-muted" data-typography="secondary">
              {group.label}
            </h2>
            <ul className="space-y-1">
              {visibleItems.map((item) => {
                const Icon = item.icon;
                const isActive = item.to === pathname;

                return (
                  <li key={item.label}>
                    {item.to ? (
                      <NavLink
                        aria-current={isActive ? 'page' : undefined}
                        className={({ isActive: routeIsActive }) =>
                          cn(
                            'flex min-h-10 items-center gap-3 rounded-md px-2.5 text-sm transition-colors hover:bg-sidebar-active/70 hover:text-sidebar-active-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring',
                            routeIsActive
                              ? 'bg-sidebar-active font-medium text-sidebar-active-foreground'
                              : 'text-sidebar-foreground',
                          )
                        }
                        onClick={onNavigate}
                        to={item.to}
                      >
                        <Icon aria-hidden="true" className="size-4 shrink-0" />
                        <span className="flex-1 truncate">{item.label}</span>
                      </NavLink>
                    ) : (
                      <span
                        aria-disabled="true"
                        className="flex min-h-10 cursor-not-allowed items-center gap-3 rounded-md px-2.5 text-sm text-sidebar-muted opacity-80"
                        title="Planned for a future phase"
                      >
                        <Icon aria-hidden="true" className="size-4 shrink-0" />
                        <span className="flex-1 truncate">{item.label}</span>
                        <span className="rounded border border-border/70 px-1.5 py-0.5 text-[0.625rem] leading-none">
                          Planned
                        </span>
                      </span>
                    )}
                  </li>
                );
              })}
            </ul>
          </section>
          );
        })}
      </nav>
    </div>
  );
}

interface BreadcrumbsProps {
  current: string;
}

function Breadcrumbs({ current }: BreadcrumbsProps) {
  return (
    <nav aria-label="Breadcrumb">
      <ol className="flex items-center gap-2 text-sm">
        <li>
          <Link className="text-muted-foreground hover:text-foreground" to="/dashboard">
            Workspace
          </Link>
        </li>
        <li aria-hidden="true" className="text-muted-foreground">/</li>
        <li aria-current="page" className="font-medium text-foreground">{current}</li>
      </ol>
    </nav>
  );
}

interface AppShellProps {
  children: React.ReactNode;
  breadcrumb: string;
  session?: WorkspaceSession;
  narrow?: boolean;
}

const SIDEBAR_MIN_WIDTH = 200;
const SIDEBAR_MAX_WIDTH = 360;
const SIDEBAR_RESIZE_STEP = 16;

function AppShell({ breadcrumb, children, session, narrow = false }: AppShellProps) {
  const { user } = useAuth();
  const [mobileNavigationOpen, setMobileNavigationOpen] = useState(false);
  const [desktopNavigationOpen, setDesktopNavigationOpen] = useState(true);
  const [sidebarWidth, setSidebarWidth] = useState(256);
  const sidebarId = useId();
  const resizeStart = useRef<{ pointerId: number; x: number; width: number } | null>(null);

  function resizeSidebar(width: number) {
    setSidebarWidth(Math.min(SIDEBAR_MAX_WIDTH, Math.max(SIDEBAR_MIN_WIDTH, width)));
  }

  return (
    <div
      className="min-h-svh bg-background"
      style={{ '--sidebar-width': `${desktopNavigationOpen ? sidebarWidth : 0}px` } as CSSProperties}
    >
      <aside
        className={cn('fixed inset-y-0 left-0 z-30 hidden w-[var(--sidebar-width)] border-r border-border bg-sidebar', desktopNavigationOpen && 'md:block')}
        id={sidebarId}
      >
        <Sidebar session={session} />
        <div
          aria-controls={sidebarId}
          aria-label="Resize sidebar"
          aria-orientation="vertical"
          aria-valuemax={SIDEBAR_MAX_WIDTH}
          aria-valuemin={SIDEBAR_MIN_WIDTH}
          aria-valuenow={sidebarWidth}
          className="absolute inset-y-0 -right-1 w-2 touch-none cursor-col-resize select-none after:absolute after:left-1/2 after:top-1/2 after:h-8 after:w-1 after:-translate-x-1/2 after:-translate-y-1/2 after:rounded-full after:bg-muted-foreground/35 hover:bg-ring/35 focus-visible:bg-ring/50 focus-visible:outline-none"
          role="separator"
          tabIndex={0}
          onKeyDown={(event) => {
            const widths: Record<string, number> = {
              ArrowLeft: sidebarWidth - SIDEBAR_RESIZE_STEP,
              ArrowRight: sidebarWidth + SIDEBAR_RESIZE_STEP,
              Home: SIDEBAR_MIN_WIDTH,
              End: SIDEBAR_MAX_WIDTH,
            };
            const width = widths[event.key];
            if (typeof width === 'number') {
              event.preventDefault();
              resizeSidebar(width);
            }
          }}
          onPointerDown={(event) => {
            if (!event.isPrimary || event.button !== 0) return;
            event.currentTarget.setPointerCapture(event.pointerId);
            resizeStart.current = { pointerId: event.pointerId, x: event.clientX, width: sidebarWidth };
          }}
          onPointerMove={(event) => {
            const start = resizeStart.current;
            if (start?.pointerId === event.pointerId) {
              resizeSidebar(Math.round(start.width + event.clientX - start.x));
            }
          }}
          onLostPointerCapture={() => { resizeStart.current = null; }}
        />
      </aside>
      <div className="md:pl-[var(--sidebar-width)]">
        <header className="sticky top-0 z-20 flex h-16 items-center justify-between border-b border-border bg-background/95 px-4 backdrop-blur-sm sm:px-6 lg:px-8">
          <div className="flex min-w-0 items-center gap-3">
            <Button
              aria-controls={sidebarId}
              aria-expanded={desktopNavigationOpen}
              aria-label={desktopNavigationOpen ? 'Collapse sidebar' : 'Expand sidebar'}
              className="hidden shrink-0 md:inline-flex"
              onClick={() => setDesktopNavigationOpen((open) => !open)}
              size="icon"
              title={desktopNavigationOpen ? 'Collapse sidebar' : 'Expand sidebar'}
              variant="ghost"
            >
              {desktopNavigationOpen ? <PanelLeftClose aria-hidden="true" className="size-5" /> : <PanelLeftOpen aria-hidden="true" className="size-5" />}
            </Button>
            <Dialog open={mobileNavigationOpen} onOpenChange={setMobileNavigationOpen}>
              <DialogTrigger asChild>
                <Button
                  aria-label="Open navigation menu"
                  className="md:hidden"
                  size="icon"
                  variant="ghost"
                >
                  <Menu aria-hidden="true" className="size-5" />
                </Button>
              </DialogTrigger>
              <DialogContent
                className="left-0 top-0 h-svh max-h-none w-[min(20rem,85vw)] max-w-none translate-x-0 translate-y-0 gap-0 rounded-none border-y-0 border-l-0 p-0 motion-safe:data-[state=open]:animate-[drawer-enter_180ms_ease-out] motion-safe:data-[state=closed]:animate-[drawer-exit_140ms_ease-in] sm:rounded-none"
                showClose={false}
              >
                <DialogTitle className="sr-only">Hirgal navigation</DialogTitle>
                <DialogDescription className="sr-only">
                  Browse workspace and personal navigation.
                </DialogDescription>
                <Sidebar onNavigate={() => setMobileNavigationOpen(false)} session={session} />
                <DialogClose asChild>
                  <Button
                    aria-label="Close navigation menu"
                    className="absolute right-3 top-3 z-10 md:hidden"
                    size="icon"
                    variant="ghost"
                  >
                    <span aria-hidden="true" className="text-lg leading-none">×</span>
                  </Button>
                </DialogClose>
              </DialogContent>
            </Dialog>
            <div className="hidden min-w-0 sm:block">
              <Breadcrumbs current={breadcrumb} />
            </div>
            <p className="truncate text-sm font-medium sm:hidden">{breadcrumb}</p>
          </div>
          <div className="flex items-center gap-2">
            <GlobalSearch user={session?.user ?? user} />
            <ThemeSwitcher />
            <NotificationBell session={session} />
            <UserMenu session={session} />
          </div>
        </header>
        <main className="workspace-surfaces px-4 py-6 sm:px-6 sm:py-8 lg:px-8">
          <Container size={narrow ? 'default' : 'wide'} className={cn('px-0 sm:px-0 lg:px-0', narrow && 'max-w-[69rem]')}>{children}</Container>
        </main>
      </div>
    </div>
  );
}

export { AppShell, Breadcrumbs, Sidebar };
