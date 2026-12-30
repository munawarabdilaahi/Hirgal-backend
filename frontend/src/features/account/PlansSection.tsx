import { useQuery } from '@tanstack/react-query';
import { useState, type FormEvent } from 'react';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { FormField } from '@/components/ui/form-field';
import { Input } from '@/components/ui/input';
import { getApiValidationErrors, getSafeErrorMessage } from '@/features/auth/auth-validation';
import { apiClient } from '@/services/api/apiClient';
import { LoadingRows, QueryError, SettingsCard } from './shared';

interface Plan {
  slug: string;
  name: string;
  monthly_price_cents: number;
  member_limit: number;
  trial_days: number;
}

export function PlansSection({ userId }: { userId: number }) {
  const plans = useQuery({
    queryKey: ['account', userId, 'plans'],
    queryFn: async () => {
      const response = await apiClient.get<{ plans: Plan[] }>('/settings/plans', { baseURL: '' });
      return response.data.plans;
    },
  });

  if (plans.isPending) return <LoadingRows />;
  if (plans.isError) {
    return <QueryError message="Unable to load plans." onRetry={() => void plans.refetch()} />;
  }

  return (
    <div className="grid gap-4">
      {plans.data.map((plan) => (
        <PlanEditor key={plan.slug} plan={plan} onSaved={() => void plans.refetch()} />
      ))}
    </div>
  );
}

function PlanEditor({ plan, onSaved }: { plan: Plan; onSaved: () => void }) {
  const [saving, setSaving] = useState(false);
  const [saved, setSaved] = useState(false);
  const [error, setError] = useState<string>();
  const [fields, setFields] = useState<Record<string, string>>({});
  const formId = `plan-${plan.slug}`;
  const inputs = [
    { name: 'monthly_price_usd', label: 'Monthly price (USD)', value: plan.monthly_price_cents / 100, min: 0, max: 100000, step: '0.01' },
    { name: 'member_limit', label: 'Member limit', value: plan.member_limit, min: 1, max: 65535, step: '1' },
    { name: 'trial_days', label: 'Trial days', value: plan.trial_days, min: 0, max: 365, step: '1' },
  ];

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const values = Object.fromEntries(new FormData(event.currentTarget));
    setSaving(true);
    setSaved(false);
    setError(undefined);
    setFields({});

    try {
      await apiClient.put(`/settings/plans/${encodeURIComponent(plan.slug)}`, values, { baseURL: '' });
      setSaved(true);
      onSaved();
    } catch (failure) {
      const validation = getApiValidationErrors(failure);
      setFields(validation);
      if (Object.keys(validation).length === 0) setError(getSafeErrorMessage(failure));
    } finally {
      setSaving(false);
    }
  }

  return (
    <SettingsCard
      title={plan.name}
      description="Manage the monthly price, member limit, and trial duration."
      footer={
        <div className="flex flex-wrap items-center justify-end gap-3">
          {saved ? <p className="text-sm text-muted-foreground" role="status">Plan saved.</p> : null}
          <Button form={formId} loading={saving} type="submit">Save {plan.name}</Button>
        </div>
      }
    >
      <form className="grid gap-4" id={formId} onChange={() => setSaved(false)} onSubmit={(event) => void submit(event)}>
        {error ? <Alert role="alert" variant="destructive">{error}</Alert> : null}
        <div className="grid gap-4 sm:grid-cols-3">
          {inputs.map(({ name, label, value, ...limits }) => (
            <FormField key={name} error={fields[name]} htmlFor={`${formId}-${name}`} label={label} required>
              {(props) => <Input {...props} {...limits} defaultValue={value} disabled={saving} name={name} type="number" />}
            </FormField>
          ))}
        </div>
      </form>
    </SettingsCard>
  );
}
