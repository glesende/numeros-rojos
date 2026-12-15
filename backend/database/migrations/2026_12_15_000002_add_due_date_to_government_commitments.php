<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fecha límite concreta de un compromiso (además del plazo en texto libre), para
 * poder marcar vencidos y calcular el retraso entre la fecha límite y la fecha en
 * que se cumplió (status_date).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('government_commitments', function (Blueprint $table) {
            $table->date('due_date')->nullable()->after('deadline');
        });
    }

    public function down(): void
    {
        Schema::table('government_commitments', function (Blueprint $table) {
            $table->dropColumn('due_date');
        });
    }
};
