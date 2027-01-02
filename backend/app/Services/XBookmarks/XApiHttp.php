<?php

namespace App\Services\XBookmarks;

use App\Exceptions\XAuthorizationLostException;
use App\Exceptions\XBookmarksException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class XApiHttp implements XApi
{
    public function exchangeCode(string $code, string $verifier): array
    {
        return $this->token([
            'grant_type'    => 'authorization_code',
            'code'          => $code,
            'redirect_uri'  => (string) config('xbookmarks.redirect_uri'),
            'code_verifier' => $verifier,
        ], 'canjear el código');
    }

    public function refresh(string $refreshToken): array
    {
        return $this->token(['grant_type' => 'refresh_token', 'refresh_token' => $refreshToken], 'renovar el token');
    }

    public function me(string $accessToken): string
    {
        $response = $this->send(fn () => Http::withToken($accessToken)->timeout(20)->get($this->url('/2/users/me')), 'consultar el usuario');
        $id = $response->json('data.id');
        if (!is_string($id) || $id === '') {
            throw new XBookmarksException('X: respuesta de usuario con formato inesperado');
        }
        return $id;
    }

    public function bookmarks(string $accessToken, string $userId, ?string $paginationToken): array
    {
        $query = array_filter([
            'max_results'      => config('xbookmarks.max_results'),
            'tweet.fields'     => 'created_at,author_id,text,note_tweet,entities,attachments,referenced_tweets',
            'expansions'       => 'author_id,attachment.media_keys,referenced_tweets.id,referenced_tweets.id.author_id',
            'user.fields'      => 'name,username',
            'media.fields'     => 'type,url,preview_image_url,alt_text',
            'pagination_token' => $paginationToken,
        ]);

        $response = $this->send(
            fn () => Http::withToken($accessToken)->timeout(30)->get($this->url('/2/users/' . rawurlencode($userId) . '/bookmarks'), $query),
            'leer los guardados'
        );

        $body = $response->json();
        if (!is_array($body) || (!isset($body['data']) && ($body['meta']['result_count'] ?? null) !== 0)) {
            throw new XBookmarksException('X: respuesta de guardados con formato inesperado');
        }

        return ['data' => $body['data'] ?? [], 'includes' => $body['includes'] ?? [], 'meta' => $body['meta'] ?? []];
    }

    private function token(array $form, string $what): array
    {
        $clientId = (string) config('xbookmarks.client_id');
        $secret   = (string) config('xbookmarks.client_secret');

        $request = fn () => ($secret !== ''
            ? Http::withBasicAuth($clientId, $secret)
            : Http::withOptions([]))->asForm()->timeout(20)->post($this->url('/2/oauth2/token'), $form + ($secret === '' ? ['client_id' => $clientId] : []));

        $response = $this->send($request, $what);

        $token = $response->json('access_token');
        if (!is_string($token) || $token === '') {
            throw new XBookmarksException("X: al {$what} la respuesta no trae token");
        }

        return [
            'access_token'  => $token,
            'refresh_token' => is_string($response->json('refresh_token')) ? $response->json('refresh_token') : null,
            'expires_in'    => (int) ($response->json('expires_in') ?? 7200),
        ];
    }

    /** Traduce las respuestas de error sin copiar nunca el cuerpo (puede traer datos de la cuenta). */
    private function send(callable $request, string $what): Response
    {
        try {
            /** @var Response $response */
            $response = $request();
        } catch (ConnectionException) {
            throw new XBookmarksException("X: sin respuesta al {$what}");
        }

        if ($response->successful()) {
            return $response;
        }

        $status = $response->status();
        $error  = $response->json('error');
        if ($status === 401 || $status === 403 || ($status === 400 && $error === 'invalid_grant')) {
            throw new XAuthorizationLostException("X rechazó la autorización al {$what} (HTTP {$status})");
        }
        throw new XBookmarksException("X: HTTP {$status} al {$what}" . ($status === 429 ? ' (límite de uso)' : ''));
    }

    private function url(string $path): string
    {
        return rtrim((string) config('xbookmarks.api_base'), '/') . $path;
    }
}
