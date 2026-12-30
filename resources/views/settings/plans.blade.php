<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Plans | Hirgal Settings</title>
    <style>
        body { font: 1rem/1.5 system-ui, sans-serif; color: #17283b; background: #f6f8fb; }
        main { width: min(46rem, calc(100% - 2rem)); margin: 3rem auto; }
        form { display: grid; gap: 1rem; margin: 1rem 0; padding: 1.25rem; background: white; border: 1px solid #dce4ed; border-radius: 12px; }
        label { display: grid; gap: .35rem; }
        input, button { font: inherit; padding: .55rem; border: 1px solid #9aafc4; border-radius: 6px; }
        button { justify-self: start; background: #163b65; color: white; cursor: pointer; }
        h2 { margin: 0; }
    </style>
</head>
<body>
<main>
    <a href="{{ route('profile.edit') }}">← Account settings</a>
    <h1>Plans</h1>
    @if (session('status'))
        <p role="status">{{ session('status') }}</p>
    @endif
    @foreach ($plans as $plan)
        <form method="post" action="{{ route('settings.plans.update', $plan->slug) }}">
            @csrf
            @method('PUT')
            <h2>{{ $plan->name }}</h2>
            @foreach ($errors->getBag($plan->slug)->all() as $error)
                <p role="alert">{{ $error }}</p>
            @endforeach
            <label>Monthly price (USD)
                <input name="monthly_price_usd" type="number" min="0" max="100000" step="0.01" value="{{ $errors->hasBag($plan->slug) ? old('monthly_price_usd') : $plan->monthly_price_cents / 100 }}" required>
            </label>
            <label>Member limit
                <input name="member_limit" type="number" min="1" max="65535" value="{{ $errors->hasBag($plan->slug) ? old('member_limit') : $plan->member_limit }}" required>
            </label>
            <label>Trial days
                <input name="trial_days" type="number" min="0" max="365" value="{{ $errors->hasBag($plan->slug) ? old('trial_days') : $plan->trial_days }}" required>
            </label>
            <button type="submit">Save {{ $plan->name }}</button>
        </form>
    @endforeach
</main>
</body>
</html>
