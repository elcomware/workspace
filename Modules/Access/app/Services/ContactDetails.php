<?php

namespace Modules\Access\Services;

use App\Models\Organization;
use Modules\Access\Models\OrganizationContact;

/**
 * Organisation contact details: defaults, normalisation and the prototype's
 * validation rules (scripts/contact.mjs). Empty fields are hidden publicly.
 */
final class ContactDetails
{
    /** Social fields and the hosts their links must point to. */
    private const array DOMAINS = [
        'linkedin' => ['linkedin.com'],
        'github' => ['github.com'],
        'facebook' => ['facebook.com'],
        'instagram' => ['instagram.com'],
        'youtube' => ['youtube.com'],
        'whatsapp' => ['wa.me', 'api.whatsapp.com', 'whatsapp.com'],
        'x' => ['x.com', 'twitter.com'],
    ];

    /**
     * Read older fixed fields as editable rows until the next save.
     *
     * @param  array<array-key,mixed>  $values
     * @return list<array{label:string,url:string}>
     */
    public static function socials(array $values): array
    {
        $profiles = [];
        if (is_array($values['socials'] ?? null)) {
            foreach ($values['socials'] as $row) {
                if (is_array($row) && is_string($row['label'] ?? null) && is_string($row['url'] ?? null)) {
                    $profiles[] = ['label' => $row['label'], 'url' => $row['url']];
                }
            }

            return $profiles;
        }
        foreach (['linkedin' => 'LinkedIn', 'github' => 'GitHub', 'whatsapp' => 'WhatsApp', 'facebook' => 'Facebook', 'instagram' => 'Instagram', 'youtube' => 'YouTube', 'x' => 'X'] as $key => $name) {
            $url = $values[$key] ?? null;
            if (is_string($url) && str_starts_with($url, 'https://')) {
                $profiles[] = ['label' => $name, 'url' => $url];
            }
        }

        return $profiles;
    }

    /** @return array<string, string> */
    public function blank(Organization $organization): array
    {
        return ['organisation' => $organization->name] + array_fill_keys(array_slice(OrganizationContact::FIELDS, 1), '');
    }

    /**
     * @param  array<array-key, mixed>|null  $values
     * @return array<string, string|list<array{label:string,url:string}>>
     */
    public function normalise(?array $values, Organization $organization): array
    {
        $base = $this->blank($organization);
        $out = [];
        foreach (OrganizationContact::FIELDS as $key) {
            $value = $values[$key] ?? ($values === null ? $base[$key] : '');
            $out[$key] = is_string($value) ? $value : '';
        }

        $out['socials'] = self::socials($values ?? []);
        if (isset($values['socials'])) {
            foreach (array_keys(self::DOMAINS) as $key) {
                $out[$key] = '';
            }
            foreach ($out['socials'] as $profile) {
                $key = strtolower($profile['label']);
                if (isset(self::DOMAINS[$key]) && $out[$key] === '') {
                    $out[$key] = $profile['url'];
                }
            }
        }

        return $out;
    }

    /** @return array{draft:array<string,mixed>,published:array<string,mixed>} */
    public function current(Organization $organization): array
    {
        $row = OrganizationContact::query()->where('organization_id', $organization->id)->first();

        return [
            'draft' => $this->normalise($row?->draft, $organization),
            'published' => $this->normalise($row?->published, $organization),
        ];
    }

    /** @param array<string, string|list<array{label:string,url:string}>> $data */
    public function issue(array $data): ?string
    {
        foreach ($data as $key => $raw) {
            if (is_array($raw)) {
                foreach ($raw as $profile) {
                    $parts = parse_url($profile['url']);
                    if (! $parts || ($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['pass']) || str_contains($profile['url'], '\\') || preg_match('/[\s\x00-\x1f]/', $profile['url'])) {
                        return 'Use a full HTTPS profile link without embedded credentials.';
                    }
                }

                continue;
            }
            if (mb_strlen($raw) > 350) {
                return 'Use up to 350 characters per contact field.';
            }
            if ($raw === '') {
                continue;
            }
            if ($key === 'organisation' && trim($raw) !== '' && mb_strlen($raw) <= 90) {
                continue;
            }
            if ($key === 'phone' && $raw === '+228 XX XX XX XX') {
                continue;
            }
            if (isset(self::DOMAINS[$key]) && mb_strtolower($raw) === '['.$key.']') {
                continue;
            }
            if ($key === 'address' && trim($raw) !== '') {
                continue;
            }
            if ($key === 'phone' && preg_match('/^\+?[\d ()-]{6,35}$/', $raw) === 1 && strlen((string) preg_replace('/\D/', '', $raw)) >= 6) {
                continue;
            }
            if ($key === 'email' && preg_match('/^[a-zA-Z0-9._+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}$/', $raw) === 1) {
                continue;
            }
            if (isset(self::DOMAINS[$key])) {
                if ($this->validProfile($raw, self::DOMAINS[$key])) {
                    continue;
                }

                return 'Enter the full HTTPS address of your '.$key.' profile or clear this field.';
            }

            return 'Check the '.$key.' field in Contact details.';
        }

        return null;
    }

    /** @param list<string> $domains */
    private function validProfile(string $raw, array $domains): bool
    {
        $url = parse_url($raw);
        if ($url === false || preg_match('/[\s\\\\]/', $raw) === 1) {
            return false;
        }
        $host = strtolower($url['host'] ?? '');
        if (($url['scheme'] ?? '') !== 'https' || isset($url['user']) || isset($url['pass']) || isset($url['port'])) {
            return false;
        }
        if (strlen($url['path'] ?? '') <= 1) {
            return false;
        }
        foreach ($domains as $domain) {
            if ($host === $domain || str_ends_with($host, '.'.$domain)) {
                return true;
            }
        }

        return false;
    }
}
