<?php

// Puerta de cobertura de `make test-ci` (docs/ci.md): php tests/check-coverage.php <clover.xml> <mínimo %>
// Sale con 1 si las líneas cubiertas quedan por debajo del mínimo o si no se puede leer el reporte.

[$file, $min] = [$argv[1] ?? '', $argv[2] ?? ''];

$fail = function (string $message): never {
    fwrite(STDERR, "COBERTURA: {$message}\n");
    exit(1);
};

if (! is_numeric($min)) {
    $fail("mínimo inválido: '{$min}'");
}

libxml_use_internal_errors(true);
$xml = is_file($file) ? simplexml_load_file($file) : false;
$metrics = $xml === false ? null : ($xml->xpath('/coverage/project/metrics')[0] ?? null);
$total = (int) ($metrics['statements'] ?? 0);

if ($total === 0) {
    $fail("no se pudo leer la cobertura de '{$file}'");
}

$covered = (int) $metrics['coveredstatements'];
$percent = 100 * $covered / $total;
$summary = sprintf('líneas %.2f%% (%d/%d), mínimo %s%%', $percent, $covered, $total, $min);

if ($percent < (float) $min) {
    $fail("por debajo del umbral: {$summary}");
}

echo "COBERTURA OK: {$summary}\n";
