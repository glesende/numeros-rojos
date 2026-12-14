<?php

namespace App\Services;

use App\Models\RejectedCheck;
use App\Models\Setting;
use App\Support\BcraHttp;
use App\Support\BcraRowChanges;
use GuzzleHttp\Client;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class BcraCheckSyncService
{
    private const BASE_URL = 'https://api.bcra.gob.ar/CentralDeDeudores/v1.0/Deudas/ChequesRechazados/';

    private Client $httpClient;

    public function __construct(?Client $httpClient = null)
    {
        $this->httpClient = $httpClient ?? new Client(['timeout' => 60]);
    }

    /**
     * Fetches rejected checks for the configured CUIT. Inserts the rows (identifier + check_number +
     * entity) not stored yet, updates the ones already stored with what the BCRA reports today
     * (payment date, fine, review, legal proceeding, cause...) and marks as missing (never deletes)
     * the stored ones the BCRA no longer reports. An empty response marks nothing.
     *
     * Returns null when there is no CUIT configured — nothing to do.
     *
     * @return array{identifier: string, causes: int, rows_seen: int, rows_inserted: int, new_rows: list<array>, changes: list<array>, missing: list<array>, reappeared: list<array>}|null
     */
    public function run(): ?array
    {
        $cuit = Setting::get('bcra_cuit');
        if (empty($cuit)) {
            return null;
        }

        $causales   = $this->fetchRejectedChecks($cuit);
        $rowsSeen   = 0;
        $newRows    = [];
        $changes    = [];
        $missing    = [];
        $reappeared = [];

        // Todo o nada: si falla a mitad, la próxima corrida vuelve a ver (y avisar) las filas como nuevas.
        DB::transaction(function () use ($causales, $cuit, &$rowsSeen, &$newRows, &$changes, &$missing, &$reappeared) {
            $seenIds = [];

            foreach ($causales as $causal) {
                foreach ($causal['entidades'] ?? [] as $entity) {
                    foreach ($entity['detalle'] ?? [] as $check) {
                        $rowsSeen++;

                        $values = [
                            'cause'             => $causal['causal'] ?? '',
                            'rejection_date'    => $check['fechaRechazo'],
                            'amount'            => $check['monto'] ?? 0,
                            'payment_date'      => $check['fechaPago'] ?? null,
                            'fine_payment_date' => $check['fechaPagoMulta'] ?? null,
                            'fine_status'       => $check['estadoMulta'] ?? null,
                            'personal_account'  => $check['ctaPersonal'] ?? false,
                            'legal_entity_name' => $check['denomJuridica'] ?? null,
                            'under_review'      => $check['enRevision'] ?? false,
                            'legal_proceeding'  => $check['procesoJud'] ?? false,
                        ];

                        $record = RejectedCheck::firstOrCreate(
                            ['identifier' => $cuit, 'check_number' => $check['nroCheque'], 'entity' => $entity['entidad']],
                            $values
                        );

                        // Si el BCRA repite la misma clave, vale la primera aparición.
                        if (isset($seenIds[$record->id])) {
                            continue;
                        }
                        $seenIds[$record->id] = true;

                        $key = ['check_number' => $record->check_number, 'entity' => $record->entity];

                        if ($record->wasRecentlyCreated) {
                            $newRows[] = $key + [
                                'rejection_date' => $check['fechaRechazo'],
                                'amount'         => $record->amount,
                            ];
                            continue;
                        }

                        if ($record->missing_since !== null) {
                            $record->missing_since = null;
                            $record->save();
                            $reappeared[] = $key;
                            Log::info('bcra.sync.check_reappeared', $key);
                        }

                        array_push($changes, ...BcraRowChanges::apply($record, 'check', $key, $values));
                    }
                }
            }

            // Una respuesta sin cheques (404 o vacía) no prueba que hayan desaparecido: no se marca nada.
            if ($rowsSeen === 0) {
                return;
            }

            $gone = RejectedCheck::where('identifier', $cuit)
                ->whereNull('missing_since')
                ->whereNotIn('id', array_keys($seenIds))
                ->get();

            foreach ($gone as $record) {
                $record->missing_since = now();
                $record->save();
                $item = [
                    'check_number'   => $record->check_number,
                    'entity'         => $record->entity,
                    'rejection_date' => $record->rejection_date->toDateString(),
                    'amount'         => $record->amount,
                ];
                $missing[] = $item;
                Log::warning('bcra.sync.check_missing', $item);
            }
        });

        return [
            'identifier'    => $cuit,
            'causes'        => count($causales),
            'rows_seen'     => $rowsSeen,
            'rows_inserted' => count($newRows),
            'new_rows'      => $newRows,
            'changes'       => $changes,
            'missing'       => $missing,
            'reappeared'    => $reappeared,
        ];
    }

    private function fetchRejectedChecks(string $cuit): array
    {
        $data = BcraHttp::get($this->httpClient, self::BASE_URL . $cuit, [], 'cheques rechazados', allowEmpty: true);

        return $data['results']['causales'] ?? [];
    }
}
