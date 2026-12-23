<?php

namespace Modules\Delivery\Http\Controllers;

use App\Contracts\Strategy\PersonalGoalLinks;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Modules\Delivery\Services\PersonalWork\PersonalProjectLinks;
use Modules\Delivery\Services\PersonalWork\PersonalTodos;
use Modules\Delivery\Services\PersonalWork\RecurrenceRule;

final class PersonalTodoController
{
    public function __construct(private readonly PersonalTodos $todos) {}

    public function store(Request $request, Organization $organization): JsonResponse
    {
        $data = $this->validate($request, [
            'title' => 'required|string|max:180', 'notes' => 'nullable|string|max:4000',
            'due_on' => 'required|date_format:Y-m-d', 'frequency' => 'required|in:once,daily,weekly,monthly',
            'interval' => 'sometimes|integer|min:1|max:365', 'weekdays' => 'sometimes|array|max:7',
            'weekdays.*' => 'integer|between:1,7|distinct', 'month_day' => 'nullable|integer|between:1,31',
            'month_policy' => 'sometimes|in:skip,last_day', 'until' => 'nullable|date_format:Y-m-d',
            'count' => 'nullable|integer|min:1|max:10000', 'start' => 'nullable|date_format:H:i', 'end' => 'nullable|date_format:H:i',
            'project' => 'nullable|integer|min:1', 'contribution' => 'nullable|integer|min:1',
        ]);
        $actor = $this->actor($request);
        try {
            $rule = new RecurrenceRule($data['due_on'], $data['frequency'], (int) ($data['interval'] ?? 1), array_values(array_map('intval', $data['weekdays'] ?? [])), isset($data['month_day']) ? (int) $data['month_day'] : null, $data['month_policy'] ?? 'skip', $data['until'] ?? null, isset($data['count']) ? (int) $data['count'] : null);
            $id = $this->todos->create($organization, $actor, $data['title'], $data['notes'] ?? null, $rule, $request->user()->timezone, $data['start'] ?? null, $data['end'] ?? null, isset($data['contribution']) ? (int) $data['contribution'] : null, isset($data['project']) ? (int) $data['project'] : null);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['frequency' => __('Check the dates, times and repeat settings.')]);
        }

        return response()->json(['id' => $id], 201, ['Cache-Control' => 'no-store, private']);
    }

    public function choices(Request $request, Organization $organization, PersonalProjectLinks $projects, PersonalGoalLinks $goals): JsonResponse
    {
        $data = $request->validate(['kind' => 'required|in:project,contribution', 'search' => 'nullable|string|max:100', 'page' => 'nullable|integer|min:1|max:10000', 'selected' => 'nullable|integer|min:1']);
        $resolver = $data['kind'] === 'project' ? $projects : $goals;

        return response()->json($resolver->choices($organization, $this->actor($request), $data['search'] ?? '', (int) ($data['page'] ?? 1), isset($data['selected']) ? (int) $data['selected'] : null), 200, ['Cache-Control' => 'no-store, private']);
    }

    public function show(Request $request, Organization $organization, int $id): JsonResponse
    {
        return response()->json($this->todos->detail($organization, $this->actor($request), $id), 200, ['Cache-Control' => 'no-store, private']);
    }

    public function status(Request $request, Organization $organization, int $id): JsonResponse
    {
        $data = $this->validate($request, ['version' => 'required|integer|min:1', 'status' => 'required|in:todo,in_progress,done,skipped']);
        $this->todos->setStatus($organization, $this->actor($request), $id, (int) $data['version'], $data['status']);

        return response()->json(['saved' => true], 200, ['Cache-Control' => 'no-store, private']);
    }

    public function update(Request $request, Organization $organization, int $id): JsonResponse
    {
        $data = $this->validate($request, ['version' => 'required|integer|min:1', 'title' => 'required|string|max:180', 'due_on' => 'required|date_format:Y-m-d']);
        try {
            $this->todos->editOccurrence($organization, $this->actor($request), $id, (int) $data['version'], $data['title'], $data['due_on']);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['due_on' => __('Choose a valid date.')]);
        }

        return response()->json(['saved' => true], 200, ['Cache-Control' => 'no-store, private']);
    }

    private function actor(Request $request): Membership
    {
        $member = $request->attributes->get('active_membership');
        abort_unless($member instanceof Membership, 404);

        return $member;
    }

    /** @param array<string,string> $rules
     * @return array<string,mixed>
     */
    private function validate(Request $request, array $rules): array
    {
        // This is a JSON-only private endpoint. Browser form validation must not flash personal notes.
        abort_unless($request->expectsJson() && $request->isJson(), 406);
        if (array_diff(array_keys($request->all()), array_keys($rules))) {
            throw ValidationException::withMessages(['fields' => __('Choose valid fields.')]);
        }

        return $request->validate($rules);
    }
}
