<?php

namespace App\Models;

use App\Models\Concerns\BuscaPorNombre;
use App\Models\Concerns\ConEstatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Empleado extends Model
{
    use BuscaPorNombre;
    use ConEstatus;
    use HasFactory;

    protected $fillable = [
        'sucursal_id',
        'nombre',
        'apellido_paterno',
        'apellido_materno',
        'email',
        'telefono',
        'puesto',
        'horario',
        'fecha_nacimiento',
        'numeros_emergencia',
        'tipo_sangre',
        'enfermedad',
        'alergias',
        'medicamento',
        'direccion',
        'telefono_personal',
        'curp',
        'estatus_id',
    ];

    protected function casts(): array
    {
        return [
            'fecha_nacimiento' => 'date',
        ];
    }

    public function sucursal(): BelongsTo
    {
        return $this->belongsTo(Sucursal::class);
    }

    public function usuario(): HasOne
    {
        return $this->hasOne(User::class);
    }

    public function getNombreCompletoAttribute(): string
    {
        return trim($this->nombre.' '.$this->apellido_paterno.' '.$this->apellido_materno);
    }

    public function scopeSearch($query, ?string $busqueda)
    {
        if ($busqueda === null || trim($busqueda) === '') {
            return $query;
        }

        return static::aplicarTerminosDeBusqueda($query, $busqueda, [
            'nombre',
            'apellido_paterno',
            'apellido_materno',
            'email',
            'telefono',
            'telefono_personal',
            'puesto',
            'curp',
        ]);
    }
}
