<?php

namespace App\Services;

use App\Models\RejectedCheck;
use App\Models\Setting;
use App\Support\BcraHttp;
use GuzzleHttp\Client;
use Illuminate\Support\Facades\DB;

class BcraCheckSyncService
{
    private const BASE_URL = 'https://api.bcra.gob.ar/CentralDeDeudores/v1.0/Deudas/ChequesRechazados/';

    private Client $httpClient;

    public function __construct(?Client $httpClient = null)
    {
        $this->httpClient = $httpClient ?? new Client(['timeout' => 60]);
    }

    /**
     * Fetches rejected checks for the configured CUIT and inserts whatever rows
     * (identifier + check_number + entity) are not already stored.
     *
     * Returns null when there is no CUIT configured — nothing to do.
     *
     * @return array{identifier: string, causes: int, rows_seen: int, rows_inserted: int, new_rows: list<array>}|null
     */
    public function run(): ?array
    {
        $cuit = Setting::get('bcra_cuit');
        if (empty($cuit)) {
            return null;
        }

        $causales     = $this->fetchRejectedChecks($cuit);
        $rowsSeen     = 0;
        $newRows      = [];

        // Todo o nada: si falla a mitad, la próxima corrida vuelve a ver (y avisar) las filas como nuevas.
        DB::transaction(function () use ($causales, $cuit, &$rowsSeen, &$newRows) {
            foreach ($causales as $causal) {
                foreach ($causal['entidades'] ?? [] as $entity) {
                    foreach ($entity['detalle'] ?? [] as $check) {
                        $rowsSeen++;

                        $record = RejectedCheck::firstOrCreate(
                            [
                                'identifier'   => $cuit,
                                'check_number' => $check['nroCheque'],
                                'entity'       => $entity['entidad'],
                            ],
                            [
                                'cause'              => $causal['causal'] ?? '',
                                'rejection_date'     => $check['fechaRechazo'],
                                'amount'             => $check['monto'] ?? 0,
                                'payment_date'       => $check['fechaPago'] ?? null,
                                'fine_payment_date'  => $check['fechaPagoMulta'] ?? null,
                                'fine_status'        => $check['estadoMulta'] ?? null,
                                'personal_account'   => $check['ctaPersonal'] ?? false,
                                'legal_entity_name'  => $check['denomJuridica'] ?? null,
                                'under_review'       => $check['enRevision'] ?? false,
                                'legal_proceeding'   => $check['procesoJud'] ?? false,
                            ]
                        );

                        if ($record->wasRecentlyCreated) {
                            $newRows[] = [
                                'check_number'   => $record->check_number,
                                'entity'         => $record->entity,
                                'rejection_date' => $check['fechaRechazo'],
                                'amount'         => $record->amount,
                            ];
                        }
                    }
                }
            }
        });

        $report = [
            'identifier'    => $cuit,
            'causes'        => count($causales),
            'rows_seen'     => $rowsSeen,
            'rows_inserted' => count($newRows),
            'new_rows'      => $newRows,
        ];

        return $report;
    }

    private function fetchRejectedChecks(string $cuit): array
    {
        $data = BcraHttp::get($this->httpClient, self::BASE_URL . $cuit, [], 'cheques rechazados', allowEmpty: true);

        return $data['results']['causales'] ?? [];
    }
}
