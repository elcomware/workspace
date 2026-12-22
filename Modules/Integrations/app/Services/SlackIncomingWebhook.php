<?php

namespace Modules\Integrations\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

final class SlackIncomingWebhook
{
    public const string MESSAGE = 'Workspace Slack connection test.';

    public static function accepts(string $url): bool
    {
        return strlen($url) <= 300 && preg_match('~\Ahttps://hooks\.slack\.com/services/[A-Za-z0-9]+/[A-Za-z0-9]+/[A-Za-z0-9]+\z~D', $url) === 1;
    }

    public function test(string $url): string
    {
        if (! self::accepts($url)) {
            return 'failed';
        }

        try {
            $response = Http::asJson()->withoutRedirecting()->connectTimeout(3)->timeout(6)->post($url, ['text' => self::MESSAGE]);
        } catch (ConnectionException) {
            return 'unknown';
        }

        if ($response->status() === 200 && trim($response->body()) === 'ok') {
            return 'delivered';
        }

        return $response->serverError() || $response->redirect() ? 'unknown' : 'failed';
    }
}
