<?php

namespace App\Services;

use App\Models\BankDebt;
use App\Models\Setting;
use App\Support\BcraHttp;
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
     * whatever rows (identifier + period + entity) are not already stored.
     *
     * Returns null when there is no CUIT configured — nothing to do.
     *
     * @return array{identifier: string, periods: int, rows_seen: int, rows_inserted: int, new_rows: list<array>}|null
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

        // Todo o nada: si falla a mitad, la próxima corrida vuelve a ver (y avisar) las filas como nuevas.
        DB::transaction(function () use ($periods, $cuit, &$rowsSeen, &$newRows) {
            foreach ($periods as $period) {
                foreach ($period['entidades'] ?? [] as $entity) {
                    $rowsSeen++;

                    $debt = BankDebt::firstOrCreate(
                        [
                            'identifier' => $cuit,
                            'period'     => $period['periodo'],
                            'entity'     => $entity['entidad'],
                        ],
                        [
                            'amount'           => $entity['monto'] ?? 0,
                            'situation'        => $entity['situacion'] ?? 0,
                            'under_review'     => $entity['enRevision'] ?? false,
                            'legal_proceeding' => $entity['procesoJud'] ?? false,
                        ]
                    );

                    if ($debt->wasRecentlyCreated) {
                        $newRows[] = $debt->only(['period', 'entity', 'amount', 'situation']);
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
        ];

        return $report;
    }

    private function fetchDebts(string $cuit): array
    {
        $data = BcraHttp::get($this->httpClient, self::BASE_URL . $cuit, [], 'deudas', allowEmpty: true);

        return $data['results']['periodos'] ?? [];
    }
}
