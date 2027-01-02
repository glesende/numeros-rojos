<?php

namespace App\Services\XBookmarks;

/** Lo que se usa de la API de X. Las pruebas lo reemplazan por un cliente falso. */
interface XApi
{
    /** @return array{access_token:string,refresh_token:?string,expires_in:int} */
    public function exchangeCode(string $code, string $verifier): array;

    /**
     * @return array{access_token:string,refresh_token:?string,expires_in:int}
     * @throws \App\Exceptions\XAuthorizationLostException si X rechaza el refresh token
     */
    public function refresh(string $refreshToken): array;

    /** id del usuario dueño del token */
    public function me(string $accessToken): string;

    /**
     * Una página de guardados (más nuevo primero).
     * @return array{data:array,includes:array,meta:array}
     * @throws \App\Exceptions\XAuthorizationLostException ante 401/403
     */
    public function bookmarks(string $accessToken, string $userId, ?string $paginationToken): array;
}
