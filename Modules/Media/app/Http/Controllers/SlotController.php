<?php

namespace Modules\Media\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Modules\Media\Models\MediaItem;
use Modules\Media\Services\SlotAssignments;

final class SlotController
{
    public function assign(Request $request, SlotAssignments $slots, MediaItem $item): RedirectResponse
    {
        $data = $request->validate(['slot_key' => ['required', 'string', 'max:120']]);
        $slots->assign($request->user(), $item, $data['slot_key']);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Slot updated. Pages pick it up now.']);

        return back();
    }

    public function release(Request $request, SlotAssignments $slots, MediaItem $item): RedirectResponse
    {
        $data = $request->validate(['slot_key' => ['required', 'string', 'max:120']]);
        $slots->release($request->user(), $item, $data['slot_key']);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Slot cleared.']);

        return back();
    }
}
