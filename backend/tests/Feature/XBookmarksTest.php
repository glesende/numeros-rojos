<?php

namespace Tests\Feature;

use App\Exceptions\XAuthorizationLostException;
use App\Models\ScheduledJobRun;
use App\Models\XBookmark;
use App\Models\XBookmarkConnection;
use App\Services\XBookmarks\SlackPoster;
use App\Services\XBookmarks\SlackPostException;
use App\Services\XBookmarks\TokenCipher;
use App\Services\XBookmarks\XApi;
use App\Services\XBookmarks\XAuthorization;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\TestCase;

class FakeXApi implements XApi
{
    public array $pages = [];      // lista de páginas devueltas en orden
    public int $calls = 0;
    public int $refreshes = 0;
    public bool $refreshRejected = false;
    public bool $fail = false;
    public array $exchanged = [];

    public function exchangeCode(string $code, string $verifier): array
    {
        $this->exchanged = [$code, $verifier];
        return ['access_token' => 'AT-1', 'refresh_token' => 'RT-1', 'expires_in' => 7200];
    }

    public function refresh(string $refreshToken): array
    {
        $this->refreshes++;
        if ($this->refreshRejected) {
            throw new XAuthorizationLostException('X rechazó');
        }
        return ['access_token' => 'AT-' . ($this->refreshes + 1), 'refresh_token' => 'RT-' . ($this->refreshes + 1), 'expires_in' => 7200];
    }

    public function me(string $accessToken): string
    {
        return '555';
    }

    public function bookmarks(string $accessToken, string $userId, ?string $paginationToken): array
    {
        if ($this->fail) {
            throw new \App\Exceptions\XBookmarksException('X: HTTP 500 al leer los guardados');
        }
        $page = $this->pages[$this->calls++] ?? ['data' => [], 'includes' => [], 'meta' => ['result_count' => 0]];
        return $page + ['includes' => []];
    }
}

class FakeSlack implements SlackPoster
{
    public array $sent = [];
    public array $failWith = [];   // tweet text => SlackPostException a lanzar
    public ?SlackPostException $failAll = null;

    public function post(array $payload): void
    {
        if ($this->failAll) {
            throw $this->failAll;
        }
        foreach ($this->failWith as $needle => $e) {
            if (str_contains(json_encode($payload), $needle)) {
                throw $e;
            }
        }
        $this->sent[] = $payload;
    }
}

