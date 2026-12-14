<?php

namespace Tests\Feature;

use App\Models\Alumno;
use App\Models\GradoEscolar;
use App\Models\Pago;
use App\Models\Sucursal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PagoTest extends TestCase
{
    use RefreshDatabase;

    public function test_muestra_la_columna_grado_escolar_en_la_tabla(): void
    {
        $grado = GradoEscolar::create(['nombre' => 'Primaria', 'slug' => 'primaria']);
        $alumno = Alumno::create([
            'grado_escolar_id' => $grado->id,
            'nombre' => 'Ana',
            'apellido_paterno' => 'Garcia',
        ]);

        Pago::create([
            'alumno_id' => $alumno->id,
            'mes' => now()->format('Y-m'),
            'pronto_pago' => 120,
        ]);

        $response = $this
            ->actingAs(User::factory()->admin()->create())
            ->get(route('pagos.index'));

        $response->assertOk();
        $response->assertSee('Grado escolar');
        $response->assertSee($grado->nombre);
        $response->assertSee($alumno->nombre_completo);
    }

    public function test_muestra_la_columna_sucursal_en_la_tabla(): void
    {
        $sucursal = Sucursal::factory()->create(['nombre' => 'Sucursal Centro']);
        $grado = GradoEscolar::create(['nombre' => 'Primaria', 'slug' => 'primaria']);
        $alumno = Alumno::create([
            'grado_escolar_id' => $grado->id,
            'sucursal_id' => $sucursal->id,
            'nombre' => 'Ana',
            'apellido_paterno' => 'Garcia',
        ]);

        Pago::create([
            'alumno_id' => $alumno->id,
            'mes' => now()->format('Y-m'),
            'pronto_pago' => 120,
        ]);

        $response = $this
            ->actingAs(User::factory()->admin()->create())
            ->get(route('pagos.index'));

        $response->assertOk();
        $response->assertSee('Sucursal');
        $response->assertSee($sucursal->nombre);
    }

    public function test_filtro_por_sucursal_muestra_solo_los_pagos_de_esa_sucursal(): void
    {
        $sucursalCentro = Sucursal::factory()->create(['nombre' => 'Sucursal Centro']);
        $sucursalNorte = Sucursal::factory()->create(['nombre' => 'Sucursal Norte']);
        $grado = GradoEscolar::create(['nombre' => 'Primaria', 'slug' => 'primaria']);

        $alumnoCentro = Alumno::create([
            'grado_escolar_id' => $grado->id,
            'sucursal_id' => $sucursalCentro->id,
            'nombre' => 'Ana',
            'apellido_paterno' => 'Garcia',
        ]);

        $alumnoNorte = Alumno::create([
            'grado_escolar_id' => $grado->id,
            'sucursal_id' => $sucursalNorte->id,
            'nombre' => 'Bruno',
            'apellido_paterno' => 'Lopez',
        ]);

        Pago::create([
            'alumno_id' => $alumnoCentro->id,
            'mes' => now()->format('Y-m'),
            'pronto_pago' => 120,
        ]);

        Pago::create([
            'alumno_id' => $alumnoNorte->id,
            'mes' => now()->format('Y-m'),
            'pronto_pago' => 130,
        ]);

        $response = $this
            ->actingAs(User::factory()->admin()->create())
            ->get(route('pagos.index', ['sucursal_id' => $sucursalCentro->id]));

        $response->assertOk();
        $response->assertSee($alumnoCentro->nombre_completo);
        $response->assertDontSee($alumnoNorte->nombre_completo);
    }

    public function test_los_links_de_exportacion_incluyen_el_filtro_de_sucursal(): void
    {
        $sucursal = Sucursal::factory()->create(['nombre' => 'Sucursal Centro']);
        $grado = GradoEscolar::create(['nombre' => 'Primaria', 'slug' => 'primaria']);
        $alumno = Alumno::create([
            'grado_escolar_id' => $grado->id,
            'sucursal_id' => $sucursal->id,
            'nombre' => 'Ana',
            'apellido_paterno' => 'Garcia',
        ]);

        Pago::create([
            'alumno_id' => $alumno->id,
            'mes' => now()->format('Y-m'),
            'pronto_pago' => 120,
        ]);

        $response = $this
            ->actingAs(User::factory()->admin()->create())
            ->get(route('pagos.index', ['sucursal_id' => $sucursal->id]));

        $response->assertOk();

        $html = $response->getContent();

        $this->assertStringContainsString(
            route('pagos.export.pdf', ['sucursal_id' => $sucursal->id]),
            $html
        );
        $this->assertStringContainsString(
            route('pagos.export.excel', ['sucursal_id' => $sucursal->id]),
            $html
        );
    }

    public function test_filtro_por_grado_escolar_muestra_solo_los_pagos_de_ese_grado(): void
    {
        $gradoPrimaria = GradoEscolar::create(['nombre' => 'Primaria', 'slug' => 'primaria']);
        $gradoPreescolar = GradoEscolar::create(['nombre' => 'Preescolar', 'slug' => 'preescolar']);

        $alumnoPrimaria = Alumno::create([
            'grado_escolar_id' => $gradoPrimaria->id,
            'nombre' => 'Ana',
            'apellido_paterno' => 'Garcia',
        ]);

        $alumnoPreescolar = Alumno::create([
            'grado_escolar_id' => $gradoPreescolar->id,
            'nombre' => 'Bruno',
            'apellido_paterno' => 'Lopez',
        ]);

        Pago::create([
            'alumno_id' => $alumnoPrimaria->id,
            'mes' => now()->format('Y-m'),
            'pronto_pago' => 120,
        ]);

        Pago::create([
            'alumno_id' => $alumnoPreescolar->id,
            'mes' => now()->format('Y-m'),
            'pronto_pago' => 130,
        ]);

        $response = $this
            ->actingAs(User::factory()->admin()->create())
            ->get(route('pagos.index', ['grado_escolar_id' => $gradoPrimaria->id]));

        $response->assertOk();
        $response->assertSee($alumnoPrimaria->nombre_completo);
        $response->assertDontSee($alumnoPreescolar->nombre_completo);
    }

    public function test_el_grado_escolar_no_aparece_dentro_de_la_celda_alumno(): void
    {
        $grado = GradoEscolar::create(['nombre' => 'Primaria', 'slug' => 'primaria']);
        $alumno = Alumno::create([
            'grado_escolar_id' => $grado->id,
            'nombre' => 'Ana',
            'apellido_paterno' => 'Garcia',
        ]);

        Pago::create([
            'alumno_id' => $alumno->id,
            'mes' => now()->format('Y-m'),
            'pronto_pago' => 120,
        ]);

        $response = $this
            ->actingAs(User::factory()->admin()->create())
            ->get(route('pagos.index'));

        $response->assertOk();

        $html = $response->getContent();

        preg_match('/<table class="table ip-table mb-0" id="pagos-table">(.*?)<\/table>/s', $html, $matches);
        $tabla = $matches[1] ?? '';

        $this->assertStringContainsString($grado->nombre, $tabla);
        $this->assertSame(1, substr_count($tabla, $grado->nombre));
    }

    public function test_los_links_de_exportacion_incluyen_el_filtro_de_grado_escolar(): void
    {
        $grado = GradoEscolar::create(['nombre' => 'Primaria', 'slug' => 'primaria']);
        $alumno = Alumno::create([
            'grado_escolar_id' => $grado->id,
            'nombre' => 'Ana',
            'apellido_paterno' => 'Garcia',
        ]);

        Pago::create([
            'alumno_id' => $alumno->id,
            'mes' => now()->format('Y-m'),
            'pronto_pago' => 120,
        ]);

        $response = $this
            ->actingAs(User::factory()->admin()->create())
            ->get(route('pagos.index', ['grado_escolar_id' => $grado->id]));

        $response->assertOk();

        $html = $response->getContent();

        $this->assertStringContainsString(
            route('pagos.export.pdf', ['grado_escolar_id' => $grado->id]),
            $html
        );
        $this->assertStringContainsString(
            route('pagos.export.excel', ['grado_escolar_id' => $grado->id]),
            $html
        );
    }

    public function test_el_formulario_de_pago_bloquea_los_campos_derivados(): void
    {
        $response = $this
            ->actingAs(User::factory()->admin()->create())
            ->get(route('pagos.create'));

        $response->assertOk();
        $response->assertSee('Desbloquear campos');
        $response->assertSee('Desea desbloquear los campos?', false);
        $response->assertSee('data-bloqueado="1"', false);
    }

    public function test_la_tabla_de_pagos_bloquea_los_campos_derivados(): void
    {
        $grado = GradoEscolar::create(['nombre' => 'Primaria', 'slug' => 'primaria']);
        $alumno = Alumno::create([
            'grado_escolar_id' => $grado->id,
            'nombre' => 'Ana',
            'apellido_paterno' => 'Garcia',
        ]);

        Pago::create([
            'alumno_id' => $alumno->id,
            'mes' => now()->format('Y-m'),
            'talleres' => 120,
        ]);

        $response = $this
            ->actingAs(User::factory()->admin()->create())
            ->get(route('pagos.index'));

        $response->assertOk();
        $response->assertSee('Desbloquear campos');
        $response->assertSee('Desea desbloquear los campos?', false);
        $response->assertSee('data-bloqueado="1"', false);
    }

    public function test_no_permite_registrar_un_pago_duplicado_para_el_mismo_alumno_y_mes(): void
    {
        $grado = GradoEscolar::create(['nombre' => 'Primaria', 'slug' => 'primaria']);
        $alumno = Alumno::create([
            'grado_escolar_id' => $grado->id,
            'nombre' => 'Ana',
            'apellido_paterno' => 'Garcia',
        ]);

        Pago::create([
            'alumno_id' => $alumno->id,
            'mes' => '2026-12',
            'pronto_pago' => 120,
        ]);

        $response = $this
            ->actingAs(User::factory()->admin()->create())
            ->from(route('pagos.create'))
            ->post(route('pagos.store'), [
                'alumno_id' => $alumno->id,
                'mes' => '2026-12',
                'fecha' => '2026-12-07',
                'pronto_pago' => 8100,
            ]);

        $response->assertRedirect(route('pagos.create'));
        $response->assertSessionHasErrors('alumno_id');
        $this->assertDatabaseCount('pagos', 1);
    }

    public function test_no_permite_actualizar_un_pago_a_un_mes_ya_registrado_para_el_alumno(): void
    {
        $grado = GradoEscolar::create(['nombre' => 'Primaria', 'slug' => 'primaria']);
        $alumno = Alumno::create([
            'grado_escolar_id' => $grado->id,
            'nombre' => 'Ana',
            'apellido_paterno' => 'Garcia',
        ]);

        $pago = Pago::create([
            'alumno_id' => $alumno->id,
            'mes' => '2026-11',
            'pronto_pago' => 120,
        ]);

        Pago::create([
            'alumno_id' => $alumno->id,
            'mes' => '2026-12',
            'pronto_pago' => 130,
        ]);

        $response = $this
            ->actingAs(User::factory()->admin()->create())
            ->from(route('pagos.edit', $pago))
            ->put(route('pagos.update', $pago), [
                'alumno_id' => $alumno->id,
                'mes' => '2026-12',
                'pronto_pago' => 120,
            ]);

        $response->assertRedirect(route('pagos.edit', $pago));
        $response->assertSessionHasErrors('alumno_id');
        $this->assertSame('2026-11', $pago->fresh()->mes);
    }

    public function test_registra_un_pago_nuevo_correctamente(): void
    {
        $grado = GradoEscolar::create(['nombre' => 'Primaria', 'slug' => 'primaria']);
        $alumno = Alumno::create([
            'grado_escolar_id' => $grado->id,
            'nombre' => 'Ana',
            'apellido_paterno' => 'Garcia',
        ]);

        $response = $this
            ->actingAs(User::factory()->admin()->create())
            ->post(route('pagos.store'), [
                'alumno_id' => $alumno->id,
                'mes' => '2026-12',
                'fecha' => '2026-12-07',
                'pronto_pago' => 8100,
                'pago_normal' => '',
                'inscripcion' => '',
                'reinscripcion' => '',
                'materiales' => '',
                'entrevista' => '',
                'natgeo' => '',
                'fotos' => '',
            ]);

        $response->assertRedirect(route('pagos.index'));
        $response->assertSessionHasNoErrors();
        $this->assertDatabaseHas('pagos', [
            'alumno_id' => $alumno->id,
            'mes' => '2026-12',
            'pronto_pago' => 8100,
        ]);
    }

    public function test_el_campo_entrada_8am_esta_bloqueado_en_el_modulo_de_pagos(): void
    {
        $grado = GradoEscolar::create(['nombre' => 'Primaria', 'slug' => 'primaria']);
        $alumno = Alumno::create([
            'grado_escolar_id' => $grado->id,
            'nombre' => 'Ana',
            'apellido_paterno' => 'Garcia',
        ]);

        Pago::create([
            'alumno_id' => $alumno->id,
            'mes' => now()->format('Y-m'),
            'entrada_8am' => 150,
        ]);

        $user = User::factory()->admin()->create();

        $create = $this->actingAs($user)->get(route('pagos.create'));
        $create->assertOk();
        $this->assertMatchesRegularExpression(
            '/<input[^>]*name="entrada_8am"[^>]*disabled[^>]*data-bloqueado="1"/s',
            $create->getContent()
        );

        $index = $this->actingAs($user)->get(route('pagos.index'));
        $index->assertOk();
        $this->assertMatchesRegularExpression(
            '/<input[^>]*name="entrada_8am"[^>]*data-bloqueado="1"/s',
            $index->getContent()
        );
    }
}
