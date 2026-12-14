<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Expand-only: la versión anterior ignora la columna.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rejected_checks', function (Blueprint $table) {
            // Momento en que el BCRA dejó de informar el cheque. Null = figura en la última consulta.
            $table->timestamp('missing_since')->nullable()->after('legal_proceeding');
            $table->index('missing_since');
        });
    }

    public function down(): void
    {
        Schema::table('rejected_checks', function (Blueprint $table) {
            $table->dropIndex(['missing_since']);
            $table->dropColumn('missing_since');
        });
    }
};
