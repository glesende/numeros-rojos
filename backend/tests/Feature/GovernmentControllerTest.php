<?php

namespace Tests\Feature;

use App\Models\GovernmentCommitment;
use App\Models\GovernmentProposal;
use App\Models\Setting;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class GovernmentControllerTest extends TestCase
{
    private function crearPromesa(): GovernmentCommitment
    {
        $p = GovernmentProposal::create([
            'area' => 'Economía', 'title' => 'Sin préstamos de dirigentes', 'order' => 1,
            'sources' => [['type' => 'web', 'speaker' => 'Lista Roja', 'url' => 'https://example.com']],
        ]);
        GovernmentProposal::create(['area' => 'Economía', 'title' => 'Sentido común', 'order' => 2, 'no_commitments_reason' => 'Declaración de principios.']);

        return GovernmentCommitment::create([
            'government_proposal_id' => $p->id, 'kind' => 'commitment',
            'description' => 'No tomar préstamos de dirigentes del club.', 'order' => 1,
        ]);
    }

    #[Test]
    public function el_indice_publico_da_404_con_la_seccion_deshabilitada_por_defecto(): void
    {
        $this->crearPromesa();
        $this->getJson('/api/v1/government')->assertStatus(404);
        $this->getJson('/api/v1/settings/sections')->assertOk()->assertJsonPath('data.section_gobierno_enabled', false);
    }

    #[Test]
    public function el_indice_publico_lista_promesas_compromisos_y_fuentes(): void
    {
        Setting::set('section_gobierno_enabled', '1');
        $this->crearPromesa();

        $this->getJson('/api/v1/government')->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.sources.0.speaker', 'Lista Roja')
            ->assertJsonPath('data.0.commitments.0.status', 'pending')
            ->assertJsonPath('data.0.commitments.0.evidence_links', [])
            ->assertJsonPath('data.1.commitments', [])
            ->assertJsonPath('data.1.no_commitments_reason', 'Declaración de principios.');
    }

    #[Test]
    public function el_admin_requiere_autenticacion(): void
    {
        $c = $this->crearPromesa();
        $this->getJson('/api/v1/admin/government')->assertStatus(401);
        $this->putJson("/api/v1/admin/government/commitments/{$c->id}", ['status' => 'fulfilled'])->assertStatus(401);
    }

    #[Test]
    public function el_admin_actualiza_el_estado_con_fecha_comentario_y_evidencia(): void
    {
        $c = $this->crearPromesa();
        $h = $this->adminHeaders();

        // el admin ve las promesas aunque la sección esté apagada
        $this->getJson('/api/v1/admin/government', $h)->assertOk()->assertJsonCount(2, 'data');

        $this->putJson("/api/v1/admin/government/commitments/{$c->id}", [
            'status' => 'unfulfilled', 'status_date' => '2027-03-31', 'status_note' => 'El balance muestra un préstamo.',
            'evidence_links' => [['url' => 'https://numerosrojos.net/balances/9', 'label' => '  ']],
        ], $h)->assertOk()
            ->assertJsonPath('data.status', 'unfulfilled')
            ->assertJsonPath('data.status_date', '2027-03-31')
            ->assertJsonPath('data.evidence_links.0.url', 'https://numerosrojos.net/balances/9')
            ->assertJsonPath('data.evidence_links.0.label', null);

        $this->assertSame('El balance muestra un préstamo.', $c->fresh()->status_note);
    }

    #[Test]
    public function validaciones_del_estado(): void
    {
        $c = $this->crearPromesa();
        $h = $this->adminHeaders();

        $this->putJson("/api/v1/admin/government/commitments/{$c->id}", ['status' => 'done'], $h)->assertStatus(422);
        $this->putJson("/api/v1/admin/government/commitments/{$c->id}", ['evidence_links' => [['url' => 'no-es-url']]], $h)->assertStatus(422);
        $this->putJson('/api/v1/admin/government/commitments/999999', ['status' => 'fulfilled'], $h)->assertStatus(404);
    }

    #[Test]
    public function el_sitemap_incluye_gobierno_solo_con_la_seccion_habilitada(): void
    {
        $this->assertStringNotContainsString('/gobierno', $this->get('/api/sitemap.xml')->getContent());
        Setting::set('section_gobierno_enabled', '1');
        $this->assertStringContainsString('/gobierno', $this->get('/api/sitemap.xml')->getContent());
    }

    #[Test]
    public function abm_completo_de_promesas_fuentes_y_compromisos(): void
    {
        $h = $this->adminHeaders();

        $pid = $this->postJson('/api/v1/admin/government/proposals', [
            'area' => 'Estadio', 'title' => '  Techar el estadio  ',
            'sources' => [[
                'type' => 'interview', 'speaker' => 'Luciano Nakis', 'quote' => 'Vamos a techar', 'date' => '2026-10-11',
                'url' => 'https://www.youtube.com/watch?v=x', 'outlet' => '', 'comment' => false, 'otro' => 'se descarta',
            ]],
        ], $h)->assertStatus(201)
            ->assertJsonPath('data.title', 'Techar el estadio')
            ->assertJsonPath('data.sources.0.speaker', 'Luciano Nakis')
            ->json('data.id');
        $this->assertEquals(
            ['type' => 'interview', 'speaker' => 'Luciano Nakis', 'quote' => 'Vamos a techar', 'date' => '2026-10-11', 'url' => 'https://www.youtube.com/watch?v=x'],
            GovernmentProposal::find($pid)->sources[0],
        );

        $cid = $this->postJson("/api/v1/admin/government/proposals/{$pid}/commitments", [
            'kind' => 'goal', 'description' => 'Techar las tribunas', 'metric_value' => 55000, 'metric_unit' => 'espectadores',
            'deadline' => 'Fin del mandato', 'due_date' => '2030-12-14',
        ], $h)->assertStatus(201)
            ->assertJsonPath('data.due_date', '2030-12-14')
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.order', 1)
            ->json('data.id');

        $this->putJson("/api/v1/admin/government/proposals/{$pid}", ['title' => 'Techo', 'no_commitments_reason' => '', 'order' => 7], $h)
            ->assertOk()->assertJsonPath('data.title', 'Techo')->assertJsonPath('data.no_commitments_reason', null)->assertJsonPath('data.order', 7)
            ->assertJsonPath('data.commitments.0.id', $cid);
        $this->putJson("/api/v1/admin/government/commitments/{$cid}", ['kind' => 'commitment', 'due_date' => null, 'order' => 3], $h)
            ->assertOk()->assertJsonPath('data.kind', 'commitment')->assertJsonPath('data.due_date', null)->assertJsonPath('data.order', 3);

        $this->deleteJson("/api/v1/admin/government/commitments/{$cid}", [], $h)->assertOk();
        $this->assertNull(GovernmentCommitment::find($cid));
        $this->postJson("/api/v1/admin/government/proposals/{$pid}/commitments", ['kind' => 'commitment', 'description' => 'Otro'], $h)->assertStatus(201);
        $this->deleteJson("/api/v1/admin/government/proposals/{$pid}", [], $h)->assertOk();
        $this->assertNull(GovernmentProposal::find($pid));
        $this->assertSame(0, GovernmentCommitment::where('government_proposal_id', $pid)->count());
    }

    #[Test]
    public function cumplido_o_incumplido_exige_fecha_y_volver_a_pendiente_la_limpia(): void
    {
        $c = $this->crearPromesa();
        $h = $this->adminHeaders();
        $url = "/api/v1/admin/government/commitments/{$c->id}";

        $this->putJson($url, ['status' => 'fulfilled'], $h)->assertStatus(422)->assertJsonValidationErrors('status_date', 'details');
        $this->putJson($url, ['status' => 'fulfilled', 'status_date' => '2027-01-10'], $h)->assertOk();
        // cambiar solo el comentario conserva la fecha ya cargada
        $this->putJson($url, ['status_note' => 'Confirmado en el balance'], $h)->assertOk()->assertJsonPath('data.status_date', '2027-01-10');
        $this->putJson($url, ['status_date' => null], $h)->assertStatus(422);
        $this->putJson($url, ['status' => 'pending'], $h)->assertOk()->assertJsonPath('data.status_date', null);
    }

    #[Test]
    public function validaciones_del_abm(): void
    {
        $h = $this->adminHeaders();
        $this->postJson('/api/v1/admin/government/proposals', ['area' => 'X'], $h)->assertStatus(422)->assertJsonValidationErrors('title', 'details');
        $this->postJson('/api/v1/admin/government/proposals', ['area' => 'X', 'title' => 'Y', 'sources' => [['type' => 'tweet']]], $h)
            ->assertStatus(422)->assertJsonValidationErrors('sources.0.type', 'details');
        $this->postJson('/api/v1/admin/government/proposals', ['area' => 'X', 'title' => 'Y', 'sources' => [['type' => 'web', 'image' => 'javascript:alert(1)']]], $h)
            ->assertStatus(422)->assertJsonValidationErrors('sources.0.image', 'details');
        $pid = $this->postJson('/api/v1/admin/government/proposals', ['area' => 'X', 'title' => 'Y'], $h)->assertStatus(201)->json('data.id');
        $this->postJson("/api/v1/admin/government/proposals/{$pid}/commitments", ['kind' => 'meta', 'description' => 'Z'], $h)->assertStatus(422);
        $this->postJson("/api/v1/admin/government/proposals/{$pid}/commitments", ['kind' => 'goal', 'description' => 'Z', 'due_date' => '14/12/2030'], $h)->assertStatus(422);
        $this->postJson('/api/v1/admin/government/proposals/999999/commitments', ['kind' => 'goal', 'description' => 'Z'], $h)->assertStatus(404);
        $this->postJson('/api/v1/admin/government/proposals', ['area' => 'X', 'title' => 'Y'])->assertStatus(401);
    }
}
