<?php

namespace App\Console\Commands;

use App\Exceptions\BcraSyncException;
use App\Support\BcraSyncNotifier;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Base de los comandos `bcra:sync-*` (corren a diario, ver bootstrap/app.php). Política de correo:
 * solo con novedades o ante un fallo. Cada corrida deja en el log si mandó mail y por qué.
 */
abstract class BcraSyncCommand extends Command
{
    protected BcraSyncNotifier $notifier;

    public function handle(BcraSyncNotifier $notifier): int
    {
        $this->notifier = $notifier;

        try {
            $this->sync();
            return 0;
        } catch (\Throwable $e) {
            $reason = $notifier->summarize($e);
            $this->error("Error en la sincronización: {$reason}");
            Log::error('bcra.sync.failed', ['command' => $this->getName(), 'reason' => $reason, 'exception' => get_class($e)]);

            if ($notifier->failure($this->getName(), $e)) {
                $this->logMail(true, 'fallo de la sincronización');
            } else {
                $this->logMail(false, 'no se pudo enviar el aviso de fallo');
            }
            return 1;
        }
    }

    /** Hace la sincronización; cualquier excepción se trata como fallo de la corrida. */
    abstract protected function sync(): void;

    /**
     * Manda el mail de novedades. Si no sale, las filas ya quedaron guardadas y la próxima corrida
     * no las verá como nuevas: se registran en el log y la corrida falla.
     */
    protected function notifyNews(string $subject, string $body, array $newRows, array $changes = []): void
    {
        $context = ['command' => $this->getName(), 'count' => count($newRows), 'rows' => $newRows];
        if ($changes !== []) {
            $context['changes'] = $changes;
        }
        Log::info('bcra.sync.new_rows', $context);

        try {
            $this->notifier->news($subject, $body);
        } catch (\Throwable $e) {
            $reason = $this->notifier->summarize($e);
            Log::error('bcra.sync.news_not_sent', $context + ['reason' => $reason]);
            throw new BcraSyncException(
                'Hay ' . count($newRows) . ' filas nuevas y ' . count($changes) . " cambios pero falló el mail de novedades: {$reason}",
                0,
                $e
            );
        }

        $this->logMail(true, 'novedades');
        $this->info('Se ha enviado el reporte por email.');
    }

    protected function logMail(bool $sent, string $why): void
    {
        Log::info('bcra.sync.mail', ['command' => $this->getName(), 'sent' => $sent, 'why' => $why]);
    }

    /** @param list<array{field:string,old:mixed,new:mixed}> $changes cada uno con la identificación de su fila */
    protected function describeChanges(array $changes): array
    {
        $fmt = fn ($v) => $v === null ? 'vacío' : (is_bool($v) ? ($v ? 'sí' : 'no') : (string) $v);

        return array_map(function (array $c) use ($fmt) {
            $key = collect($c)->except(['field', 'old', 'new'])->map(fn ($v, $k) => "$k $v")->implode(', ');
            return "  - $key: {$c['field']} {$fmt($c['old'])} → {$fmt($c['new'])}";
        }, $changes);
    }
}
