<?php

namespace App\Contracts\Portal;

final readonly class SharedProject
{
    /** @param list<array{title:string,url:string}> $decisions */
    public function __construct(public string $id, public string $url, public string $organization, public string $code, public string $name, public string $client, public string $owner, public string $stage, public ?string $due, public int $tasksDone, public int $tasksTotal, public int $pending, public int $openTickets, public bool $canApprove, public ?string $expires, public array $decisions = []) {}
}
