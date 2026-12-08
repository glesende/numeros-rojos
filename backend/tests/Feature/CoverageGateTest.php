<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class CoverageGateTest extends TestCase
{
    #[TestWith([40, 0])] // justo en el umbral
    #[TestWith([80, 0])]
    #[TestWith([39, 1])]
    #[TestWith([0, 1])]
    public function test_blocks_only_below_the_minimum(int $covered, int $expected): void
    {
        $this->assertSame($expected, $this->gate(
            "<coverage><project><metrics statements=\"100\" coveredstatements=\"{$covered}\"/></project></coverage>"
        ));
    }

    #[TestWith([null])] // sin reporte
    #[TestWith(['no es xml'])]
    #[TestWith(['<coverage><project><metrics statements="0" coveredstatements="0"/></project></coverage>'])]
    public function test_blocks_when_the_report_cannot_be_read(?string $report): void
    {
        $this->assertSame(1, $this->gate($report));
    }

    private function gate(?string $report): int
    {
        $file = tempnam(sys_get_temp_dir(), 'clover');
        $report === null ? unlink($file) : file_put_contents($file, $report);

        exec(sprintf('%s %s %s 40 2>&1', PHP_BINARY, escapeshellarg(__DIR__.'/../check-coverage.php'), escapeshellarg($file)), $output, $code);
        @unlink($file);

        return $code;
    }
}
