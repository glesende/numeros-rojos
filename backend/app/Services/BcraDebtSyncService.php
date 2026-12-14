<?php

namespace App\Services;

use App\Models\BankDebt;
use App\Models\Setting;
use App\Support\BcraHttp;
use App\Support\BcraRowChanges;
use GuzzleHttp\Client;
use Illuminate\Support\Facades\DB;

class BcraDebtSyncService
{
    private const BASE_URL = 'https://api.bcra.gob.ar/CentralDeDeudores/v1.0/Deudas/Historicas/';

    private Client $httpClient;

    public function __construct(?Client $httpClient = null)
    {
        $this->httpClient = $httpClient ?? new Client(['timeout' => 60]);
    }

    /**
     * Fetches the historical debt report for the configured CUIT and inserts
     * the rows (identifier + period + entity) not stored yet and updates the stored ones with what
     * the BCRA reports today (it rectifies amounts and situation).
     *
     * Returns null when there is no CUIT configured — nothing to do.
     *
     * @return array{identifier: string, periods: int, rows_seen: int, rows_inserted: int, new_rows: list<array>, changes: list<array>}|null
     */
    public function run(): ?array
    {
        $cuit = Setting::get('bcra_cuit');
        if (empty($cuit)) {
            return null;
        }

        $periods      = $this->fetchDebts($cuit);
        $rowsSeen     = 0;
        $newRows      = [];
        $changes      = [];

        // Todo o nada: si falla a mitad, la próxima corrida vuelve a ver (y avisar) las filas como nuevas.
        DB::transaction(function () use ($periods, $cuit, &$rowsSeen, &$newRows, &$changes) {
            foreach ($periods as $period) {
                foreach ($period['entidades'] ?? [] as $entity) {
                    $rowsSeen++;

                    $values = [
                        'amount'           => $entity['monto'] ?? 0,
                        'situation'        => $entity['situacion'] ?? 0,
                        'under_review'     => $entity['enRevision'] ?? false,
                        'legal_proceeding' => $entity['procesoJud'] ?? false,
                    ];

                    $debt = BankDebt::firstOrCreate(
                        ['identifier' => $cuit, 'period' => $period['periodo'], 'entity' => $entity['entidad']],
                        $values
                    );

                    if ($debt->wasRecentlyCreated) {
                        $newRows[] = $debt->only(['period', 'entity', 'amount', 'situation']);
                    } else {
                        array_push($changes, ...BcraRowChanges::apply(
                            $debt,
                            'debt',
                            ['period' => $debt->period, 'entity' => $debt->entity],
                            $values
                        ));
                    }
                }
            }
        });

        $report = [
            'identifier'    => $cuit,
            'periods'       => count($periods),
            'rows_seen'     => $rowsSeen,
            'rows_inserted' => count($newRows),
            'new_rows'      => $newRows,
            'changes'       => $changes,
        ];

        return $report;
    }

    private function fetchDebts(string $cuit): array
    {
        $data = BcraHttp::get($this->httpClient, self::BASE_URL . $cuit, [], 'deudas', allowEmpty: true);

        return $data['results']['periodos'] ?? [];
    }
}
