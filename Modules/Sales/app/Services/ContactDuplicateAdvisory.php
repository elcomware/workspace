<?php

namespace Modules\Sales\Services;

/** Advisory only. Capture and the atomic import remain authoritative. */
final class ContactDuplicateAdvisory
{
    private const int CANDIDATE_LIMIT = 2000;

    /** @param list<string> $contacts
     * @return list<int>|null Null means an incomplete search.
     */
    public function matches(int $organizationId, array $contacts, ?string $brief, bool $includeLeads = true, bool $includeContacts = true): ?array
    {
        $keys = array_map(self::key(...), $contacts);
        $briefKey = $brief === null ? null : self::fold($brief);
        $known = [];
        $rows = ContactDirectory::duplicateCandidates($organizationId, array_values(array_unique($keys)), $brief !== null, self::CANDIDATE_LIMIT + 1, $includeLeads, $includeContacts);
        foreach ($rows as $row) {
            $key = self::key((string) $row->about);
            if ($briefKey === null || self::fold((string) $row->objective) === $briefKey) {
                $known[$key] = true;
            }
        }
        $matches = [];
        foreach ($keys as $index => $key) {
            if (isset($known[$key])) {
                $matches[] = $index;
            }
        }

        return count($rows) > self::CANDIDATE_LIMIT && count($matches) < count($keys) ? null : $matches;
    }

    public static function key(string $value): string
    {
        return preg_match('/^\+?[\d ().-]+$/D', $value) === 1
            ? (string) preg_replace('/^00/', '', (string) preg_replace('/\D/', '', $value))
            : self::fold($value);
    }

    private static function fold(string $value): string
    {
        // ECMAScript trim whitespace, rather than PHP's ASCII-only trim.
        $space = '[\x{0009}-\x{000D}\x{0020}\x{00A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}\x{FEFF}]';

        return mb_strtolower((string) preg_replace('/\A'.$space.'+|'.$space.'+\z/u', '', $value), 'UTF-8');
    }
}
