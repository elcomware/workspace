<?php

namespace App\Http\Controllers;

use App\Events\NoteAdded;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Saves private notebook entries shown on the dashboard (?view=notebook). */
class NotebookController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $raw = $request->validate(['content' => ['required', 'array:type,content'], 'content.type' => 'required|in:doc', 'content.content' => 'required|array|min:1|max:100'])['content'];
        $json = json_encode($raw, JSON_THROW_ON_ERROR);
        if (strlen($json) > 40000 || ! $this->validNode($raw, 0) || ! preg_match('/"text":"[^"]*[^\s"]/', $json)) {
            throw ValidationException::withMessages(['content' => 'Enter a note with text, up to 40 KB.']);
        }
        DB::table('personal_notes')->insert(['user_id' => $user->id, 'content' => $json, 'created_at' => now(), 'updated_at' => now()]);
        if (config('broadcasting.default') === 'reverb') {
            event(new NoteAdded($user->id));
        }

        return back();
    }

    private function validNode(mixed $node, int $depth): bool
    {
        if (! is_array($node) || $depth > 10) {
            return false;
        }
        $type = $node['type'] ?? null;
        if ($type === 'text') {
            if (! is_string($node['text'] ?? null) || ! is_array($node['marks'] ?? [])) {
                return false;
            }
            foreach ($node['marks'] ?? [] as $m) {
                if (! is_array($m) || ! in_array($m['type'] ?? null, ['bold', 'italic', 'strike', 'underline', 'code'], true)) {
                    return false;
                }
            }

            return true;
        }
        if (! in_array($type, ['doc', 'paragraph', 'bulletList', 'orderedList', 'listItem', 'hardBreak', 'heading', 'blockquote', 'horizontalRule', 'codeBlock'], true) || ! is_array($node['content'] ?? [])) {
            return false;
        }
        foreach ($node['content'] ?? [] as $child) {
            if (! $this->validNode($child, $depth + 1)) {
                return false;
            }
        }

        return true;
    }
}
