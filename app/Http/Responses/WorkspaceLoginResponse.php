<?php

namespace App\Http\Responses;

use Inertia\Inertia;
use Laravel\Fortify\Http\Responses\LoginResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

final class WorkspaceLoginResponse extends LoginResponse
{
    public function toResponse($request): Response
    {
        // Let Fortify consume the intended URL and preserve its JSON contract.
        $response = parent::toResponse($request);

        return $response instanceof RedirectResponse
            ? Inertia::location($response)
            : $response;
    }
}
