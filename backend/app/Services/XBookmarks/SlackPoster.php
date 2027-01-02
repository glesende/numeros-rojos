<?php

namespace App\Services\XBookmarks;

interface SlackPoster
{
    /**
     * @param array $payload cuerpo del mensaje (text, blocks)
     * @throws SlackPostException
     */
    public function post(array $payload): void;
}
