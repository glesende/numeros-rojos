<?php

namespace App\Logging;

use App\Support\SecretRedactor;
use Monolog\Formatter\LineFormatter;
use Monolog\LogRecord;

/**
 * El formato de línea por defecto de Laravel, enmascarando secretos sobre el texto final:
 * cubre mensaje, contexto y excepciones (con sus trazas y anteriores). Se activa en config/logging.php.
 */
class RedactingLineFormatter extends LineFormatter
{
    public function __construct()
    {
        parent::__construct(null, 'Y-m-d H:i:s', true, true, true);
    }

    public function format(LogRecord $record): string
    {
        return SecretRedactor::redact(parent::format($record));
    }
}
