<?php

namespace App\Http\Controllers\Web;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PlanSettingsController extends Controller
{
    public function index(Request $request): JsonResponse|RedirectResponse
    {
        abort_unless($request->user()->hasRole(UserRole::SystemAdmin->value), 403);

        if (! $request->expectsJson()) {
            return to_route('profile.edit', ['section' => 'plans']);
        }

        return response()->json(['plans' => DB::table('plans')->orderBy('id')->get([
            'slug', 'name', 'monthly_price_cents', 'member_limit', 'trial_days',
        ])]);
    }

    public function update(Request $request, string $plan): JsonResponse|RedirectResponse
    {
        abort_unless($request->user()->hasRole(UserRole::SystemAdmin->value), 403);

        $record = DB::table('plans')->where('slug', $plan);
        abort_unless($record->exists(), 404);

        $values = $request->validateWithBag($plan, [
            'monthly_price_usd' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:100000'],
            'member_limit' => ['required', 'integer', 'min:1', 'max:65535'],
            'trial_days' => ['required', 'integer', 'min:0', 'max:365'],
        ]);

        $record->update([
            'monthly_price_cents' => (int) round($values['monthly_price_usd'] * 100),
            'member_limit' => $values['member_limit'],
            'trial_days' => $values['trial_days'],
            'updated_at' => now(),
        ]);

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Plan saved.']);
        }

        return to_route('profile.edit', ['section' => 'plans']);
    }
}
