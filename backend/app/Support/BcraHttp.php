<?php

namespace App\Support;

use App\Exceptions\BcraSyncException;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\GuzzleException;

/**
 * GET contra la API del BCRA. Cualquier respuesta que no se pueda interpretar es un fallo:
 * si se tomara como "sin datos", la corrida saldría bien y nadie se enteraría.
 */
class BcraHttp
{
    /**
     * @param string $what       qué se consulta, para el mensaje de error
     * @param bool   $allowEmpty el BCRA responde 404 (con errorMessages) cuando el CUIT no tiene datos
     * @return array|null el cuerpo decodificado (con la clave `results`), o null si no hay datos
     */
    public static function get(Client $client, string $url, array $options, string $what, bool $allowEmpty = false): ?array
    {
        $prefix = "Error al consultar {$what} del BCRA";

        try {
            $response = $client->get($url, $options + ['http_errors' => false]);
            $status   = $response->getStatusCode();
            $data     = json_decode($response->getBody()->getContents(), true);
        } catch (ConnectException $e) {
            $errno = $e->getHandlerContext()['errno'] ?? null;
            throw new BcraSyncException("{$prefix}: sin respuesta" . ($errno ? " (cURL error {$errno})" : ''), 0, $e);
        } catch (GuzzleException $e) {
            throw new BcraSyncException("{$prefix}: fallo de red (" . class_basename($e) . ')', 0, $e);
        }

        if ($allowEmpty && $status === 404 && !empty($data['errorMessages'])) {
            return null;
        }

        if ($status !== 200) {
            $detail = mb_substr(implode(', ', (array) ($data['errorMessages'] ?? [])), 0, 200);
            throw new BcraSyncException("{$prefix}: HTTP {$status}" . ($detail !== '' ? " ({$detail})" : ''));
        }

        if (!is_array($data) || !isset($data['results']) || !is_array($data['results'])) {
            throw new BcraSyncException("{$prefix}: respuesta con formato inesperado");
        }

        return $data;
    }
}
