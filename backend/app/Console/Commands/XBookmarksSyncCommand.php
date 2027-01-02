<?php

namespace App\Console\Commands;

use App\Exceptions\XAuthorizationLostException;
use App\Exceptions\XBookmarksException;
use App\Models\XBookmarkConnection;
use App\Support\BcraSyncNotifier;
use App\Services\XBookmarks\XAuthorization;
use App\Services\XBookmarks\XBookmarksSyncService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Cada hora: publica en Slack los guardados nuevos de la cuenta de X del CEO (tarea #789).
 * Sin credenciales, o sin autorización todavía, no hace nada y sale bien (no es un fallo).
 * Una caída de la autorización o un fallo de envío salen con código 1 y avisan por mail una vez por caída.
 */
class XBookmarksSyncCommand extends Command
{
    protected $signature   = 'xbookmarks:sync';
    protected $description = 'Envía a Slack los guardados nuevos de X del CEO';

    public function handle(XBookmarksSyncService $service, BcraSyncNotifier $notifier): int
    {
        if (!XAuthorization::configured()) {
            $this->info('Inactivo: faltan credenciales X_BOOKMARKS_* en el entorno.');
            Log::info('xbookmarks.inactive', ['why' => 'sin credenciales']);
            return 0;
        }

        $conn = XBookmarkConnection::current();
        if ($conn->status === 'pending_auth') {
            $this->info('Inactivo: falta que el CEO autorice su cuenta (php artisan xbookmarks:authorize).');
            Log::info('xbookmarks.inactive', ['why' => 'sin autorizar']);
            return 0;
        }
        if ($conn->status === 'revoked') {
            $this->error('La autorización de X está caída: hay que volver a autorizar.');
            Log::error('xbookmarks.run', ['result' => 'authorization_lost']);
            return 1;
        }

        try {
            $report = $service->run($conn);
        } catch (\Throwable $e) {
            $lost   = $e instanceof XAuthorizationLostException;
            $reason = $e instanceof XBookmarksException ? $e->getMessage() : 'Error inesperado (' . class_basename($e) . ' en ' . basename($e->getFile()) . ':' . $e->getLine() . ')';
            if ($lost && $conn->status !== 'revoked') {
                app(XAuthorization::class)->markRevoked($conn, 'rechazo de X durante la lectura');
            }
            $this->error("Falló: {$reason}");
            Log::error('xbookmarks.run', ['result' => $lost ? 'authorization_lost' : 'failed', 'reason' => $reason]);
            $this->alertOnce($conn, $notifier, $lost ? 'Se cayó la autorización de la cuenta de X' : 'Falló la lectura de guardados de X', $reason . ($lost ? "\n\nHay que volver a conectar la cuenta: php artisan xbookmarks:authorize." : ''));
            return 1;
        }

        $this->info(sprintf(
            'leídos %d · nuevos %d · enviados %d · fallidos %d · pendientes %d%s',
            $report['read'], $report['new'], $report['sent'], $report['failed'], $report['pending'],
            $report['baseline'] ? ' · primera corrida: lo existente se marcó sin enviar' : ''
        ));
        Log::info('xbookmarks.run', ['result' => $report['failed'] > 0 ? 'delivery_failed' : 'ok'] + $report);

        if ($report['failed'] > 0) {
            $this->alertOnce($conn, $notifier, 'Falló el envío a Slack de guardados de X', "No se pudieron enviar {$report['failed']} guardados en esta corrida; quedan {$report['pending']} pendientes y se reintentan cada hora (detalle en xbookmarks.delivery_failed).");
            return 1;
        }

        $conn->update(['alert_sent_at' => null]);
        return 0;
    }

    /** Un solo mail por caída: se rearma con la primera corrida buena o al volver a autorizar. */
    private function alertOnce(XBookmarkConnection $conn, BcraSyncNotifier $notifier, string $subject, string $body): void
    {
        $conn->refresh();
        if ($conn->alert_sent_at !== null) {
            return;
        }
        try {
            $notifier->news("Números Rojos – {$subject}", $body . "\n\nHora: " . now()->format('Y-m-d H:i:s T (P)'));
            $conn->update(['alert_sent_at' => now()]);
        } catch (\Throwable $e) {
            Log::error('xbookmarks.alert_mail_failed', ['reason' => class_basename($e)]);
        }
    }
}
