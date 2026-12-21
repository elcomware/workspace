<?php

namespace App\Contracts\Access;

/**
 * Published organisation contact details. An empty string means "hidden".
 */
final readonly class PublicContact
{
    /** @param list<array{label:string,url:string}> $socials */
    public function __construct(
        public string $organisation,
        public string $address,
        public string $phone,
        public string $email,
        public string $linkedin,
        public string $github,
        public string $whatsapp,
        public string $facebook,
        public string $instagram,
        public string $youtube,
        public string $x,
        public array $socials = [],
    ) {}
}
