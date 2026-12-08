<?php

namespace App\Support;

use App\Exceptions\BcraSyncException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/** Correos de las sincronizaciones BCRA al administrador: novedades y fallos. */
class BcraSyncNotifier
{
    /** Lanza si el mail no sale: una novedad no avisada tiene que dejar la corrida fallida. */
    public function news(string $subject, string $body): void
    {
        $this->send($subject, $body);
    }

    /** Aviso de fallo. Nunca lanza: devuelve si el mail salió. */
    public function failure(string $command, \Throwable $e): bool
    {
        $body = implode("\n", [
            'FALLÓ UNA SINCRONIZACIÓN CON EL BCRA',
            str_repeat('─', 60),
            '',
            "Comando : {$command}",
            'Hora    : ' . now()->format('Y-m-d H:i:s T (P)'),
            'Motivo  : ' . $this->summarize($e),
            '',
            'El detalle queda en storage/logs/bcra-*.log y la corrida en scheduled_job_runs.',
        ]);

        try {
            $this->send("Números Rojos – BCRA: falló {$command}", $body);
            return true;
        } catch (\Throwable $mailError) {
            Log::error('bcra.sync.mail_failed', ['command' => $command, 'kind' => 'failure', 'reason' => $this->summarize($mailError)]);
            return false;
        }
    }

    /**
     * Motivo apto para mail y log. Los mensajes de base de datos (SQL, host, usuario) y de SMTP
     * (usuario de autenticación) no se copian; de lo desconocido solo se informa la clase.
     */
    public function summarize(\Throwable $e): string
    {
        return match (true) {
            $e instanceof BcraSyncException           => $e->getMessage(),
            $e instanceof QueryException,
            $e instanceof \PDOException               => "Error de base de datos (código {$e->getCode()})",
            $e instanceof TransportExceptionInterface => 'Error de envío SMTP (' . class_basename($e) . ')',
            default                                   => 'Error inesperado (' . class_basename($e) . ' en ' . basename($e->getFile()) . ':' . $e->getLine() . ')',
        };
    }

    private function send(string $subject, string $body): void
    {
        $adminEmail = config('mail.admin_address');
        if (!$adminEmail) {
            throw new BcraSyncException('ADMIN_EMAIL no está configurado');
        }

        Mail::raw($body, function ($message) use ($adminEmail, $subject) {
            $message->to($adminEmail)->subject($subject);
        });
    }
}
