<?php

namespace App\Support;

/** Enmascara credenciales en texto libre: parámetros de URL y campos JSON con nombre de secreto. */
class SecretRedactor
{
    private const MASK = '***';

    private const NAMES = '(?:key|token|access_token|secret|password|api_?key|[a-z0-9]+_api_key)';

    public static function redact(string $text): string
    {
        $redacted = preg_replace(
            [
                // ?key=abc / &api_key=abc (URLs, también dentro de mensajes de cURL/Guzzle)
                '/([?&]' . self::NAMES . '=)[^&#\s"\'\\\\<>()]+/i',
                // "key":"abc" (contexto de log serializado)
                '/("' . self::NAMES . '"\s*:\s*")(?:\\\\.|[^"\\\\])+(?=")/i',
            ],
            '${1}' . self::MASK,
            $text
        );

        // Si la regex falla, se pierde la línea antes que arriesgar el secreto
        return $redacted ?? '[log descartado: no se pudo enmascarar]';
    }
}
