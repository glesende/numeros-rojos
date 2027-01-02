<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Solo tablas nuevas (expand): las dos versiones que conviven en un blue/green las ignoran.
return new class extends Migration
{
    public function up(): void
    {
        // Una sola fila: la cuenta de X del CEO. Los tokens y el verifier PKCE van cifrados.
        Schema::create('x_bookmark_connections', function (Blueprint $table) {
            $table->id();
            $table->string('status', 20)->default('pending_auth'); // pending_auth | active | revoked
            $table->string('x_user_id', 30)->nullable();
            $table->text('access_token')->nullable();
            $table->text('refresh_token')->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->string('oauth_state', 64)->nullable();
            $table->text('code_verifier')->nullable();
            $table->dateTime('oauth_started_at')->nullable();
            $table->dateTime('baseline_done_at')->nullable();
            $table->dateTime('alert_sent_at')->nullable(); // un aviso por caída; se limpia con la primera corrida buena
            $table->timestamps();
        });

        // Un registro por guardado visto. `pending` conserva el mensaje ya armado para reintentar sin volver a X.
        Schema::create('x_bookmarks', function (Blueprint $table) {
            $table->id();
            $table->string('tweet_id', 30)->unique();
            $table->string('status', 10); // baseline | pending | sent
            $table->json('payload')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->string('last_error', 255)->nullable();
            $table->dateTime('seen_at');
            $table->dateTime('sent_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('x_bookmarks');
        Schema::dropIfExists('x_bookmark_connections');
    }
};
