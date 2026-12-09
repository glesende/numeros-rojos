<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** "Últimas novedades" de la landing: solo altas y bajas de los últimos 7 meses. */
class ContractRecentMovesTest extends TestCase
{
    use DatabaseTransactions;

    private function contract(string $name, array $dates): void
    {
        DB::table('contracts')->insert(array_merge([
            'full_name'            => $name,
            'expiration_date'      => now()->addYears(2)->toDateString(),
            'club_pass_percentage' => 100,
            'created_at'           => now(),
            'updated_at'           => now(),
        ], $dates));
    }

    public function test_solo_incluye_movimientos_de_los_ultimos_siete_meses(): void
    {
        DB::table('contracts')->delete();
        $this->contract('Firmó hace 6 meses', ['signing_date' => now()->subMonths(6)->toDateString()]);
        $this->contract('Firmó hace 8 meses', ['signing_date' => now()->subMonths(8)->toDateString()]);
        $this->contract('Cedido hace 6 meses', ['signing_date' => now()->subYears(2)->toDateString(), 'loan_date' => now()->subMonths(6)->toDateString()]);
        $this->contract('Cedido hace 8 meses', ['signing_date' => now()->subYears(2)->toDateString(), 'loan_date' => now()->subMonths(8)->toDateString()]);

        $data = $this->getJson('/api/v1/contracts/recent-moves')->assertOk()->json('data');

        $this->assertSame(['Firmó hace 6 meses'], array_column($data['altas'], 'full_name'));
        $this->assertSame(['Cedido hace 6 meses'], array_column($data['bajas'], 'full_name'));
    }
}
