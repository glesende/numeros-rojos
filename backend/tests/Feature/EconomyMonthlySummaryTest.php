<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** /economy/monthly-summary: en los meses que vienen solo cuenta lo pendiente; el pasado muestra todo. */
class EconomyMonthlySummaryTest extends TestCase
{
    use DatabaseTransactions;

    private function record(string $date, float $amount, ?string $carriedOut = null): void
    {
        DB::table('economy_records')->insert([
            'description'      => 'Registro de prueba',
            'type'             => 'cobro',
            'amount'           => $amount,
            'currency'         => 'USD',
            'record_date'      => $date,
            'carried_out_date' => $carriedOut,
            'created_at'       => now(),
            'updated_at'       => now(),
        ]);
    }

    private function month(string $date): array
    {
        $key = substr($date, 0, 7);
        $months = $this->getJson('/api/v1/economy/monthly-summary')->assertOk()->json('data');
        return collect($months)->firstWhere('month', $key);
    }

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('economy_records')->delete();
    }

    public function test_un_cobro_futuro_ya_realizado_no_cuenta_como_compromiso(): void
    {
        $future = now()->addMonths(3)->startOfMonth()->addDays(10)->toDateString();
        $this->record($future, 100);
        $this->record($future, 900, now()->subDay()->toDateString()); // cuota adelantada

        $this->assertEquals(100, $this->month($future)['ingresos_usd']);
    }

    public function test_en_meses_pasados_se_cuenta_lo_realizado_y_lo_pendiente(): void
    {
        $past = now()->subMonths(3)->startOfMonth()->addDays(10)->toDateString();
        $this->record($past, 50, $past);
        $this->record($past, 20);

        $this->assertEquals(70, $this->month($past)['ingresos_usd']);
    }

    public function test_el_listado_de_proximos_excluye_lo_realizado(): void
    {
        $future = now()->addMonth()->toDateString();
        $this->record($future, 100);
        $this->record($future, 900, now()->toDateString());

        $response = $this->getJson('/api/v1/economy?carried_out=0&date_from=' . now()->toDateString())->assertOk();
        $this->assertSame(['100.00'], collect($response->json('data'))->pluck('amount')->all());
    }
}
