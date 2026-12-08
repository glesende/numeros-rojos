<?php

namespace App\Console\Commands;

use App\Services\BcraQuoteSyncService;

class BcraSyncQuotesCommand extends BcraSyncCommand
{
    protected $signature   = 'bcra:sync-quotes';
    protected $description = 'Sincroniza la cotización histórica del dólar contra el BCRA (desde la última guardada hasta hoy)';

    /** Solo manda mail si falla: una cotización nueva no cuenta como novedad (llegaría cada día hábil). */
    protected function sync(): void
    {
        $this->info('Iniciando sincronización de cotizaciones USD (BCRA)...');

        $report = app(BcraQuoteSyncService::class)->run();

        if ($report['from'] === null) {
            $this->info('Ya está al día, no hay fechas nuevas para consultar.');
        } else {
            $this->info("Rango consultado: {$report['from']} a {$report['to']}");
            $this->info("Cotizaciones recibidas: {$report['fetched']}");
            $this->info("Nuevas: {$report['inserted']} · Actualizadas: {$report['updated']}");
        }

        $this->logMail(false, 'cotizaciones: solo se avisa ante fallos');
    }
}
