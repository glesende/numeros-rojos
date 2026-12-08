<?php

namespace App\Exceptions;

/**
 * Fallo de una sincronización BCRA cuyo mensaje es seguro para mails y logs:
 * lo redacta la aplicación (sin credenciales, SQL ni trazas).
 */
class BcraSyncException extends \RuntimeException
{
}
