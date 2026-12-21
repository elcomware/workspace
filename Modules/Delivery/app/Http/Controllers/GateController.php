<?php

namespace Modules\Delivery\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Contracts\Media\MediaAssets;
use App\Contracts\Media\MediaSelections;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Delivery\Actions\AddVersion;
use Modules\Delivery\Actions\DecideGate;
use Modules\Delivery\Actions\ReviseGate;
use Modules\Delivery\Models\Project;
use Modules\Delivery\Services\Contracts\DeliveryMediaSpaces;
use Modules\Delivery\Services\GateItems;

final class GateController
{
    public function __invoke(Request $request, Organization $organization, Project $project, AccessControl $access, ReviseGate $action): RedirectResponse
    {
        abort_unless($project->organization_id === $organization->id, 404);
        abort_unless($access->hasPermission($request->user(), $organization, 'delivery.manage'), 403);
        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        if ($request->input('operation') === 'decision') {
            $decision = $request->validate(['phase_id' => 'required|integer|min:1', 'revision' => 'required|integer|min:1', 'decision' => 'present|nullable|in:Go,Go with conditions,Hold,Stop', 'conditions' => 'required_if:decision,Go with conditions|nullable|string|max:1500']);
            app(DecideGate::class)->handle($organization, $actor, $project, $decision);

            return back();
        }
        $data = $request->validate([
            'phase_id' => 'nullable|integer|min:1', 'revision' => 'required|integer|min:0', 'name' => 'required|string|max:96', 'position' => 'required|integer|min:1',
            'starts' => 'required|date_format:Y-m-d', 'ends' => 'required|date_format:Y-m-d|after_or_equal:starts',
            'operation' => 'nullable|in:revise',
            'shared' => 'required|boolean', 'approval' => 'required|boolean', 'change_id' => 'nullable|integer|min:1',
            'items' => 'present|array|max:100', 'items.*' => 'array:title,description,criteria,format,owner,due,value,shared,key,status,attachment',
            'items.*.key' => 'nullable|string|max:64', 'items.*.status' => 'nullable|in:Planned,In progress,Delivered,Accepted,Rejected',
            'items.*.title' => 'required|string|max:150', 'items.*.description' => 'nullable|string|max:2000', 'items.*.criteria' => 'required|string|max:2000',
            'items.*.format' => 'required|string|max:100', 'items.*.owner' => ['required', 'integer', Rule::exists('memberships', 'id')->where('organization_id', $organization->id)->where('status', 'active')],
            'items.*.due' => 'required|date_format:Y-m-d', 'items.*.value' => 'nullable|numeric|between:0,1000000000000', 'items.*.shared' => 'required|boolean',
            'checks' => 'present|array|max:150', 'checks.*' => 'integer|distinct',
        ]);
        $action->handle($organization, $actor, $project, $data);

        return back();
    }

    public function deliver(Request $request, Organization $organization, Project $project, AccessControl $access, MediaSelections $media, AddVersion $versions): RedirectResponse
    {
        abort_unless($project->organization_id === $organization->id, 404);
        abort_unless($access->hasPermission($request->user(), $organization, 'delivery.manage'), 403);
        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $request->validate(['mode' => 'sometimes|in:attach,deliver', 'gate' => 'required|integer', 'index' => 'required|integer|min:0', 'item' => 'required|integer|min:1']);
        DB::transaction(function () use ($organization, $project, $actor, $request, $media, $versions) {
            $locked = Project::query()->lockForUpdate()->findOrFail($project->id);
            $gates = DB::table('phase_gates')->where('project_id', $project->id);
            $gate = (clone $gates)->where('id', $request->integer('gate'))->firstOrFail();
            abort_if($gates->where('phase_id', $gate->phase_id)->where('revision', '>', $gate->revision)->exists(), 409);
            if ($locked->stage === 'Complete') {
                throw ValidationException::withMessages(['gate' => 'This project is complete.']);
            }
            $item = GateItems::read($gate->items, $gate->id)[$request->integer('index')] ?? null;
            abort_if(! $item, 404);
            $selection = $media->resolve($actor, DeliveryMediaSpaces::definitionFor($locked)->key, $request->integer('item'), false);
            $ref = ['gate_id' => $gate->id, 'item_key' => $item['key'], 'title' => $selection['title'], 'attached_by' => $actor->id];
            if ($request->input('mode') === 'attach') {
                $id = DB::table('phase_gate_files')->insertGetId($ref);
                $media->sync($actor, 'project', $locked->id, 'gatefile'.$id, ['file' => $selection['version_id']]);
                app(AuditTrail::class)->record($organization, $actor, 'delivery.gate.attached', 'phase_gate', $gate->id, ['attachment' => $id]);

                return;
            }
            $shared = $gate->shared && $item['shared'];
            if (! $shared && $request->input('mode') === 'deliver') {
                throw ValidationException::withMessages(['item' => 'Share the gate and deliverable before client delivery.']);
            }
            if ($shared && ! app(MediaAssets::class)->availableForClient($organization->id, $locked->id, $selection['asset_id'])) {
                throw ValidationException::withMessages(['item' => 'Select a client-facing file from this project outside the Internal folder.']);
            }
            if ($shared && ! $locked->client_access) {
                throw ValidationException::withMessages(['item' => 'Open client access before delivering a shared file.']);
            }
            $version = $versions->handle($organization, $actor, $locked, $item['title'], $selection['url'], $item['criteria'], $shared);
            $version->forceFill(['file_id' => $selection['asset_id']])->save();
            DB::table('phase_gate_files')->insert($ref + ['version_id' => $version->id]);
            $media->sync($actor, 'deliverable_version', $version->id, 'delivery', ['file' => $selection['version_id']]);
        });

        return back();
    }
}
