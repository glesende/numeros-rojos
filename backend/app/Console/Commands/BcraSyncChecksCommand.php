<?php

namespace App\Console\Commands;

use App\Services\BcraCheckSyncService;

class BcraSyncChecksCommand extends BcraSyncCommand
{
    protected $signature   = 'bcra:sync-checks';
    protected $description = 'Sincroniza los cheques rechazados del CUIT configurado contra el BCRA';

    protected function sync(): void
    {
        $this->info('Iniciando sincronización de cheques rechazados (BCRA)...');

        $report = app(BcraCheckSyncService::class)->run();

        if ($report === null) {
            $this->warn('No hay CUIT configurado en Configuración → Banco Central. Nada para hacer.');
            $this->logMail(false, 'sin CUIT configurado');
            return;
        }

        $this->info("CUIT consultado: {$report['identifier']}");
        $this->info("Causales recibidas: {$report['causes']}");
        $this->info("Cheques recibidos: {$report['rows_seen']}");
        $this->info("Cheques nuevos: {$report['rows_inserted']}");
        $this->info('Cheques con cambios: ' . count($report['changes']));
        $this->info('Cheques que el BCRA dejó de informar: ' . count($report['missing']));

        $lines = [];
        if ($report['rows_inserted'] > 0) {
            $lines[] = 'Se registraron cheques rechazados nuevos.';
        }
        if ($report['changes'] !== []) {
            array_push($lines, 'Cambios informados por el BCRA en cheques ya registrados:', ...$this->describeChanges($report['changes']));
        }
        foreach ($report['missing'] as $m) {
            $lines[] = "  - cheque {$m['check_number']} (entidad {$m['entity']}, {$m['amount']}): el BCRA ya no lo informa; se deja de publicar";
        }
        foreach ($report['reappeared'] as $m) {
            $lines[] = "  - cheque {$m['check_number']} (entidad {$m['entity']}): el BCRA volvió a informarlo; se publica de nuevo";
        }

        if ($lines !== []) {
            $this->notifyNews('Números Rojos – BCRA: novedades en cheques rechazados', implode("\n", [
                'SINCRONIZACIÓN DE CHEQUES RECHAZADOS (BCRA)',
                str_repeat('─', 60),
                '',
                "CUIT consultado    : {$report['identifier']}",
                "Causales recibidas  : {$report['causes']}",
                "Cheques recibidos   : {$report['rows_seen']}",
                "Cheques nuevos      : {$report['rows_inserted']}",
                '',
                ...$lines,
            ]), $report['new_rows'], array_merge($report['changes'], $report['missing'], $report['reappeared']));
        } else {
            $this->logMail(false, 'sin novedades');
        }

        $this->info('Sincronización finalizada.');
    }
}
