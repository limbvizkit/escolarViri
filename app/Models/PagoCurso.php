<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PagoCurso extends Model
{
    use HasFactory;

    protected $table = 'pagos_cursos';

    protected $fillable = [
        'alumno_id',
        'curso_id',
        'mes',
        'monto',
        'observaciones',
        'forma_pago_id',
    ];

    protected function casts(): array
    {
        return [
            'monto' => 'decimal:2',
        ];
    }

    public function alumno(): BelongsTo
    {
        return $this->belongsTo(Alumno::class);
    }

    public function curso(): BelongsTo
    {
        return $this->belongsTo(Curso::class);
    }

    public function formaPago(): BelongsTo
    {
        return $this->belongsTo(FormaPago::class);
    }

    public function getMesLabelAttribute(): string
    {
        return Pago::mesLabel($this->mes);
    }

    public function scopeSearch($query, ?string $busqueda)
    {
        if ($busqueda === null || trim($busqueda) === '') {
            return $query;
        }

        $like = '%'.trim($busqueda).'%';

        return $query->where(function ($q) use ($busqueda, $like) {
            $q->whereHas('alumno', function ($sub) use ($busqueda) {
                Alumno::aplicarTerminosDeBusqueda($sub, $busqueda, [
                    'nombre',
                    'apellido_paterno',
                    'apellido_materno',
                ]);
            })->orWhereHas('curso', fn ($sub) => $sub->where('nombre', 'like', $like));
        });
    }
}
