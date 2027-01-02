<?php

namespace App\Services\XBookmarks;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** Publica con un webhook entrante. La URL es un secreto: nunca aparece en mensajes de error ni logs. */
class SlackWebhookPoster implements SlackPoster
{
    public function post(array $payload): void
    {
        $url = (string) config('xbookmarks.slack_webhook');

        try {
            $response = Http::timeout(15)->asJson()->post($url, $payload + ['unfurl_links' => false, 'unfurl_media' => false]);
        } catch (ConnectionException) {
            throw new SlackPostException('Slack: sin respuesta', true);
        } catch (\Throwable $e) {
            throw new SlackPostException('Slack: error de red (' . class_basename($e) . ')', true);
        }

        if ($response->successful()) {
            return;
        }

        $status = $response->status();
        $detail = mb_substr(preg_replace('/[^\w ]/u', '', (string) $response->body()), 0, 60);
        throw new SlackPostException("Slack: HTTP {$status} {$detail}", $status === 429 || $status >= 500);
    }
}
