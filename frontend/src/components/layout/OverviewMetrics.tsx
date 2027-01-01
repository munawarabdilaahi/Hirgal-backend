import type { ComponentType } from 'react';
import { LoadingState } from '@/components/feedback/LoadingState';
import './overview-motion.css';

interface OverviewMetric {
  title: string;
  description: string;
  value?: number | undefined;
  pending?: boolean;
  icon: ComponentType<{ className?: string; 'aria-hidden'?: boolean }>;
  color: string;
}

export function OverviewMetrics({ label, metrics }: { label: string; metrics: OverviewMetric[] }) {
  if (!metrics.length) return null;

  return (
    <section aria-label={label} className="grid gap-3 min-[420px]:grid-cols-2 lg:grid-cols-4">
      {metrics.map(({ title, description, value, pending, icon: Icon, color }, index) => (
        <div className="dashboard-enter dashboard-metric min-w-0 rounded-xl border bg-card p-4" key={title} style={{ animationDelay: `${index * 55}ms` }}>
          <div className="flex items-center justify-between gap-2">
            <h2 className="text-xs text-muted-foreground" data-typography="secondary">{title}</h2>
            <Icon aria-hidden={true} className={`size-4 shrink-0 ${color}`} />
          </div>
          <div className="mt-2 flex h-8 items-center">
            {pending ? <LoadingState label={`Loading ${title.toLowerCase()}`} layout="inline" className="max-w-10" /> : <p className="text-2xl font-semibold tracking-tight tabular-nums">{value ?? '—'}</p>}
          </div>
          <p className="mt-1 text-xs text-muted-foreground">{description}</p>
        </div>
      ))}
    </section>
  );
}
