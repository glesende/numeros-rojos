<?php

namespace App\Console\Commands;

use App\Models\ScheduledJobRun;
use Illuminate\Console\Command;

/**
 * Métricas para el monitoreo de la oficina (una línea).
 *   failed         -> 1 si la última corrida terminada de xbookmarks:sync falló (incluye autorización caída), si no 0
 *   stale-minutes  -> minutos desde la última corrida terminada (corre cada hora; alerta si > 150). Sin corridas, 0.
 */
class XBookmarksHeartbeatCommand extends Command
{
    protected $signature   = 'xbookmarks:heartbeat {metric : failed | stale-minutes}';
    protected $description = 'Métrica del latido de xbookmarks:sync (ver scheduled_job_runs)';

    public function handle(): int
    {
        $last = ScheduledJobRun::where('command', 'xbookmarks:sync')->where('status', '!=', 'running')->orderByDesc('started_at')->first();

        return match ($this->argument('metric')) {
            'failed'        => $this->value($last && $last->status === 'failed' ? 1 : 0),
            'stale-minutes' => $this->value($last ? (int) $last->finished_at->diffInMinutes(now()) : 0),
            default         => $this->unknown(),
        };
    }

    private function value(int $v): int
    {
        $this->line((string) $v);
        return 0;
    }

    private function unknown(): int
    {
        $this->error('Métrica desconocida: usar failed o stale-minutes');
        return 1;
    }
}
