<?php

namespace App\Auth;

use Closure;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Matches legacy email casing without rewriting the stored account or reset-token identity. */
final class WorkspaceUserProvider extends EloquentUserProvider
{
    /**
     * @param  array<string|int, mixed>  $credentials
     * @return (Authenticatable&Model)|null
     */
    public function retrieveByCredentials(#[\SensitiveParameter] array $credentials)
    {
        if (! array_key_exists('email', $credentials)) {
            return parent::retrieveByCredentials($credentials);
        }

        if (! is_string($credentials['email']) || ($email = Str::lower(trim($credentials['email']))) === '') {
            return null;
        }

        // An exact-case row is not preferred when multiple accounts normalize
        // to the same email. Extra credential filters cannot resolve ambiguity.
        $matches = $this->newModelQuery()->whereRaw('lower(email) = ?', [$email])->limit(2)->get();
        $user = $matches->count() === 1 ? $matches->first() : null;
        if (! $user instanceof Authenticatable) {
            return null;
        }

        unset($credentials['email']);
        $constraints = array_filter(
            $credentials,
            static fn (string|int $key): bool => ! str_contains((string) $key, 'password'),
            ARRAY_FILTER_USE_KEY,
        );
        if ($constraints === []) {
            return $user;
        }

        // Respect the same non-password predicates as Laravel while keeping
        // them inside a group constrained by the uniquely matched user ID.
        $filtered = $this->newModelQuery()->whereKey($user->getKey())
            ->where(static function (Builder $query) use ($constraints): void {
                foreach ($constraints as $key => $value) {
                    if (is_array($value) || $value instanceof Arrayable) {
                        $query->whereIn($key, $value);
                    } elseif ($value instanceof Closure) {
                        $value($query);
                    } else {
                        $query->where($key, $value);
                    }
                }
            })->first();

        return $filtered instanceof Authenticatable ? $filtered : null;
    }
}
