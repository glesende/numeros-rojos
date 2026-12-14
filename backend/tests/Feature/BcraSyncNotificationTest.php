<?php

namespace Tests\Feature;

use App\Models\BankDebt;
use App\Models\RejectedCheck;
use App\Models\ScheduledJobRun;
use App\Models\Setting;
use App\Models\UsdQuote;
use App\Services\BcraCheckSyncService;
use App\Services\BcraDebtSyncService;
use App\Services\BcraQuoteSyncService;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\TestCase;

class BcraSyncNotificationTest extends TestCase
{
    private const SERVICES = [
        'bcra:sync-debts'  => BcraDebtSyncService::class,
        'bcra:sync-checks' => BcraCheckSyncService::class,
        'bcra:sync-quotes' => BcraQuoteSyncService::class,
    ];

    /** @var list<MessageLogged> */
    private array $logs = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->make(Kernel::class)->rerouteSymfonyCommandEvents();
        config(['mail.default' => 'array', 'mail.admin_address' => 'admin@example.com']);
        Event::listen(MessageLogged::class, function (MessageLogged $log) {
            $this->logs[] = $log;
        });
        Setting::updateOrCreate(['key' => 'bcra_cuit'], ['value' => '30000000007']);
    }

    /** Hace que el servicio del comando reciba estas respuestas (o excepciones) del BCRA. */
    private function bcraResponds(string $command, mixed ...$responses): void
    {
        $class  = self::SERVICES[$command];
        $client = new Client(['handler' => HandlerStack::create(new MockHandler($responses))]);
        $this->app->bind($class, fn () => new $class($client));
    }

    private function bcraJson(array $body, int $status = 200): Response
    {
        return new Response($status, [], json_encode($body));
    }

    private function withData(string $command): Response
    {
        return $this->bcraJson(['results' => match ($command) {
            'bcra:sync-debts'  => ['periodos' => [['periodo' => '202610', 'entidades' => [
                ['entidad' => 'BANCO DE PRUEBA', 'monto' => 10.5, 'situacion' => 1],
            ]]]],
            'bcra:sync-checks' => ['causales' => [['causal' => 'SIN FONDOS', 'entidades' => [
                ['entidad' => 7, 'detalle' => [['nroCheque' => 123, 'fechaRechazo' => '2026-12-01', 'monto' => 99]]],
            ]]]],
            'bcra:sync-quotes' => [['fecha' => now()->toDateString(), 'detalle' => [['tipoCotizacion' => 1500]]]],
        }]);
    }

    /** @return array{0:int,1:string} código de salida y consola, igual que `php artisan` / schedule:run */
    private function runLikeCli(string $command): array
    {
        $output = new BufferedOutput();
        $code   = $this->app->make(Kernel::class)->handle(new ArrayInput(['command' => $command]), $output);

        return [$code, $output->fetch()];
    }

    /** @return list<array{subject:string,body:string,to:string}> */
    private function sentMails(): array
    {
        return Mail::mailer('array')->getSymfonyTransport()->messages()->map(fn ($sent) => [
            'subject' => $sent->getOriginalMessage()->getSubject(),
            'body'    => $sent->getOriginalMessage()->getTextBody(),
            'to'      => $sent->getOriginalMessage()->getTo()[0]->getAddress(),
        ])->all();
    }

    private function logged(string $message): array
    {
        return array_values(array_map(
            fn (MessageLogged $log) => $log->context,
            array_filter($this->logs, fn (MessageLogged $log) => $log->message === $message)
        ));
    }

    private function assertRun(string $command, string $status): void
    {
        $run = ScheduledJobRun::where('command', $command)->latest('id')->firstOrFail();
        $this->assertSame($status, $run->status);
    }

    public static function newsCommands(): array
    {
        return [['bcra:sync-debts'], ['bcra:sync-checks']];
    }

    public static function allCommands(): array
    {
        return [['bcra:sync-debts'], ['bcra:sync-checks'], ['bcra:sync-quotes']];
    }

    #[DataProvider('newsCommands')]
    public function test_con_novedades_manda_un_mail_y_sin_novedades_ninguno(string $command): void
    {
        $this->bcraResponds($command, $this->withData($command));
        [$code, $console] = $this->runLikeCli($command);

        $this->assertSame(0, $code);
        $this->assertCount(1, $this->sentMails());
        $this->assertSame('admin@example.com', $this->sentMails()[0]['to']);
        $this->assertStringContainsString('Se ha enviado el reporte por email', $console);

        Mail::mailer('array')->getSymfonyTransport()->flush();
        $this->logs = [];
        $this->bcraResponds($command, $this->withData($command));
        [$code, $console] = $this->runLikeCli($command);

        $this->assertSame(0, $code);
        $this->assertSame([], $this->sentMails());
        $this->assertStringNotContainsString('Se ha enviado', $console);
        $this->assertSame([['command' => $command, 'sent' => false, 'why' => 'sin novedades']], $this->logged('bcra.sync.mail'));
        $this->assertRun($command, 'success');
    }

    #[DataProvider('newsCommands')]
    public function test_cuit_sin_datos_en_el_bcra_no_es_fallo(string $command): void
    {
        $this->bcraResponds($command, $this->bcraJson(['status' => 404, 'errorMessages' => ['No se encontró datos']], 404));

        $this->assertSame(0, $this->runLikeCli($command)[0]);
        $this->assertSame([], $this->sentMails());
    }

    public function test_cotizacion_nueva_no_manda_mail(): void
    {
        UsdQuote::query()->delete();
        UsdQuote::create(['quote_date' => now()->subDays(3)->toDateString(), 'rate' => 1000]);
        $this->bcraResponds('bcra:sync-quotes', $this->withData('bcra:sync-quotes'));

        $this->assertSame(0, $this->runLikeCli('bcra:sync-quotes')[0]);
        $this->assertSame([], $this->sentMails());
        $this->assertSame(2, UsdQuote::count());
    }

    #[DataProvider('allCommands')]
    public function test_error_del_bcra_manda_mail_de_fallo(string $command): void
    {
        UsdQuote::query()->delete();
        $this->bcraResponds($command, $this->bcraJson(['errorMessages' => ['Servicio caído']], 500));

        [$code] = $this->runLikeCli($command);

        $this->assertSame(1, $code);
        $this->assertRun($command, 'failed');
        $mails = $this->sentMails();
        $this->assertCount(1, $mails);
        $this->assertStringContainsString($command, $mails[0]['subject']);
        $this->assertStringContainsString('HTTP 500 (Servicio caído)', $mails[0]['body']);
        $this->assertStringContainsString('-03', $mails[0]['body']);
    }

    #[DataProvider('allCommands')]
    public function test_respuesta_ilegible_o_sin_conexion_es_fallo(string $command): void
    {
        UsdQuote::query()->delete();
        $this->bcraResponds($command, new Response(200, [], '<html>mantenimiento</html>'));
        $this->assertSame(1, $this->runLikeCli($command)[0]);

        $this->bcraResponds($command, new ConnectException('secreto', new Request('GET', 'x'), null, ['errno' => 28]));
        $this->assertSame(1, $this->runLikeCli($command)[0]);

        $mails = $this->sentMails();
        $this->assertCount(2, $mails);
        $this->assertStringContainsString('formato inesperado', $mails[0]['body']);
        $this->assertStringContainsString('cURL error 28', $mails[1]['body']);
        $this->assertStringNotContainsString('secreto', $mails[1]['body']);
    }

    #[DataProvider('allCommands')]
    public function test_cualquier_excepcion_avisa_sin_filtrar_el_mensaje(string $command): void
    {
        $class = self::SERVICES[$command];
        $this->app->bind($class, fn () => throw new \PDOException('Access denied for user app password=hunter2'));

        $this->assertSame(1, $this->runLikeCli($command)[0]);

        $mails = $this->sentMails();
        $this->assertCount(1, $mails);
        $this->assertStringContainsString('Error de base de datos', $mails[0]['body']);
        $this->assertStringNotContainsString('hunter2', $mails[0]['body']);
        $this->assertRun($command, 'failed');
    }

    #[DataProvider('newsCommands')]
    public function test_si_no_sale_el_mail_de_novedades_la_corrida_falla_y_las_filas_quedan_en_el_log(string $command): void
    {
        config(['mail.admin_address' => null]);
        $this->bcraResponds($command, $this->withData($command));

        [$code, $console] = $this->runLikeCli($command);

        $this->assertSame(1, $code);
        $this->assertRun($command, 'failed');
        $this->assertStringNotContainsString('Se ha enviado', $console);
        $context = $this->logged('bcra.sync.news_not_sent')[0];
        $this->assertSame(1, $context['count']);
        $this->assertStringContainsString($command === 'bcra:sync-debts' ? 'BANCO DE PRUEBA' : '123', json_encode($context['rows']));
    }

    public function test_fallo_a_mitad_de_la_carga_no_deja_filas_a_medias(): void
    {
        $body = ['results' => ['periodos' => [['periodo' => '202610', 'entidades' => [
            ['entidad' => 'BANCO UNO', 'monto' => 1, 'situacion' => 1],
            ['monto' => 2],
        ]]]]];
        $this->bcraResponds('bcra:sync-debts', $this->bcraJson($body));

        $this->assertSame(1, $this->runLikeCli('bcra:sync-debts')[0]);
        $this->assertSame(0, BankDebt::where('identifier', '30000000007')->count());
        $this->assertSame(0, RejectedCheck::where('identifier', '30000000007')->count());
    }

    public function test_las_tres_sincronizaciones_corren_a_diario(): void
    {
        $this->app->make(Kernel::class)->all(); // arranca la consola, que es cuando se carga el schedule
        $events = collect($this->app->make(Schedule::class)->events());

        foreach (['bcra:sync-debts' => '0 3 * * *', 'bcra:sync-checks' => '10 3 * * *', 'bcra:sync-quotes' => '0 4 * * *'] as $command => $cron) {
            $event = $events->first(fn ($e) => str_contains((string) $e->command, $command));
            $this->assertNotNull($event, $command);
            $this->assertSame($cron, $event->expression, $command);
        }
        $this->assertSame('America/Argentina/Buenos_Aires', config('app.timezone'));
    }

    private function checksBody(array $details, string $cause = 'SIN FONDOS'): Response
    {
        return $this->bcraJson(['results' => ['causales' => [['causal' => $cause, 'entidades' => [
            ['entidad' => 7, 'detalle' => $details],
        ]]]]]);
    }

    private function check(int $number, array $extra = []): array
    {
        return $extra + ['nroCheque' => $number, 'fechaRechazo' => '2026-09-01', 'monto' => 1000];
    }

    public function test_pago_posterior_actualiza_la_fila_sin_contarla_como_nueva_y_avisa_el_cambio(): void
    {
        $this->bcraResponds('bcra:sync-checks', $this->checksBody([$this->check(1), $this->check(2)]));
        $this->runLikeCli('bcra:sync-checks');
        Mail::mailer('array')->getSymfonyTransport()->flush();
        $this->logs = [];

        $this->bcraResponds('bcra:sync-checks', $this->checksBody([$this->check(1, ['fechaPago' => '2026-09-17']), $this->check(2)]));
        [$code, $console] = $this->runLikeCli('bcra:sync-checks');

        $this->assertSame(0, $code);
        $this->assertSame(2, RejectedCheck::count());
        $this->assertSame('2026-09-17', RejectedCheck::where('check_number', 1)->first()->payment_date->toDateString());
        $this->assertStringContainsString('Cheques nuevos: 0', $console);

        $change = $this->logged('bcra.sync.row_changed')[0];
        $this->assertSame(['check', 1, 'payment_date', null], [$change['kind'], $change['check_number'], $change['field'], $change['old']]);
        $this->assertStringContainsString('2026-09-17', (string) $change['new']);

        $mails = $this->sentMails();
        $this->assertCount(1, $mails);
        $this->assertStringContainsString('payment_date vacío → 2026-09-17', $mails[0]['body']);
        $this->assertStringContainsString('Cheques nuevos      : 0', $mails[0]['body']);

        // Sin más cambios, la siguiente corrida no avisa.
        Mail::mailer('array')->getSymfonyTransport()->flush();
        $this->bcraResponds('bcra:sync-checks', $this->checksBody([$this->check(1, ['fechaPago' => '2026-09-17']), $this->check(2)]));
        $this->runLikeCli('bcra:sync-checks');
        $this->assertSame([], $this->sentMails());
    }

    public function test_cheque_que_el_bcra_deja_de_informar_se_marca_y_no_se_publica_ni_suma(): void
    {
        $this->bcraResponds('bcra:sync-checks', $this->checksBody([$this->check(1), $this->check(2, ['monto' => 500])]));
        $this->runLikeCli('bcra:sync-checks');
        $this->getJson('/api/v1/bcra/checks')->assertJsonPath('count', 2)->assertJsonPath('total_ars', 1500);
        Mail::mailer('array')->getSymfonyTransport()->flush();

        $this->bcraResponds('bcra:sync-checks', $this->checksBody([$this->check(1)]));
        $this->assertSame(0, $this->runLikeCli('bcra:sync-checks')[0]);

        $gone = RejectedCheck::where('check_number', 2)->first();
        $this->assertNotNull($gone, 'no se borra');
        $this->assertNotNull($gone->missing_since);
        $this->assertNotEmpty($this->logged('bcra.sync.check_missing'));
        $this->assertStringContainsString('ya no lo informa', $this->sentMails()[0]['body']);
        $this->getJson('/api/v1/bcra/checks')->assertJsonPath('count', 1)->assertJsonPath('total_ars', 1000);

        // Vuelve a aparecer: se publica de nuevo.
        $this->bcraResponds('bcra:sync-checks', $this->checksBody([$this->check(1), $this->check(2, ['monto' => 500])]));
        $this->runLikeCli('bcra:sync-checks');
        $this->assertNull(RejectedCheck::where('check_number', 2)->first()->missing_since);
        $this->getJson('/api/v1/bcra/checks')->assertJsonPath('count', 2);
    }

    public function test_respuesta_vacia_o_fallida_no_marca_nada(): void
    {
        $this->bcraResponds('bcra:sync-checks', $this->checksBody([$this->check(1)]));
        $this->runLikeCli('bcra:sync-checks');

        $this->bcraResponds('bcra:sync-checks', $this->bcraJson(['status' => 404, 'errorMessages' => ['No se encontró datos']], 404));
        $this->assertSame(0, $this->runLikeCli('bcra:sync-checks')[0]);

        $this->bcraResponds('bcra:sync-checks', $this->bcraJson(['results' => ['causales' => []]]));
        $this->assertSame(0, $this->runLikeCli('bcra:sync-checks')[0]);

        $this->bcraResponds('bcra:sync-checks', $this->bcraJson(['errorMessages' => ['caído']], 500));
        $this->assertSame(1, $this->runLikeCli('bcra:sync-checks')[0]);

        $this->assertNull(RejectedCheck::first()->missing_since);
        $this->assertSame([], $this->logged('bcra.sync.check_missing'));
    }

    public function test_deuda_rectificada_por_el_bcra_se_actualiza_y_se_avisa(): void
    {
        $row = fn (float $monto, int $situacion) => $this->bcraJson(['results' => ['periodos' => [['periodo' => '202610', 'entidades' => [
            ['entidad' => 'BANCO DE PRUEBA', 'monto' => $monto, 'situacion' => $situacion],
        ]]]]]);
        $this->bcraResponds('bcra:sync-debts', $row(10.5, 1));
        $this->runLikeCli('bcra:sync-debts');
        Mail::mailer('array')->getSymfonyTransport()->flush();
        $this->logs = [];

        $this->bcraResponds('bcra:sync-debts', $row(12, 2));
        $this->assertSame(0, $this->runLikeCli('bcra:sync-debts')[0]);

        $debt = BankDebt::first();
        $this->assertSame(1, BankDebt::count());
        $this->assertEquals(12, $debt->amount);
        $this->assertSame(2, $debt->situation);
        $this->assertCount(2, $this->logged('bcra.sync.row_changed'));
        $this->assertStringContainsString('situation 1 → 2', $this->sentMails()[0]['body']);
    }
}
