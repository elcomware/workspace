<?php

namespace Modules\Learning\Services;

use Illuminate\Validation\ValidationException;

final class LessonAccessPolicy
{
    /**
     * @param  array<string,mixed>  $content
     * @return array{required:bool,prerequisites:list<int>}
     */
    public static function source(array $content): array
    {
        return ['required' => (bool) ($content['settings']['required'] ?? true), 'prerequisites' => array_values($content['settings']['prerequisites'] ?? [])];
    }

    /** @param array<string,mixed> $node */
    public static function required(array $node): bool
    {
        return (bool) ($node['access']['required'] ?? true);
    }

    /**
     * @param  array<string,mixed>  $node
     * @return list<int>
     */
    public static function prerequisites(array $node): array
    {
        return array_values($node['access']['prerequisites'] ?? []);
    }

    /**
     * @param  array<string,mixed>  $node
     * @param  list<int>  $completed
     */
    public static function unlocked(array $node, array $completed): bool
    {
        return array_diff(self::prerequisites($node), $completed) === [];
    }

    /** @param list<array<string,mixed>> $snapshot */
    public static function validateRelease(array $snapshot): void
    {
        $children = [];
        foreach ($snapshot as $node) {
            $children[$node['parent_id'] ?? 0][] = $node;
        }
        foreach ($snapshot as $course) {
            if ($course['kind'] !== 'course') {
                continue;
            }
            $previous = [];
            $required = 0;
            $walk = function (int $parent) use (&$walk, &$previous, &$required, $children): void {
                foreach ($children[$parent] ?? [] as $node) {
                    if ($node['kind'] !== 'lesson') {
                        $walk($node['id']);

                        continue;
                    }
                    foreach (self::prerequisites($node) as $prerequisite) {
                        if (($previous[$prerequisite] ?? false) !== true) {
                            throw ValidationException::withMessages(['curriculum' => __('Prerequisites must be earlier required lessons in the same course.')]);
                        }
                    }
                    $previous[$node['id']] = self::required($node);
                    $required += self::required($node) ? 1 : 0;
                }
            };
            $walk($course['id']);
            if ($previous !== [] && $required === 0) {
                throw ValidationException::withMessages(['curriculum' => __('Each course needs at least one required lesson.')]);
            }
        }
    }
}
