import { Badge, type BadgeProps } from '@/components/ui/badge';
import { capitalize, cn } from '@/lib/utils';

const tones = {
  slate: 'bg-slate-500/15 text-slate-700 dark:text-slate-300',
  violet: 'bg-violet-500/15 text-violet-700 dark:text-violet-300',
  blue: 'bg-blue-500/15 text-blue-700 dark:text-blue-300',
  amber: 'bg-amber-500/15 text-amber-800 dark:text-amber-300',
  green: 'bg-emerald-500/15 text-emerald-800 dark:text-emerald-300',
  rose: 'bg-rose-500/15 text-rose-700 dark:text-rose-300',
};

/** Shared by tasks, projects and appointments so a status keeps one colour on every page. */
const statusTones: Record<string, keyof typeof tones> = {
  backlog: 'slate',
  todo: 'violet',
  in_progress: 'blue',
  in_review: 'amber',
  done: 'green',
  cancelled: 'rose',
  planning: 'violet',
  active: 'blue',
  paused: 'amber',
  completed: 'green',
  archived: 'slate',
  scheduled: 'violet',
  confirmed: 'blue',
};

interface WorkStatusBadgeProps extends Omit<BadgeProps, 'variant'> {
  status: string;
  label?: string;
}

export function WorkStatusBadge({ className, label, status, ...props }: WorkStatusBadgeProps) {
  return (
    <Badge variant="outline" className={cn('gap-1.5 border-transparent whitespace-nowrap', tones[statusTones[status] ?? 'slate'], className)} {...props}>
      <span aria-hidden="true" className="size-1.5 rounded-full bg-current" />
      {label ?? capitalize(status.replace(/_/g, ' '))}
    </Badge>
  );
}
