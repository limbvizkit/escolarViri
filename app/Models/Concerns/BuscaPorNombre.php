<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

trait BuscaPorNombre
{
    /**
     * Filtra la consulta exigiendo que cada palabra de la búsqueda coincida
     * en al menos una de las columnas indicadas. Así "jose miguel" encuentra
     * registros cuyo nombre y/o apellidos contengan ambas palabras.
     *
     * @param  array<int, string>  $columnas
     */
    public static function aplicarTerminosDeBusqueda(Builder $query, string $busqueda, array $columnas): Builder
    {
        $terminos = preg_split('/\s+/u', trim($busqueda), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        foreach ($terminos as $termino) {
            $like = '%'.$termino.'%';

            $query->where(function (Builder $consulta) use ($columnas, $like): void {
                foreach ($columnas as $indice => $columna) {
                    if ($indice === 0) {
                        $consulta->where($columna, 'like', $like);
                    } else {
                        $consulta->orWhere($columna, 'like', $like);
                    }
                }
            });
        }

        return $query;
    }
}
