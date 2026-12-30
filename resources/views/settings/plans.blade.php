<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Plans | Hirgal Settings</title>
    @include('settings.plan-styles')
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font: 1rem/1.5 Inter, system-ui, sans-serif; }
        main { width: min(820px, calc(100% - 32px)); margin: 0 auto; padding: clamp(28px, 6vw, 68px) 0; }
        .settings-back { color: var(--plan-muted); text-underline-offset: 4px; }
        .settings-header { margin: 22px 0 28px; }
        .settings-header h1 { margin: 0 0 4px; font-size: 36px; letter-spacing: -.04em; }
        .settings-header p { margin: 0; }
        .plan-fields { display: grid; gap: 14px; }
        .plan-fields label { display: grid; gap: 6px; color: var(--plan-muted); font-size: 14px; }
        .plan-fields input { width: 100%; min-height: 44px; padding: 8px 10px; border: 1px solid var(--plan-border); border-radius: 8px; background: var(--plans-background); color: var(--plan-text); font: inherit; }
        .plan-feedback { margin: 0 0 16px; padding: 10px 14px; border: 1px solid var(--plan-border); border-radius: 8px; color: var(--plan-accent); }
        .plan-error { margin: 0; color: #9f2525; font-size: 14px; }
    </style>
</head>
<body class="hirgal-plans">
<main>
    <a class="settings-back" href="{{ route('profile.edit') }}">← Account settings</a>
    <header class="settings-header">
        <h1>Plans</h1>
        <p class="plan-meta">Manage pricing, member limits, and trial duration for each plan.</p>
    </header>
    @if (session('status'))
        <p class="plan-feedback" role="status">{{ session('status') }}</p>
    @endif
    <div class="pricing-grid">
        @foreach ($plans as $plan)
            <form @class(['pricing-card', 'featured' => $plan->slug === 'business']) method="post" action="{{ route('settings.plans.update', $plan->slug) }}">
                @csrf
                @method('PUT')
                <h2 class="plan-heading">{{ $plan->name }}</h2>
                @foreach ($errors->getBag($plan->slug)->all() as $error)
                    <p class="plan-error" role="alert">{{ $error }}</p>
                @endforeach
                <div class="plan-fields">
                    <label>Monthly price (USD)
                        <input name="monthly_price_usd" type="number" min="0" max="100000" step="0.01" value="{{ $errors->hasBag($plan->slug) ? old('monthly_price_usd') : $plan->monthly_price_cents / 100 }}" required>
                    </label>
                    <label>Member limit
                        <input name="member_limit" type="number" min="1" max="65535" value="{{ $errors->hasBag($plan->slug) ? old('member_limit') : $plan->member_limit }}" required>
                    </label>
                    <label>Trial days
                        <input name="trial_days" type="number" min="0" max="365" value="{{ $errors->hasBag($plan->slug) ? old('trial_days') : $plan->trial_days }}" required>
                    </label>
                </div>
                <button class="plan-action" type="submit">Save {{ $plan->name }}</button>
            </form>
        @endforeach
    </div>
</main>
</body>
</html>
