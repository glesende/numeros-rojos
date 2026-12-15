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
}
