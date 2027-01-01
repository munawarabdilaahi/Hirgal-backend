import { useEffect, useId, useState, type KeyboardEvent, type ReactNode } from 'react';
import { useQuery } from '@tanstack/react-query';
import { CheckSquare, FolderKanban, Search, UserRound } from 'lucide-react';
import { Link, useNavigate } from 'react-router-dom';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { SearchInput } from '@/components/ui/search-input';
import { getSafeErrorMessage } from '@/features/auth/auth-validation';
import { hasPermission } from '@/features/auth/permissions';
import { statuses } from '@/features/tasks/task-status';
import { useDebouncedValue } from '@/features/users/use-debounced-value';
import { capitalize, cn } from '@/lib/utils';
import { searchApi } from '@/services/api/searchApi';
import type { ApiSearchResults, ApiUser } from '@/services/api/contracts';

interface SearchResult {
  key: string;
  title: string;
  detail: string;
  to: string;
  state?: { search: string };
  icon: ReactNode;
}

const iconClass = 'size-4 shrink-0 text-muted-foreground';

function resultGroups(results: ApiSearchResults, user: ApiUser | null): { label: string; items: SearchResult[] }[] {
  const canOpenPeople = hasPermission(user, 'users.view');
  return [
    { label: 'Tasks', items: results.tasks.map((task) => ({
      key: `task-${task.uuid}`, title: task.title, detail: `${task.project ?? 'Personal task'} · ${statuses[task.status]}`,
      to: `/tasks?task=${task.uuid}#task-details`, icon: <CheckSquare aria-hidden="true" className={iconClass} />,
    })) },
    { label: 'Projects', items: results.projects.map((project) => ({
      key: `project-${project.uuid}`, title: project.name, detail: capitalize(project.status),
      to: `/projects/${project.uuid}`, icon: <FolderKanban aria-hidden="true" className={iconClass} />,
    })) },
    { label: 'People', items: results.people.map((person) => ({
      key: `person-${person.id}`, title: person.name, detail: person.job_title ?? '',
      // Without access to profiles, open the directory with the person already searched for.
      ...(canOpenPeople ? { to: `/users/${person.id}` } : { to: '/users', state: { search: person.name } }),
      icon: <UserRound aria-hidden="true" className={iconClass} />,
    })) },
  ].filter((group) => group.items.length > 0);
}

export function GlobalSearch({ user }: { user: ApiUser | null }) {
  const [open, setOpen] = useState(false);

  useEffect(() => {
    function openSearch(event: globalThis.KeyboardEvent) {
      if (!(event.ctrlKey || event.metaKey) || event.altKey || event.shiftKey || event.key.toLowerCase() !== 'k') return;
      event.preventDefault();
      // Leave an open form or menu alone so nothing typed there is lost.
      if (!document.querySelector('[role="dialog"], [role="alertdialog"]')) setOpen(true);
    }
    window.addEventListener('keydown', openSearch);
    return () => window.removeEventListener('keydown', openSearch);
  }, []);

  return (
    <>
      <Button aria-keyshortcuts="Control+K Meta+K" aria-label="Search tasks, projects and people" className="px-2.5 text-muted-foreground lg:w-52 lg:justify-start"
        onClick={() => setOpen(true)} title="Search (Ctrl+K)" variant="outline">
        <Search aria-hidden="true" className="size-4" />
        <span className="hidden flex-1 text-left font-normal lg:inline">Search</span>
        <kbd className="hidden rounded border bg-muted px-1.5 font-sans text-[11px] lg:inline">Ctrl K</kbd>
      </Button>
      <Dialog onOpenChange={setOpen} open={open}>
        <DialogContent className="top-[12svh] max-h-[76svh] max-w-xl translate-y-0 gap-3 p-4" showClose={false}>
          <DialogTitle className="sr-only">Search</DialogTitle>
          <DialogDescription className="sr-only">Find tasks, projects and people by name.</DialogDescription>
          <SearchPanel onClose={() => setOpen(false)} user={user} />
        </DialogContent>
      </Dialog>
    </>
  );
}

function SearchPanel({ onClose, user }: { onClose: () => void; user: ApiUser | null }) {
  const navigate = useNavigate();
  const listId = useId();
  const [typed, setTyped] = useState('');
  const [activeKey, setActiveKey] = useState<string | null>(null);
  const term = useDebouncedValue(typed.trim());
  const ready = typed.trim().length >= 2;
  const settled = ready && term === typed.trim();
  const results = useQuery({
    queryKey: ['search', user?.id, term],
    queryFn: ({ signal }) => searchApi.search(term, signal),
    enabled: settled,
  });
  const groups = settled && results.data ? resultGroups(results.data, user) : [];
  const items = groups.flatMap((group) => group.items);
  const active = items.find((item) => item.key === activeKey) ?? items[0];
  const optionId = (key: string) => `${listId}-${key}`;

  function moveWithKeyboard(event: KeyboardEvent<HTMLInputElement>) {
    if (event.nativeEvent.isComposing || !active) return;
    if (event.key === 'Enter') {
      event.preventDefault();
      onClose();
      void navigate(active.to, { state: active.state });
      return;
    }
    if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp') return;
    event.preventDefault();
    const step = event.key === 'ArrowDown' ? 1 : -1;
    const next = items[(items.indexOf(active) + step + items.length) % items.length];
    if (!next) return;
    setActiveKey(next.key);
    document.getElementById(optionId(next.key))?.scrollIntoView?.({ block: 'nearest' });
  }

  return (
    <>
      <SearchInput aria-activedescendant={active ? optionId(active.key) : undefined} aria-autocomplete="list" aria-controls={listId}
        aria-expanded={items.length > 0} aria-label="Search tasks, projects and people" autoComplete="off" autoFocus maxLength={100}
        onChange={(event) => { setTyped(event.target.value); setActiveKey(null); }} onKeyDown={moveWithKeyboard}
        placeholder="Search tasks, projects and people" role="combobox" value={typed} />
      <div aria-label="Search results" id={listId} role="listbox">
        {groups.map((group) => (
          <div aria-label={group.label} key={group.label} role="group">
            <p aria-hidden="true" className="px-3 pt-3 pb-1 text-xs font-semibold text-muted-foreground">{group.label}</p>
            {group.items.map((item) => (
              <Link aria-selected={item === active} className={cn('flex items-center gap-3 rounded-md px-3 py-2 text-sm', item === active && 'bg-accent text-accent-foreground')}
                id={optionId(item.key)} key={item.key} onClick={onClose} onPointerMove={() => setActiveKey(item.key)} role="option" state={item.state} tabIndex={-1} to={item.to}>
                {item.icon}
                <span className="min-w-0 flex-1">
                  <span className="block truncate font-medium">{item.title}</span>
                  {item.detail ? <span className="block truncate text-xs text-muted-foreground">{item.detail}</span> : null}
                </span>
              </Link>
            ))}
          </div>
        ))}
      </div>
      {items.length === 0 ? (
        <p className="px-3 py-4 text-center text-sm text-muted-foreground" role="status">
          {!ready ? 'Type at least two letters to search.'
            : settled && results.isError ? getSafeErrorMessage(results.error)
              : settled && results.data ? `Nothing found for “${term}”.` : 'Searching…'}
        </p>
      ) : <p className="sr-only" role="status">{items.length} {items.length === 1 ? 'result' : 'results'}</p>}
    </>
  );
}
