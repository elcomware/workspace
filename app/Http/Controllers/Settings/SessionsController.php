<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Services\AccountViewData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class SessionsController extends Controller
{
    public function index(Request $request, AccountViewData $account): Response
    {
        $user = $request->user();
        $currentId = $request->session()->getId();
        $sessions = [];

        if (Schema::hasTable('sessions')) {
            $rows = DB::table('sessions')
                ->where('user_id', $user->id)
                ->orderByDesc('last_activity')
                ->get(['id', 'ip_address', 'user_agent', 'last_activity']);

            foreach ($rows as $row) {
                $agent = (string) ($row->user_agent ?? '');
                $sessions[] = [
                    'id' => (string) $row->id,
                    'ip_address' => (string) ($row->ip_address ?? 'Unknown IP'),
                    'device' => $this->describeAgent($agent),
                    'user_agent' => $agent,
                    'last_active' => Carbon::createFromTimestamp((int) $row->last_activity)->diffForHumans(),
                    'last_activity' => Carbon::createFromTimestamp((int) $row->last_activity)->toIso8601String(),
                    'is_current' => (string) $row->id === $currentId,
                ];
            }
        }

        return Inertia::render('settings/sessions', [
            'account' => $account->forUser($user),
            'sessions' => $sessions,
        ]);
    }

    public function destroyOthers(Request $request): RedirectResponse
    {
        $removed = 0;
        if (Schema::hasTable('sessions')) {
            $removed = DB::table('sessions')
                ->where('user_id', $request->user()->id)
                ->where('id', '!=', $request->session()->getId())
                ->delete();
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $removed > 0 ? "Signed out {$removed} other session(s)." : 'No other active sessions found.',
        ]);

        return back();
    }

    public function destroy(Request $request, string $sessionId): RedirectResponse
    {
        if ($sessionId === $request->session()->getId()) {
            return back()->withErrors(['session' => 'Use Sign out to end your current session.']);
        }

        if (Schema::hasTable('sessions')) {
            DB::table('sessions')
                ->where('user_id', $request->user()->id)
                ->where('id', $sessionId)
                ->delete();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Session signed out.']);

        return back();
    }

    private function describeAgent(string $agent): string
    {
        if ($agent === '') {
            return 'Browser session';
        }

        $browser = match (true) {
            str_contains($agent, 'Edg/') => 'Edge',
            str_contains($agent, 'Chrome/') => 'Chrome',
            str_contains($agent, 'Firefox/') => 'Firefox',
            str_contains($agent, 'Safari/') => 'Safari',
            default => 'Browser',
        };

        $os = match (true) {
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Mac OS X') => 'macOS',
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'iPhone'), str_contains($agent, 'iPad') => 'iOS',
            str_contains($agent, 'Linux') => 'Linux',
            default => 'Device',
        };

        return "{$browser} on {$os}";
    }
}
