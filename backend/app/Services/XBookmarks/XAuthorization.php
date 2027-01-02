<?php

namespace App\Services\XBookmarks;

use App\Exceptions\XAuthorizationLostException;
use App\Exceptions\XBookmarksException;
use App\Models\XBookmarkConnection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;

/** Alta (OAuth 2.0 PKCE) y renovación de la autorización de la cuenta de X. */
class XAuthorization
{
    public const SCOPES = 'bookmark.read tweet.read users.read offline.access';
    private const STATE_TTL_MINUTES = 15;

    public function __construct(private XApi $api, private TokenCipher $cipher)
    {
    }

    /** ¿Están todas las credenciales del entorno? Si no, el proceso queda inactivo. */
    public static function configured(): bool
    {
        foreach (['client_id', 'redirect_uri', 'slack_webhook', 'token_key'] as $key) {
            if (!config("xbookmarks.{$key}")) {
                return false;
            }
        }
        return true;
    }

    /** Arma el enlace que abre el CEO. Guarda state y verifier (cifrado); el enlace no contiene secretos. */
    public function startAuthorization(): string
    {
        $verifier  = rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $state     = bin2hex(random_bytes(24));

        XBookmarkConnection::current()->update([
            'oauth_state'      => $state,
            'code_verifier'    => $this->cipher->encrypt($verifier),
            'oauth_started_at' => now(),
        ]);

        return 'https://x.com/i/oauth2/authorize?' . http_build_query([
            'response_type'         => 'code',
            'client_id'             => config('xbookmarks.client_id'),
            'redirect_uri'          => config('xbookmarks.redirect_uri'),
            'scope'                 => self::SCOPES,
            'state'                 => $state,
            'code_challenge'        => $challenge,
            'code_challenge_method' => 'S256',
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Cierra el alta: valida el state (un solo uso, 15 min), canjea el código y guarda los tokens.
     * @throws XBookmarksException con mensaje apto para mostrar
     */
    public function completeAuthorization(?string $state, ?string $code): void
    {
        $conn = XBookmarkConnection::current();

        if (!$state || !$conn->oauth_state || !hash_equals($conn->oauth_state, $state)
            || !$conn->oauth_started_at || $conn->oauth_started_at->lt(now()->subMinutes(self::STATE_TTL_MINUTES))) {
            throw new XBookmarksException('El enlace de autorización venció o no es válido. Pedí uno nuevo.');
        }
        if (!$code) {
            throw new XBookmarksException('X no devolvió el código de autorización.');
        }

        $verifier = $this->cipher->decrypt($conn->code_verifier);
        // El state se consume antes de llamar a X: un enlace no se puede reutilizar aunque el canje falle.
        $conn->update(['oauth_state' => null, 'code_verifier' => null, 'oauth_started_at' => null]);

        $tokens = $this->api->exchangeCode($code, $verifier);
        $userId = $this->api->me($tokens['access_token']);

        $conn->update([
            'status'           => 'active',
            'x_user_id'        => $userId,
            'baseline_done_at' => $conn->x_user_id === $userId ? $conn->baseline_done_at : null,
            'alert_sent_at'    => null,
        ] + $this->tokenColumns($tokens));

        Log::info('xbookmarks.authorized', ['x_user_id' => $userId]);
    }

    /** Access token vigente; renueva si vence en menos de 5 minutos. */
    public function accessToken(XBookmarkConnection $conn): string
    {
        if ($conn->expires_at && $conn->expires_at->gt(now()->addMinutes(5)) && $conn->access_token) {
            return $this->cipher->decrypt($conn->access_token);
        }
        if (!$conn->refresh_token) {
            $this->markRevoked($conn, 'sin refresh token');
            throw new XAuthorizationLostException('No hay refresh token: hay que volver a autorizar');
        }

        // X rota el refresh token en cada uso: el nuevo se guarda ya, bajo bloqueo de la fila.
        DB::beginTransaction();
        try {
            $fresh  = XBookmarkConnection::whereKey($conn->id)->lockForUpdate()->first();
            $tokens = $this->api->refresh($this->cipher->decrypt($fresh->refresh_token));
            $fresh->update($this->tokenColumns($tokens, $fresh));
            DB::commit();
        } catch (XAuthorizationLostException $e) {
            $this->markRevoked($conn, 'refresh rechazado');
            DB::commit(); // se conserva el estado "revoked"
            throw $e;
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        Log::info('xbookmarks.token_refreshed', ['expires_in' => $tokens['expires_in']]);
        $conn->setRawAttributes($fresh->getAttributes(), true);
        return $tokens['access_token'];
    }

    public function markRevoked(XBookmarkConnection $conn, string $why): void
    {
        $conn->update(['status' => 'revoked', 'access_token' => null]);
        Log::error('xbookmarks.authorization_lost', ['why' => $why]);
    }

    private function tokenColumns(array $tokens, ?XBookmarkConnection $previous = null): array
    {
        return [
            'access_token'  => $this->cipher->encrypt($tokens['access_token']),
            'refresh_token' => $tokens['refresh_token'] !== null ? $this->cipher->encrypt($tokens['refresh_token']) : $previous?->refresh_token,
            'expires_at'    => now()->addSeconds($tokens['expires_in']),
        ];
    }
}
