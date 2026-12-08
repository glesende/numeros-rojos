<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Services\BeSoccerService;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Log;
use Psr\Http\Message\RequestInterface;
use Tests\TestCase;

/** La clave de BeSoccer terminaba en el log de producción (tarea #653). */
class LogSecretRedactionTest extends TestCase
{
    private const SECRET = 'fake0besoccer0key0for0tests0only';

    private string $logFile;

    protected function setUp(): void
    {
        parent::setUp();

        // El canal real de producción (stderr), escribiendo a un archivo temporal
        $this->logFile = tempnam(sys_get_temp_dir(), 'log');
        config([
            'logging.default' => 'stderr',
            'logging.channels.stderr.handler_with.stream' => $this->logFile,
        ]);
        Log::forgetChannel('stderr');

        Setting::set('data_service', 'besoccer');
        Setting::set('besoccer_api_key', self::SECRET);
    }

    protected function tearDown(): void
    {
        @unlink($this->logFile);
        parent::tearDown();
    }

    public function test_curl_error_does_not_log_the_api_key(): void
    {
        $this->failWith(fn (RequestInterface $request) => throw new ConnectException(
            "cURL error 28: Operation timed out for {$request->getUri()}",
            $request
        ));

        $log = file_get_contents($this->logFile);
        $this->assertStringContainsString('BeSoccer API error', $log);
        $this->assertStringContainsString('req=player&id=1&key=***', $log);
        $this->assertStringContainsString('"params":{"format":"json","req":"player","id":"1"}', $log);
        $this->assertStringNotContainsString(self::SECRET, $log);
    }

    public function test_http_error_does_not_log_the_api_key(): void
    {
        $this->failWith(new Response(500));

        $log = file_get_contents($this->logFile);
        $this->assertStringContainsString('BeSoccer API error', $log);
        $this->assertStringNotContainsString(self::SECRET, $log);
    }

    public function test_any_log_line_is_redacted_including_uncaught_exceptions(): void
    {
        $url = 'https://example.test/api?req=team&key=' . self::SECRET;

        Log::error("Falló {$url}", [
            'params'          => ['key' => self::SECRET, 'id' => '7'],
            'openai_api_key'  => self::SECRET,
            'exception'       => new \RuntimeException("outer {$url}", 0, new \RuntimeException("inner {$url}")),
        ]);

        $log = file_get_contents($this->logFile);
        $this->assertStringContainsString('"id":"7"', $log);
        $this->assertStringContainsString('inner https://example.test/api?req=team&key=***', $log);
        $this->assertStringNotContainsString(self::SECRET, $log);
    }

    private function failWith(mixed $outcome): void
    {
        $client = new Client(['handler' => HandlerStack::create(new MockHandler([$outcome]))]);

        $result = (new BeSoccerService($client))->getPlayerByExternalId('1');

        $this->assertFalse($result['success']);
        $this->assertStringNotContainsString(self::SECRET, json_encode($result));
    }
}
