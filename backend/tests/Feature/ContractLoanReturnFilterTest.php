<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Filtro `loan_return` de /contracts: jugadores que vuelven de préstamo en la ventana pedida. */
class ContractLoanReturnFilterTest extends TestCase
{
    use DatabaseTransactions;

    private function contract(string $name, ?string $loanUntil): void
    {
        DB::table('contracts')->insert([
            'full_name'            => $name,
            'expiration_date'      => now()->addYears(3)->toDateString(),
            'club_pass_percentage' => 100,
            'loan'                 => $loanUntil === null ? null : json_encode(['club' => 'Club X', 'until' => $loanUntil]),
            'created_at'           => now(),
            'updated_at'           => now(),
        ]);
    }

    private function names(string $query): array
    {
        $response = $this->getJson('/api/v1/contracts?per_page=100&' . $query)->assertOk();
        return collect($response->json('data'))->pluck('full_name')->sort()->values()->all();
    }

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('contracts')->delete();
        $this->contract('Sin préstamo', null);
        $this->contract('Vuelve en 2 meses', now()->addMonths(2)->toDateString());
        $this->contract('Vuelve en 9 meses', now()->addMonths(9)->toDateString());
        $this->contract('Volvió hace 1 mes', now()->subMonth()->toDateString());
    }

    public function test_seis_meses_solo_incluye_los_que_vuelven_en_la_ventana(): void
    {
        $this->assertSame(['Vuelve en 2 meses'], $this->names('loan_return=6m'));
    }

    public function test_doce_meses_amplia_la_ventana(): void
    {
        $this->assertSame(['Vuelve en 2 meses', 'Vuelve en 9 meses'], $this->names('loan_return=12m'));
    }

    public function test_los_totales_respetan_el_filtro(): void
    {
        $totals = $this->getJson('/api/v1/contracts?loan_return=6m')->assertOk()->json('totals');
        $this->assertSame(1, $totals['total_contratos']);
        $this->assertSame(1, $totals['jugadores_prestamo']);
    }

    public function test_valor_desconocido_no_filtra(): void
    {
        $this->assertCount(4, $this->names('loan_return=xyz'));
    }
}
