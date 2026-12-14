<?php

namespace Tests\Feature;

use Tests\TestCase;

/** Un entorno local nuevo no puede mandar correo real (tarea #666: make setup copia este ejemplo a .env). */
class EnvExampleMailTest extends TestCase
{
    public function test_el_env_de_ejemplo_no_usa_un_mailer_que_envie_correo_real(): void
    {
        $lines = file(base_path('.env.example'), FILE_IGNORE_NEW_LINES);
        $mailer = null;
        foreach ($lines as $line) {
            if (preg_match('/^MAIL_MAILER=(.*)$/', trim($line), $m)) {
                $mailer = trim($m[1], " \"'");
            }
        }

        $this->assertContains($mailer, ['log', 'array'], 'backend/.env.example debe traer MAIL_MAILER=log (o array), nunca smtp');
    }
}
