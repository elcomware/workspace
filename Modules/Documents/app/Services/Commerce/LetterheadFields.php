<?php

namespace Modules\Documents\Services\Commerce;

/** Bounded, plain-text A4 letterhead identity fields; no logo, body or style input. */
final readonly class LetterheadFields implements \JsonSerializable, GenerationFields
{
    private function __construct(public string $organization, public string $tagline, public string $address, public string $email, public string $phone, public string $website) {}

    /** @param array<string,mixed> $input */
    public static function parse(#[\SensitiveParameter] array $input): ?self
    {
        $limits = ['organization' => 100, 'tagline' => 100, 'address' => 180, 'email' => 254, 'phone' => 32, 'website' => 180];
        if (array_diff_key($input, $limits) !== []) {
            return null;
        }
        $values = [];
        foreach ($limits as $key => $limit) {
            $raw = $input[$key] ?? '';
            if (! is_string($raw) || strlen($raw) > $limit * 4 || preg_match('/[\p{C}]/u', $raw) !== 0 || mb_strlen($raw) > $limit) {
                return null;
            }
            $values[$key] = trim($raw);
        }
        if ($values['organization'] === '' || ($values['email'] !== '' && (strlen($values['email']) > 254 || filter_var($values['email'], FILTER_VALIDATE_EMAIL) === false))) {
            return null;
        }
        if ($values['phone'] !== '' && (! preg_match('/^\+?[0-9][0-9 ().-]{5,30}[0-9]$/D', $values['phone'])
            || ! preg_match('/^\+?[0-9]{7,15}$/D', preg_replace('/[^+0-9]/', '', $values['phone']) ?? ''))) {
            return null;
        }
        if ($values['website'] !== '' && ! GenerationFieldValidation::validWebsite($values['website'])) {
            return null;
        }

        return new self(...$values);
    }

    /** @return array<string,string> */
    public function facts(): array
    {
        return ['organization' => $this->organization, 'tagline' => $this->tagline, 'address' => $this->address, 'email' => $this->email, 'phone' => $this->phone, 'website' => $this->website];
    }

    /** @return array{} */
    public function jsonSerialize(): array
    {
        return [];
    }

    /** @return array{} */
    public function __debugInfo(): array
    {
        return [];
    }

    /** @return never */
    public function __serialize(): array
    {
        throw new \LogicException('Private letterhead input cannot be serialized.');
    }
}
