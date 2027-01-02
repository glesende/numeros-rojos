<?php

// Guardados de X del CEO → #proj-numeros-rojos (tarea #789). Todo viene del entorno; nada de esto va al repo.
// Sin client_id, webhook, clave y redirect el comando xbookmarks:sync queda inactivo (sin alertar).
return [
    'client_id'     => env('X_BOOKMARKS_CLIENT_ID'),
    'client_secret' => env('X_BOOKMARKS_CLIENT_SECRET'), // vacío si la app de X es de tipo "nativa" (cliente público)
    'redirect_uri'  => env('X_BOOKMARKS_REDIRECT_URI'),
    'slack_webhook' => env('X_BOOKMARKS_SLACK_WEBHOOK_URL'),
    'token_key'     => env('X_BOOKMARKS_TOKEN_KEY'), // base64:<32 bytes>; cifra tokens en la base
    'api_base'      => env('X_BOOKMARKS_API_BASE', 'https://api.x.com'),
    'max_results'   => 20,
    'max_pages'     => 5,
    'baseline_max_pages' => 40,
];
