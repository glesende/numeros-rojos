<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sección "Gobierno": las promesas de campaña de la gestión que ganó las
 * elecciones, unificadas por fuente, con sus compromisos/objetivos verificables
 * y el seguimiento de su cumplimiento.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('government_proposals', function (Blueprint $table) {
            $table->id();
            $table->string('area', 100);
            $table->string('title');
            // Motivo por el que la promesa no tiene compromisos verificables ("sarasa").
            $table->text('no_commitments_reason')->nullable();
            // [{type, title, speaker, role, quote, note, outlet, date, url, url_label, archive_url, ref_url, image}]
            $table->json('sources')->nullable();
            $table->unsignedInteger('order')->default(0);
            $table->timestamps();

            $table->index(['area', 'order']);
        });

        Schema::create('government_commitments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('government_proposal_id')->constrained('government_proposals')->cascadeOnDelete();
            $table->enum('kind', ['commitment', 'goal'])->default('commitment');
            $table->text('description');
            $table->decimal('metric_value', 15, 2)->nullable();
            $table->string('metric_unit')->nullable();
            $table->string('deadline')->nullable();
            $table->enum('status', ['pending', 'fulfilled', 'unfulfilled'])->default('pending');
            $table->date('status_date')->nullable();
            $table->text('status_note')->nullable();
            // [{url, label}]
            $table->json('evidence_links')->nullable();
            $table->unsignedInteger('order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('government_commitments');
        Schema::dropIfExists('government_proposals');
    }
};
