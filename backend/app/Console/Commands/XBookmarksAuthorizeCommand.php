<?php

namespace App\Console\Commands;

use App\Services\XBookmarks\XAuthorization;
use Illuminate\Console\Command;

class XBookmarksAuthorizeCommand extends Command
{
    protected $signature   = 'xbookmarks:authorize';
    protected $description = 'Imprime el enlace (válido 15 min, un solo uso) con el que el CEO conecta su cuenta de X';

    public function handle(XAuthorization $auth): int
    {
        if (!XAuthorization::configured()) {
            $this->error('Faltan variables X_BOOKMARKS_* en el entorno (ver docs/operacion.md). No se genera enlace.');
            return 1;
        }

        $this->line($auth->startAuthorization());
        return 0;
    }
}
