<?php

namespace App\Services\XBookmarks;

/** Slack no aceptó el mensaje. `transient` = vale la pena reintentar en la próxima corrida sin seguir con los demás. */
class SlackPostException extends \RuntimeException
{
    public function __construct(string $message, public readonly bool $transient)
    {
        parent::__construct($message);
    }
}
