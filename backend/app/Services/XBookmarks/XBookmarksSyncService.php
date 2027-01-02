<?php

namespace App\Services\XBookmarks;

use App\Exceptions\XAuthorizationLostException;
use App\Models\XBookmark;
use App\Models\XBookmarkConnection;
use Illuminate\Support\Facades\Log;

/**
 * Lee los guardados de la cuenta conectada y publica en Slack cada uno nuevo, una sola vez.
 * Cada guardado nuevo se persiste (con el mensaje armado) antes de enviarlo: si Slack falla queda `pending`
 * y se reintenta en la próxima corrida sin depender de que X lo siga devolviendo.
 */
class XBookmarksSyncService
{
    /** Tras este número de fallos del mensaje armado se manda una versión mínima (solo texto y enlace). */
    private const FALLBACK_AFTER_ATTEMPTS = 2;

    public function __construct(
        private XApi $api,
        private SlackPoster $slack,
        private XAuthorization $auth,
        private BookmarkFormatter $formatter,
    ) {
    }

    /**
     * @return array{read:int,new:int,sent:int,failed:int,pending:int,baseline:bool}
     * @throws XAuthorizationLostException
     */
    public function run(XBookmarkConnection $conn): array
    {
        $report = ['read' => 0, 'new' => 0, 'sent' => 0, 'failed' => 0, 'pending' => 0, 'baseline' => false];

        $token    = $this->auth->accessToken($conn);
        $baseline = $conn->baseline_done_at === null;
        $report['baseline'] = $baseline;

        $this->collect($conn, $token, $baseline, $report);

        if ($baseline) {
            // Lo que ya estaba guardado se marca como visto sin enviarlo.
            $conn->update(['baseline_done_at' => now()]);
        } else {
            $this->deliver($report);
        }

        $report['pending'] = XBookmark::where('status', 'pending')->count();
        return $report;
    }

    private function collect(XBookmarkConnection $conn, string $token, bool $baseline, array &$report): void
    {
        $pages     = $baseline ? config('xbookmarks.baseline_max_pages') : config('xbookmarks.max_pages');
        $pageToken = null;
        $fresh     = []; // de más nuevo a más viejo, como los devuelve X

        for ($i = 0; $i < $pages; $i++) {
            $page = $this->api->bookmarks($token, $conn->x_user_id, $pageToken);
            $knownInPage = false;

            foreach ($page['data'] as $tweet) {
                $report['read']++;
                if (XBookmark::where('tweet_id', $tweet['id'])->exists()) {
                    $knownInPage = true;
                    continue;
                }
                $fresh[] = [$tweet, $page['includes']];
            }

            $pageToken = $page['meta']['next_token'] ?? null;
            // En régimen alcanza con llegar a lo ya visto; la primera corrida recorre todo.
            if ($pageToken === null || (!$baseline && $knownInPage)) {
                break;
            }
        }

        // Se insertan del más viejo al más nuevo: el orden de id es el orden de envío.
        foreach (array_reverse($fresh) as [$tweet, $includes]) {
            $row = [
                'tweet_id' => $tweet['id'],
                'status'   => $baseline ? 'baseline' : 'pending',
                'payload'  => $baseline ? null : json_encode($this->formatter->format($tweet, $includes)),
                'seen_at'  => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ];
            if (XBookmark::insertOrIgnore($row) && !$baseline) {
                $report['new']++;
            }
        }
    }

    private function deliver(array &$report): void
    {
        foreach (XBookmark::where('status', 'pending')->orderBy('id')->get() as $bookmark) {
            $payload = $bookmark->payload;
            if ($bookmark->attempts >= self::FALLBACK_AFTER_ATTEMPTS) {
                $payload = ['text' => $payload['text'] ?? ('Guardado de X ' . $bookmark->tweet_id)];
            }

            try {
                $this->slack->post($payload);
            } catch (SlackPostException $e) {
                $bookmark->update(['attempts' => $bookmark->attempts + 1, 'last_error' => mb_substr($e->getMessage(), 0, 250)]);
                $report['failed']++;
                Log::warning('xbookmarks.delivery_failed', ['tweet_id' => $bookmark->tweet_id, 'attempts' => $bookmark->attempts, 'reason' => $e->getMessage()]);
                if ($e->transient) {
                    break; // Slack caído o limitando: no seguir golpeando, el resto queda pendiente
                }
                continue;
            }

            $bookmark->update(['status' => 'sent', 'sent_at' => now(), 'last_error' => null]);
            $report['sent']++;
        }
    }
}
