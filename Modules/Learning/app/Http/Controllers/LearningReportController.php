<?php

namespace Modules\Learning\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Modules\Learning\Services\LearningReports;
use Symfony\Component\HttpFoundation\Response;

final readonly class LearningReportController
{
    public function __construct(private AccessControl $access) {}

    public function index(Request $request, Organization $organization, LearningReports $reports): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User && $this->access->hasPermission($user, $organization, 'learning.manage') && $this->access->activeMembership($user, $organization) !== null, 403);
        $filter = $request->validate(['days' => ['nullable', 'integer', 'in:30,90,365'], 'course' => ['nullable', 'integer', 'min:1'], 'cohort' => ['nullable', 'integer', 'min:1'], 'locale' => ['nullable', 'string', 'max:24'], 'page' => ['nullable', 'integer', 'min:1', 'max:1000'], 'perPage' => ['nullable', 'integer', 'in:5,10,20,50'], 'export' => ['nullable', 'boolean']]);
        $data = $reports->load($organization, (int) ($filter['days'] ?? 30), isset($filter['course']) ? (int) $filter['course'] : null, isset($filter['cohort']) ? (int) $filter['cohort'] : null, $filter['locale'] ?? 'all', (int) ($filter['page'] ?? 1), (int) ($filter['perPage'] ?? 5));
        $headers = ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex'];
        if ($request->boolean('export')) {
            return response()->streamDownload(function () use ($data) {
                $out = fopen('php://output', 'wb');
                if ($out === false) {
                    return;
                }
                fputcsv($out, ['Cohort ID', 'Course', 'Locale', 'Enrolments', 'Completed', 'In progress', 'Not started', 'Attendance (%)', 'Attendance observations', 'Released attempts'], ',', '"', '');
                foreach ($data['cohorts']['rows'] as $row) {
                    $title = preg_match('/^[\x00-\x20]*[=+\-@]/u', $row['title']) ? "'".$row['title'] : $row['title'];
                    fputcsv($out, [$row['id'], $title, $row['locale'], $row['enrolled'], $row['completed'], $row['inProgress'], $row['notStarted'], $row['attendance'], $row['attendanceObservations'], $row['attempts']], ',', '"', '');
                }
                fclose($out);
            }, 'learning-cohorts-'.$data['asOf'].'-page-'.$data['cohorts']['page'].'.csv', $headers + ['Content-Type' => 'text/csv; charset=UTF-8']);
        }
        if ($request->expectsJson()) {
            return response()->json($data)->withHeaders($headers);
        }
        $response = Inertia::render('learning/reports', ['organization' => ['id' => $organization->id, 'slug' => $organization->slug, 'name' => $organization->name], 'report' => $data])->toResponse($request);
        $response->headers->add($headers);

        return $response;
    }
}
