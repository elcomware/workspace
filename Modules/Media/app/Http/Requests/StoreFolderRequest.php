<?php

namespace Modules\Media\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class StoreFolderRequest extends FormRequest
{
    public function authorize(): bool
    {
        Gate::authorize('createFolder', $this->route('library'));

        return true;
    }

    /** @return array<string, string> */
    public function rules(): array
    {
        return [
            'name' => 'required|string|max:180',
            'parent_id' => 'nullable|integer|min:1|max:9223372036854775807',
            'organization_id' => 'prohibited',
            'created_by' => 'prohibited',
            'library_id' => 'prohibited',
        ];
    }
}
