<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Match the same lower(email) lookup as WorkspaceUserProvider and the unique expression index. */
final readonly class NormalizedEmailUnique implements ValidationRule
{
    public function __construct(private ?int $ignoreUserId = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || trim($value) === '') {
            return; // ordinary email rules reject malformed input
        }
        $other = DB::table('users')->whereRaw('lower(email) = ?', [Str::lower(trim($value))]);
        if ($this->ignoreUserId !== null) {
            $other->where('id', '<>', $this->ignoreUserId);
        }
        if ($other->exists()) {
            $fail('validation.unique')->translate();
        }
    }
}
