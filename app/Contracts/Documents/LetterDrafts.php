<?php

namespace App\Contracts\Documents;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Container\Attributes\Bind;

/**
 * Lets a module draft a plain letter (job offer, leave decision) in the
 * document studio without knowing its models. Implemented by Documents.
 */
#[Bind(NullLetterDrafts::class)]
interface LetterDrafts
{
    /**
     * Creates a draft document with one revision holding $body and returns
     * the id of that first document version.
     */
    public function draft(Organization $organization, Membership $author, string $kind, string $title, string $body): int;
}
