<?php

namespace App\Console\Commands;

use App\Services\BcraDebtSyncService;

class BcraSyncDebtsCommand extends BcraSyncCommand
{
    protected $signature   = 'bcra:sync-debts';
    protected $description = 'Sincroniza la deuda bancaria histórica del CUIT configurado contra el BCRA';

    protected function sync(): void
    {
        $this->info('Iniciando sincronización de deudas bancarias (BCRA)...');

        $report = app(BcraDebtSyncService::class)->run();

        if ($report === null) {
            $this->warn('No hay CUIT configurado en Configuración → Banco Central. Nada para hacer.');
            $this->logMail(false, 'sin CUIT configurado');
            return;
        }

        $this->info("CUIT consultado: {$report['identifier']}");
        $this->info("Períodos recibidos: {$report['periods']}");
        $this->info("Filas recibidas: {$report['rows_seen']}");
        $this->info("Filas nuevas: {$report['rows_inserted']}");

        $this->info('Filas con cambios: ' . count($report['changes']));

        if ($report['rows_inserted'] > 0 || $report['changes'] !== []) {
            $lines = [];
            if ($report['rows_inserted'] > 0) {
                $lines[] = 'Se insertaron registros nuevos de deuda bancaria.';
            }
            if ($report['changes'] !== []) {
                array_push($lines, 'Rectificaciones del BCRA en deudas ya registradas:', ...$this->describeChanges($report['changes']));
            }

            $this->notifyNews('Números Rojos – BCRA: novedades en deudas bancarias', implode("\n", [
                'SINCRONIZACIÓN DE DEUDAS BANCARIAS (BCRA)',
                str_repeat('─', 60),
                '',
                "CUIT consultado    : {$report['identifier']}",
                "Períodos recibidos  : {$report['periods']}",
                "Filas recibidas     : {$report['rows_seen']}",
                "Filas nuevas        : {$report['rows_inserted']}",
                '',
                ...$lines,
            ]), $report['new_rows'], $report['changes']);
        } else {
            $this->logMail(false, 'sin novedades');
        }

        $this->info('Sincronización finalizada.');
    }
}
