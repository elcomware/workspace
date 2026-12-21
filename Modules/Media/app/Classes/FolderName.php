<?php

namespace Modules\Media\Classes;

use InvalidArgumentException;

final readonly class FolderName
{
    public string $value;

    public function __construct(string $input)
    {
        $name = preg_replace('/^\s+|\s+$/u', '', $input);
        if ($name === null || in_array($name, ['', '.', '..'], true) ||
            mb_strlen($name) > 180 || str_contains($name, '/') || str_contains($name, '\\') ||
            preg_match('/[\p{Cc}\p{Cf}]/u', $name)) {
            throw new InvalidArgumentException('Use 1–180 characters without path separators or control characters.');
        }

        $this->value = $name;
    }
}