class XBookmarksTest extends TestCase
{
    private FakeXApi $x;
    private FakeSlack $slack;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'xbookmarks.client_id'     => 'cid',
            'xbookmarks.client_secret' => 'csecret',
            'xbookmarks.redirect_uri'  => 'https://example.test/cb',
            'xbookmarks.slack_webhook' => 'https://hooks.slack.test/T/B/SECRET',
            'xbookmarks.token_key'     => 'base64:' . base64_encode(str_repeat('k', 32)),
            'mail.admin_address'       => 'admin@example.test',
            'mail.default'             => 'array',
        ]);
        Mail::mailer('array')->getSymfonyTransport()->flush();
        XBookmarkConnection::query()->delete();
        XBookmark::query()->delete();
        $this->x     = new FakeXApi();
        $this->slack = new FakeSlack();
        $this->app->instance(XApi::class, $this->x);
        $this->app->instance(SlackPoster::class, $this->slack);
    }

    private function mailCount(): int
    {
        return Mail::mailer('array')->getSymfonyTransport()->messages()->count();
    }

    private function tweet(string $id, string $text = 'hola', array $extra = []): array
    {
        return ['id' => $id, 'text' => $text, 'author_id' => 'u1', 'created_at' => '2027-01-02T15:30:00.000Z'] + $extra;
    }

    private function page(array $tweets, ?string $next = null, array $includes = []): array
    {
        return [
            'data'     => $tweets,
            'includes' => $includes + ['users' => [['id' => 'u1', 'name' => 'Club Ind', 'username' => 'Independiente']]],
            'meta'     => ['result_count' => count($tweets)] + ($next ? ['next_token' => $next] : []),
        ];
    }

    private function connect(bool $baselineDone = true): XBookmarkConnection
    {
        $cipher = app(TokenCipher::class);
        $conn = XBookmarkConnection::current();
        $conn->update([
            'status' => 'active', 'x_user_id' => '555',
            'access_token' => $cipher->encrypt('AT-0'), 'refresh_token' => $cipher->encrypt('RT-0'),
            'expires_at' => now()->addHour(), 'baseline_done_at' => $baselineDone ? now() : null,
        ]);
        return $conn;
    }

    public function test_sin_credenciales_queda_inactivo_sin_fallar_ni_alertar(): void
    {
        config(['xbookmarks.client_id' => null]);

        $this->assertSame(0, Artisan::call('xbookmarks:sync'));
        $this->assertSame(0, $this->x->calls);
        $this->assertSame([], $this->slack->sent);
        $this->assertSame(0, $this->mailCount());
    }

    public function test_credenciales_sin_autorizar_tampoco_alerta(): void
    {
        $this->assertSame(0, Artisan::call('xbookmarks:sync'));
        $this->assertSame(0, $this->x->calls);
        $this->assertSame(0, $this->mailCount());
    }

    public function test_primera_corrida_marca_lo_existente_sin_enviar(): void
    {
        $this->connect(false);
        $this->x->pages = [$this->page([$this->tweet('3'), $this->tweet('2')], 'n'), $this->page([$this->tweet('1')])];

        $this->assertSame(0, Artisan::call('xbookmarks:sync'));

        $this->assertSame([], $this->slack->sent);
        $this->assertSame(3, XBookmark::where('status', 'baseline')->count());
        $this->assertNotNull(XBookmarkConnection::current()->baseline_done_at);
    }

    public function test_envia_solo_los_nuevos_una_vez_y_del_mas_viejo_al_mas_nuevo(): void
    {
        $this->connect();
        XBookmark::create(['tweet_id' => '1', 'status' => 'baseline', 'seen_at' => now()]);
        $this->x->pages = [$this->page([$this->tweet('3', 'tres'), $this->tweet('2', 'dos'), $this->tweet('1', 'uno')])];

        $this->assertSame(0, Artisan::call('xbookmarks:sync'));
        $this->assertCount(2, $this->slack->sent);
        $this->assertStringContainsString('dos', json_encode($this->slack->sent[0]));
        $this->assertStringContainsString('tres', json_encode($this->slack->sent[1]));

        // Segunda corrida con lo mismo: no reenvía
        $this->x->calls = 0;
        $this->x->pages = [$this->page([$this->tweet('3'), $this->tweet('2'), $this->tweet('1')])];
        Artisan::call('xbookmarks:sync');
        $this->assertCount(2, $this->slack->sent);
    }

    public function test_pagina_hasta_llegar_a_un_guardado_ya_visto(): void
    {
        $this->connect();
        XBookmark::create(['tweet_id' => '1', 'status' => 'sent', 'seen_at' => now()]);
        $this->x->pages = [
            $this->page([$this->tweet('5'), $this->tweet('4')], 'n1'),
            $this->page([$this->tweet('3'), $this->tweet('1')], 'n2'),
            $this->page([$this->tweet('0')]), // no debe pedirse
        ];

        Artisan::call('xbookmarks:sync');

        $this->assertSame(2, $this->x->calls);
        $this->assertCount(3, $this->slack->sent);
    }

    public function test_un_fallo_de_slack_reintenta_sin_perder_ni_duplicar(): void
    {
        $this->connect();
        $this->x->pages = [$this->page([$this->tweet('2', 'segundo'), $this->tweet('1', 'primero')])];
        $this->slack->failAll = new SlackPostException('Slack: HTTP 503', true);

        $this->assertSame(1, Artisan::call('xbookmarks:sync'));
        $this->assertSame(2, XBookmark::where('status', 'pending')->count());
        $this->assertSame([], $this->slack->sent);

        // Slack vuelve; X ya no devuelve nada nuevo (ni siquiera los guardados): igual se entregan
        $this->slack->failAll = null;
        $this->x->pages = [$this->page([])];
        $this->x->calls = 0;
        $this->assertSame(0, Artisan::call('xbookmarks:sync'));

        $this->assertCount(2, $this->slack->sent);
        $this->assertStringContainsString('primero', json_encode($this->slack->sent[0]));
        $this->assertSame(0, XBookmark::where('status', 'pending')->count());
    }

    public function test_fallo_permanente_de_un_mensaje_no_bloquea_a_los_demas_y_cae_a_texto_simple(): void
    {
        $this->connect();
        $this->x->pages = [$this->page([$this->tweet('2', 'bueno'), $this->tweet('1', 'malo')])];
        $this->slack->failWith = ['"type":"section"' => new SlackPostException('Slack: HTTP 400 invalid_blocks', false)];

        Artisan::call('xbookmarks:sync'); // intento 1: ambos fallan con blocks
        $this->assertSame(2, XBookmark::where('status', 'pending')->count());
        Artisan::call('xbookmarks:sync'); // intento 2
        $this->x->calls = 0;
        Artisan::call('xbookmarks:sync'); // intento 3: ya sin blocks

        $this->assertCount(2, $this->slack->sent);
        $this->assertArrayNotHasKey('blocks', $this->slack->sent[0]);
    }

    public function test_fallo_de_slack_avisa_por_mail_una_sola_vez_por_caida(): void
    {
        $this->connect();
        $this->x->pages = [$this->page([$this->tweet('1')])];
        $this->slack->failAll = new SlackPostException('Slack: HTTP 503', true);

        Artisan::call('xbookmarks:sync');
        $this->x->calls = 0;
        Artisan::call('xbookmarks:sync');

        $this->assertSame(1, $this->mailCount());
    }

    public function test_renueva_el_token_vencido_y_guarda_el_refresh_rotado_cifrado(): void
    {
        $conn = $this->connect();
        $conn->update(['expires_at' => now()->subMinute()]);
        $this->x->pages = [$this->page([])];

        Artisan::call('xbookmarks:sync');

        $this->assertSame(1, $this->x->refreshes);
        $conn->refresh();
        $this->assertStringNotContainsString('RT-2', (string) $conn->getRawOriginal('refresh_token'));
        $this->assertSame('RT-2', app(TokenCipher::class)->decrypt($conn->getRawOriginal('refresh_token')));
        $this->assertTrue($conn->expires_at->isFuture());
    }

    public function test_si_x_rechaza_el_refresh_queda_revocado_avisa_y_falla(): void
    {
        $conn = $this->connect();
        $conn->update(['expires_at' => now()->subMinute()]);
        $this->x->refreshRejected = true;

        $this->assertSame(1, Artisan::call('xbookmarks:sync'));
        $this->assertSame('revoked', $conn->fresh()->status);
        $this->assertSame(1, $this->mailCount());

        // Sigue fallando (para la métrica) pero no vuelve a mandar mail ni a llamar a X
        $this->assertSame(1, Artisan::call('xbookmarks:sync'));
        $this->assertSame(1, $this->mailCount());
        $this->assertSame(1, $this->x->refreshes);
    }

    public function test_un_fallo_de_lectura_de_x_falla_la_corrida_y_no_toca_lo_pendiente(): void
    {
        $this->connect();
        $this->x->fail = true;

        $this->assertSame(1, Artisan::call('xbookmarks:sync'));
        $this->assertSame('active', XBookmarkConnection::current()->status);
    }

    public function test_el_mensaje_trae_autor_texto_completo_enlace_fecha_imagenes_y_cita(): void
    {
        $this->connect();
        $long = str_repeat('a', 10) . ' <!channel> & ' . 'https://t.co/abc';
        $tweet = $this->tweet('9', 'cortado…', [
            'note_tweet'        => ['text' => $long, 'entities' => ['urls' => [['url' => 'https://t.co/abc', 'expanded_url' => 'https://example.test/nota']]]],
            'attachments'       => ['media_keys' => ['m1', 'm2']],
            'referenced_tweets' => [['type' => 'quoted', 'id' => '8']],
        ]);
        $includes = [
            'users' => [['id' => 'u1', 'name' => 'Club Ind', 'username' => 'Independiente'], ['id' => 'u2', 'name' => 'Otro', 'username' => 'otro']],
            'media' => [
                ['media_key' => 'm1', 'type' => 'photo', 'url' => 'https://pbs.example/1.jpg'],
                ['media_key' => 'm2', 'type' => 'video', 'preview_image_url' => 'https://pbs.example/2.jpg'],
            ],
            'tweets' => [['id' => '8', 'text' => 'post original', 'author_id' => 'u2']],
        ];
        $this->x->pages = [$this->page([$tweet], null, $includes)];

        Artisan::call('xbookmarks:sync');

        $json = json_encode($this->slack->sent[0], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('Club Ind', $json);
        $this->assertStringContainsString('@Independiente', $json);
        $this->assertStringContainsString('https://example.test/nota', $json);          // t.co expandido
        $this->assertStringContainsString('&lt;!channel&gt; &amp;', $json);             // sin menciones
        $this->assertStringNotContainsString('cortado', $json);                          // usa el texto completo
        $this->assertStringContainsString('https://x.com/Independiente/status/9', $json);
        $this->assertStringContainsString('02/01/2027 12:30', $json);                    // 15:30 UTC = 12:30 ART
        $this->assertStringContainsString('https://pbs.example/1.jpg', $json);
        $this->assertStringContainsString('https://pbs.example/2.jpg', $json);
        $this->assertStringContainsString('post original', $json);
        $this->assertStringContainsString('https://x.com/otro/status/8', $json);
    }

    public function test_el_flujo_de_autorizacion_usa_state_de_un_solo_uso_y_cifra_los_tokens(): void
    {
        $url = app(XAuthorization::class)->startAuthorization();
        parse_str(parse_url($url, PHP_URL_QUERY), $q);
        $this->assertSame('S256', $q['code_challenge_method']);
        $this->assertSame('bookmark.read tweet.read users.read offline.access', $q['scope']);
        $this->assertStringNotContainsString('csecret', $url);

        $this->get('/api/v1/x-bookmarks/callback?state=otro&code=c')->assertStatus(400);
        $this->assertNull(XBookmarkConnection::current()->x_user_id);

        $this->get('/api/v1/x-bookmarks/callback?state=' . $q['state'] . '&code=CODE')->assertOk();
        $conn = XBookmarkConnection::current();
        $this->assertSame('active', $conn->status);
        $this->assertSame('555', $conn->x_user_id);
        $this->assertSame('CODE', $this->x->exchanged[0]);
        $this->assertStringNotContainsString('AT-1', (string) $conn->getRawOriginal('access_token'));

        // El mismo enlace no sirve dos veces
        $this->get('/api/v1/x-bookmarks/callback?state=' . $q['state'] . '&code=CODE')->assertStatus(400);
    }

    public function test_el_state_vencido_se_rechaza(): void
    {
        $url = app(XAuthorization::class)->startAuthorization();
        parse_str(parse_url($url, PHP_URL_QUERY), $q);
        XBookmarkConnection::current()->update(['oauth_started_at' => now()->subMinutes(20)]);

        $this->get('/api/v1/x-bookmarks/callback?state=' . $q['state'] . '&code=CODE')->assertStatus(400);
    }

    public function test_authorize_sin_credenciales_no_genera_enlace(): void
    {
        config(['xbookmarks.token_key' => null]);
        $this->assertSame(1, Artisan::call('xbookmarks:authorize'));
    }

    public function test_cliente_http_real_traduce_errores_sin_filtrar_el_cuerpo_y_la_clave_se_valida(): void
    {
        Http::fake([
            '*/2/oauth2/token' => Http::response(['error' => 'invalid_grant', 'error_description' => 'TOKEN-SECRETO'], 400),
            '*/2/users/555/bookmarks*' => Http::response(['title' => 'Too Many Requests'], 429),
        ]);
        $api = new \App\Services\XBookmarks\XApiHttp();

        try {
            $api->refresh('RT');
            $this->fail('debía lanzar');
        } catch (XAuthorizationLostException $e) {
            $this->assertStringNotContainsString('TOKEN-SECRETO', $e->getMessage());
        }

        try {
            $api->bookmarks('AT', '555', null);
            $this->fail('debía lanzar');
        } catch (\App\Exceptions\XBookmarksException $e) {
            $this->assertStringContainsString('429', $e->getMessage());
            $this->assertNotInstanceOf(XAuthorizationLostException::class, $e);
        }

        config(['xbookmarks.token_key' => 'corta']);
        $this->expectException(\App\Exceptions\XBookmarksException::class);
        app(TokenCipher::class)->encrypt('x');
    }

    public function test_el_poster_de_slack_no_filtra_la_url_del_webhook(): void
    {
        Http::fake(['*' => Http::sequence()->push('invalid_payload', 400)->push('', 503)]);
        try {
            (new \App\Services\XBookmarks\SlackWebhookPoster())->post(['text' => 'x']);
            $this->fail('debía lanzar');
        } catch (SlackPostException $e) {
            $this->assertStringNotContainsString('SECRET', $e->getMessage());
            $this->assertFalse($e->transient);
        }

        try {
            (new \App\Services\XBookmarks\SlackWebhookPoster())->post(['text' => 'x']);
            $this->fail('debía lanzar');
        } catch (SlackPostException $e) {
            $this->assertTrue($e->transient);
        }
    }

    public function test_los_tokens_nunca_se_escriben_en_el_log(): void
    {
        $this->connect();
        $this->x->pages = [$this->page([$this->tweet('1')])];
        $logged = [];
        Event::listen(MessageLogged::class, function (MessageLogged $l) use (&$logged) {
            $logged[] = $l->message . json_encode($l->context);
        });

        Artisan::call('xbookmarks:sync');
        $out = Artisan::output();

        $this->assertNotEmpty($logged);
        foreach ($logged as $line) {
            $this->assertStringNotContainsString('AT-', $line);
            $this->assertStringNotContainsString('RT-', $line);
            $this->assertStringNotContainsString('SECRET', $line);
        }
        $this->assertStringNotContainsString('AT-', $out);
    }

    public function test_latido_y_metricas(): void
    {
        $this->app->make(Kernel::class)->rerouteSymfonyCommandEvents();
        $this->connect();
        $this->x->pages = [$this->page([])];

        $this->app->make(Kernel::class)->handle(new ArrayInput(['command' => 'xbookmarks:sync']), new BufferedOutput());

        $run = ScheduledJobRun::where('command', 'xbookmarks:sync')->firstOrFail();
        $this->assertSame('success', $run->status);

        Artisan::call('xbookmarks:heartbeat', ['metric' => 'failed']);
        $this->assertSame('0', trim(Artisan::output()));

        $run->update(['status' => 'failed', 'exit_code' => 1, 'finished_at' => now()->subMinutes(90)]);
        Artisan::call('xbookmarks:heartbeat', ['metric' => 'failed']);
        $this->assertSame('1', trim(Artisan::output()));
        Artisan::call('xbookmarks:heartbeat', ['metric' => 'stale-minutes']);
        $this->assertSame('90', trim(Artisan::output()));
    }

    public function test_el_scheduler_lo_programa_cada_hora(): void
    {
        Artisan::call('schedule:list');

        $this->assertMatchesRegularExpression('/^\s*5\s+\*\s+\*\s+\*\s+\*\s+.*xbookmarks:sync/m', Artisan::output());
    }
}
