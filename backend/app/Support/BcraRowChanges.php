<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

/**
 * Actualiza una fila ya guardada con lo que informa hoy el BCRA (el BCRA rectifica y regulariza)
 * y deja cada cambio en el log con valor anterior y nuevo.
 */
class BcraRowChanges
{
    /**
     * @param string               $kind  tipo de fila, para el log (`check`, `debt`)
     * @param array<string,mixed>  $key   identificación legible de la fila, para el log
     * @param array<string,mixed>  $values campos a dejar como informa el BCRA
     * @return list<array{field:string,old:mixed,new:mixed}>
     */
    public static function apply(Model $row, string $kind, array $key, array $values): array
    {
        $row->fill($values);

        $changes = [];
        foreach (array_keys($row->getDirty()) as $field) {
            $changes[] = [
                'field' => $field,
                'old'   => self::scalar($row->getRawOriginal($field)),
                'new'   => self::scalar($row->getAttributes()[$field]),
            ];
        }

        if ($changes !== []) {
            $row->save();
            foreach ($changes as $change) {
                Log::info('bcra.sync.row_changed', ['kind' => $kind] + $key + $change);
            }
        }

        return array_map(fn (array $c) => $key + $c, $changes);
    }

    private static function scalar(mixed $value): mixed
    {
        return $value instanceof \DateTimeInterface ? $value->format('Y-m-d H:i:s') : $value;
    }
}
