<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Services\AccountViewData;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class SessionsController extends Controller
{
    public function index(Request $request, AccountViewData $account): Response
    {
        $user = $request->user();
        $currentId = $request->session()->getId();
        $sessions = [];
        $query = $this->activeSessions($request);

        if ($query !== null) {
            $rows = $query->orderByDesc('last_activity')->get(['id', 'ip_address', 'user_agent', 'last_activity']);

            foreach ($rows as $row) {
                $agent = (string) ($row->user_agent ?? '');
                $lastActivity = Carbon::createFromTimestamp((int) $row->last_activity);
                $sessions[] = [
                    'id' => (string) $row->id,
                    'ip_address' => (string) ($row->ip_address ?? __('Unknown IP')),
                    'device' => $this->describeAgent($agent),
                    'last_activity' => $lastActivity->toIso8601String(),
                    'is_current' => (string) $row->id === $currentId,
                ];
            }
        }

        return Inertia::render('settings/sessions', [
            'account' => $account->forUser($user),
            'sessions' => $sessions,
            'sessionManagementAvailable' => $query !== null,
        ]);
    }

    public function destroyOthers(Request $request): RedirectResponse
    {
        $query = $this->activeSessions($request);
        if ($query === null) {
            return $this->unavailable();
        }

        $removed = $query->where('id', '!=', $request->session()->getId())->delete();
        if ($removed === 0) {
            return back()->withErrors(['session' => __('No other active sessions found.')]);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Other active sessions removed.'),
        ]);

        return back();
    }

    public function destroy(Request $request, string $sessionId): RedirectResponse
    {
        if ($sessionId === $request->session()->getId()) {
            return back()->withErrors(['session' => __('Use Sign out to end your current session.')]);
        }

        $query = $this->activeSessions($request);
        if ($query === null) {
            return $this->unavailable();
        }

        if ($query->where('id', $sessionId)->delete() === 0) {
            // Unowned, expired, already removed and unknown IDs are indistinguishable.
            return back()->withErrors(['session' => __('This active session is no longer available.')]);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Active session removed.'),
        ]);

        return back();
    }

    private function activeSessions(Request $request): ?Builder
    {
        // Other session handlers do not supply this database ownership index.
        // Do not read stale SQL rows or claim that deleting them revokes access.
        if (config('session.driver') !== 'database') {
            return null;
        }

        $connection = config('session.connection');
        $table = config('session.table');
        $minutes = (int) config('session.lifetime');
        if (($connection !== null && ! is_string($connection)) || ! is_string($table) || $table === '' || $minutes <= 0) {
            return null;
        }

        $database = DB::connection($connection);
        if (! $database->getSchemaBuilder()->hasTable($table)) {
            return null;
        }

        return $database->table($table)
            ->where('user_id', $request->user()->id)
            ->where('last_activity', '>=', Carbon::now()->subMinutes($minutes)->getTimestamp());
    }

    private function unavailable(): RedirectResponse
    {
        return back()->withErrors(['session' => __('Session management is unavailable. You can still sign out here.')]);
    }

    private function describeAgent(string $agent): string
    {
        if ($agent === '') {
            return __('Browser session');
        }

        $browser = match (true) {
            str_contains($agent, 'Edg/') => 'Edge',
            str_contains($agent, 'Chrome/') => 'Chrome',
            str_contains($agent, 'Firefox/') => 'Firefox',
            str_contains($agent, 'Safari/') => 'Safari',
            default => __('Browser'),
        };

        $os = match (true) {
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'iPhone'), str_contains($agent, 'iPad') => 'iOS',
            str_contains($agent, 'Mac OS X') => 'macOS',
            str_contains($agent, 'Linux') => 'Linux',
            default => __('Device'),
        };

        return __(':browser on :system', ['browser' => $browser, 'system' => $os]);
    }
}
