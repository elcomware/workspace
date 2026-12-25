<?php

namespace App\Http\Controllers;

use App\Contracts\Learning\PublicCredentialVerification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

final readonly class CredentialVerificationController
{
    public function __invoke(Request $request, string $locale, string $reference, PublicCredentialVerification $verification): Response
    {
        App::setLocale($locale);
        $result = $verification->verify($reference);
        abort_if($result === null, 404);
        $response = $request->expectsJson()
            ? response()->json($result)
            : response()->view('verify-certificate', ['credential' => $result, 'locale' => $locale]);

        return $response->header('Cache-Control', 'no-store, private')->header('X-Robots-Tag', 'noindex, nofollow')->header('Referrer-Policy', 'no-referrer')->header('X-Content-Type-Options', 'nosniff');
    }
}
