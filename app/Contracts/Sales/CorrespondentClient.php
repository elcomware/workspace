<?php

namespace App\Contracts\Sales;

/**
 * A client account with its main contact and current request.
 */
final readonly class CorrespondentClient
{
    /** @param  list<string>  $requested  titles of the client's open requests */
    public function __construct(
        public int $accountId,
        public string $organisation,
        /** Name of the account's main contact, or the account name. */
        public string $contact,
        public ?string $email,
        /** What the client needs, from the latest opportunity. */
        public string $objective,
        /** Agreed outputs or next step, from the latest opportunity. */
        public string $next,
        public array $requested = [],
    ) {}
}
