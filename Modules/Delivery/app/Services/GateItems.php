<?php

namespace Modules\Delivery\Services;

use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/** Keep a stable reference through reordering, without trusting submitted file or review data. */
final class GateItems
{
    /** @return list<array<string,mixed>> */
    public static function read(string $json, int $gate): array
    {
        $items = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        foreach ($items as $index => &$item) {
            $item['key'] ??= 'legacy-'.$gate.'-'.$index;
            $item['status'] ??= 'Planned';
        }

        return $items;
    }

    /** @param list<array<string,mixed>> $submitted
     * @return list<array<string,mixed>> */
    public static function revision(array $submitted, ?\stdClass $previous): array
    {
        $existing = $previous ? array_column(self::read($previous->items, $previous->id), null, 'key') : [];
        $items = [];
        foreach ($submitted as $item) {
            $key = $item['key'] ?? '';
            $old = $existing[$key] ?? null;
            unset($existing[$key]);
            $status = in_array($item['status'] ?? '', ['Planned', 'In progress'], true) ? $item['status'] : ($old['status'] ?? 'Planned');
            $items[] = Arr::only($item, ['title', 'criteria', 'format', 'description', 'owner', 'due', 'value', 'shared']) + ['key' => $old['key'] ?? (string) Str::uuid(), 'status' => $status];
        }

        return $items;
    }
}
