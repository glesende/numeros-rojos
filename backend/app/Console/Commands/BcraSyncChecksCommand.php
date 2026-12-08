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

        if ($report['rows_inserted'] > 0) {
            $this->notifyNews('Números Rojos – BCRA: nuevos cheques rechazados registrados', implode("\n", [
                'SINCRONIZACIÓN DE CHEQUES RECHAZADOS (BCRA)',
                str_repeat('─', 60),
                '',
                "CUIT consultado    : {$report['identifier']}",
                "Causales recibidas  : {$report['causes']}",
                "Cheques recibidos   : {$report['rows_seen']}",
                "Cheques nuevos      : {$report['rows_inserted']}",
                '',
                'Se registraron cheques rechazados nuevos.',
            ]), $report['new_rows']);
        } else {
            $this->logMail(false, 'sin novedades');
        }

        $this->info('Sincronización finalizada.');
    }
}
