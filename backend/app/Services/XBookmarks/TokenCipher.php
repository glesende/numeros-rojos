<?php

namespace App\Services\XBookmarks;

use App\Exceptions\XBookmarksException;
use Illuminate\Encryption\Encrypter;

/** Cifra los tokens con una clave propia (X_BOOKMARKS_TOKEN_KEY), independiente de APP_KEY. */
class TokenCipher
{
    public function encrypt(string $plain): string
    {
        return $this->encrypter()->encryptString($plain);
    }

    public function decrypt(string $cipher): string
    {
        return $this->encrypter()->decryptString($cipher);
    }

    private function encrypter(): Encrypter
    {
        $key = (string) config('xbookmarks.token_key');
        if (str_starts_with($key, 'base64:')) {
            $key = base64_decode(substr($key, 7), true) ?: '';
        }
        if (strlen($key) !== 32) {
            throw new XBookmarksException('X_BOOKMARKS_TOKEN_KEY inválida (se esperan 32 bytes en base64)');
        }
        return new Encrypter($key, 'aes-256-cbc');
    }
}
