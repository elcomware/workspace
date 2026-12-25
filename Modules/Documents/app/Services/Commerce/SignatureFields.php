<?php

namespace Modules\Documents\Services\Commerce;

/** Exact bounded server-owned signature inputs. No markup, style, image or arbitrary protocol. */
final readonly class SignatureFields implements \JsonSerializable, GenerationFields
{
    private function __construct(public string $name, public string $organization, public string $title, public string $email, public string $phone, public string $website) {}

    /** @param array<string,mixed> $input */
    public static function parse(#[\SensitiveParameter] array $input): ?self
    {
        $limits = ['name' => 80, 'organization' => 100, 'title' => 80, 'email' => 254, 'phone' => 32, 'website' => 180];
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
        if ($values['name'] === '' || strlen($values['email']) > 254 || filter_var($values['email'], FILTER_VALIDATE_EMAIL) === false) {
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

    /** @return array{name:string,organization:string,title:string,email:string,phone:string,website:string} */
    public function facts(): array
    {
        return ['name' => $this->name, 'organization' => $this->organization, 'title' => $this->title, 'email' => $this->email, 'phone' => $this->phone, 'website' => $this->website];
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
        throw new \LogicException('Private signature input cannot be serialized.');
    }
}
