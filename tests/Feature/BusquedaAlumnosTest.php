<?php

namespace Tests\Feature;

use App\Models\Adeudo;
use App\Models\Alumno;
use App\Models\Empleado;
use App\Models\Estatus;
use App\Models\GradoEscolar;
use App\Models\Pago;
use App\Models\Pago8am;
use App\Models\PagoLunch;
use App\Models\PagoTaller;
use App\Models\Taller;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BusquedaAlumnosTest extends TestCase
{
    use RefreshDatabase;

    private Alumno $joseMiguel;

    private Alumno $jose;

    protected function setUp(): void
    {
        parent::setUp();

        $grado = GradoEscolar::create(['nombre' => 'Primaria', 'slug' => 'primaria']);

        $this->joseMiguel = Alumno::create([
            'grado_escolar_id' => $grado->id,
            'nombre' => 'JOSE MIGUEL',
            'apellido_paterno' => 'SANCHEZ',
        ]);

        $this->jose = Alumno::create([
            'grado_escolar_id' => $grado->id,
            'nombre' => 'JOSE',
            'apellido_paterno' => 'PEREZ',
        ]);
    }

    public function test_busqueda_de_alumnos_exige_todas_las_palabras_en_cualquier_orden(): void
    {
        $this->assertSame([$this->joseMiguel->id], Alumno::search('jose miguel')->pluck('id')->all());
        $this->assertSame([$this->joseMiguel->id], Alumno::search('miguel jose')->pluck('id')->all());
        $this->assertSame([$this->joseMiguel->id], Alumno::search('sanchez miguel')->pluck('id')->all());
        $this->assertEqualsCanonicalizing(
            [$this->joseMiguel->id, $this->jose->id],
            Alumno::search('jose')->pluck('id')->all(),
        );
    }

    public function test_filtro_de_pagos_encuentra_por_nombre_y_apellido(): void
    {
        Pago::create(['alumno_id' => $this->joseMiguel->id, 'mes' => '2026-12', 'pronto_pago' => 100]);
        Pago::create(['alumno_id' => $this->jose->id, 'mes' => '2026-12', 'pronto_pago' => 100]);

        $response = $this->actingAs(User::factory()->admin()->create())
            ->get(route('pagos.index', ['q' => 'jose miguel']));

        $response->assertOk();
        $response->assertSee('JOSE MIGUEL SANCHEZ');
        $response->assertDontSee('JOSE PEREZ');
    }

    public function test_busqueda_en_modulos_de_pagos_y_adeudos_encuentra_nombre_completo(): void
    {
        Pago8am::create(['alumno_id' => $this->joseMiguel->id, 'mes' => '2026-12', 'monto' => 100]);
        Pago8am::create(['alumno_id' => $this->jose->id, 'mes' => '2026-12', 'monto' => 100]);

        PagoLunch::create(['alumno_id' => $this->joseMiguel->id, 'mes' => '2026-12', 'monto' => 100]);
        PagoLunch::create(['alumno_id' => $this->jose->id, 'mes' => '2026-12', 'monto' => 100]);

        $taller = Taller::create(['nombre' => 'Robótica', 'costo' => 500]);
        PagoTaller::create(['alumno_id' => $this->joseMiguel->id, 'taller_id' => $taller->id, 'mes' => '2026-12', 'monto' => 500]);
        PagoTaller::create(['alumno_id' => $this->jose->id, 'taller_id' => $taller->id, 'mes' => '2026-12', 'monto' => 500]);

        $adeudoBase = [
            'concepto' => 'Colegiatura',
            'monto' => 1000,
            'monto_pagado' => 0,
            'estatus' => Adeudo::ESTATUS_PENDIENTE,
            'estatus_id' => Estatus::ACTIVO,
        ];
        Adeudo::create(array_merge($adeudoBase, ['alumno_id' => $this->joseMiguel->id]));
        Adeudo::create(array_merge($adeudoBase, ['alumno_id' => $this->jose->id]));

        $this->assertSame([$this->joseMiguel->id], Pago8am::search('jose miguel')->pluck('alumno_id')->all());
        $this->assertSame([$this->joseMiguel->id], PagoLunch::search('jose miguel')->pluck('alumno_id')->all());
        $this->assertSame([$this->joseMiguel->id], PagoTaller::search('jose miguel')->pluck('alumno_id')->all());
        $this->assertSame([$this->joseMiguel->id], Adeudo::search('jose miguel')->pluck('alumno_id')->all());
    }

    public function test_busqueda_de_empleados_encuentra_nombre_completo(): void
    {
        $empleado = Empleado::factory()->create([
            'nombre' => 'JOSE MIGUEL',
            'apellido_paterno' => 'SANCHEZ',
        ]);
        Empleado::factory()->create([
            'nombre' => 'JOSE',
            'apellido_paterno' => 'PEREZ',
        ]);

        $this->assertSame([$empleado->id], Empleado::search('jose miguel')->pluck('id')->all());
    }
}
