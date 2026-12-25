<?php

namespace App\Contracts\Catalogue;

/** Product classification is published editorial metadata, never a purchase entitlement. */
enum PublicProductCategory: string
{
    case Software = 'software';
    case BrandTemplates = 'brand-templates';
    case BooksGuides = 'books-guides';
    case DigitalResources = 'digital-resources';
    case Training = 'training';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $category): string => $category->value, self::cases());
    }

    public static function fromContent(mixed $value): ?self
    {
        return is_string($value) ? self::tryFrom($value) : null;
    }
}
