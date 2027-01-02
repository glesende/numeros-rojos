<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\XBookmarksException;
use App\Services\XBookmarks\XAuthorization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/** Vuelta de X tras la autorización del CEO. Pública: la protege el state de un solo uso. */
class XBookmarksAuthController
{
    public function callback(Request $request, XAuthorization $auth)
    {
        if (!XAuthorization::configured()) {
            return $this->page('Esta función no está habilitada.', 404);
        }

        if ($request->query('error')) {
            Log::warning('xbookmarks.authorization_denied', ['error' => substr((string) $request->query('error'), 0, 50)]);
            return $this->page('La autorización fue cancelada. Pedí un enlace nuevo si querés intentarlo otra vez.', 400);
        }

        try {
            $auth->completeAuthorization($request->query('state'), $request->query('code'));
        } catch (XBookmarksException $e) {
            Log::warning('xbookmarks.authorization_failed', ['reason' => $e->getMessage()]);
            return $this->page($e->getMessage(), 400);
        } catch (\Throwable $e) {
            Log::error('xbookmarks.authorization_failed', ['reason' => 'error inesperado (' . class_basename($e) . ')']);
            return $this->page('No se pudo completar la autorización. Pedí un enlace nuevo.', 500);
        }

        return $this->page('Listo: la cuenta de X quedó conectada. Ya podés cerrar esta ventana.', 200);
    }

    private function page(string $message, int $status)
    {
        return response('<!doctype html><meta charset="utf-8"><meta name="robots" content="noindex"><title>Números Rojos</title><p style="font-family:sans-serif;margin:3rem auto;max-width:32rem">'
            . e($message) . '</p>', $status)->header('Content-Type', 'text/html; charset=utf-8');
    }
}
