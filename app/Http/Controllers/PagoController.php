<?php

namespace App\Http\Controllers;

use App\Exports\PagoExport;
use App\Models\Alumno;
use App\Models\FormaPago;
use App\Models\GradoEscolar;
use App\Models\Pago;
use App\Models\Sucursal;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;

class PagoController extends Controller
{
    public function index(Request $request): View
    {
        $query = $this->filteredQuery($request);

        $pagos = $this->paginateOrdered(
            $query,
            $request,
            $this->allowedSorts(),
            'alumno_id',
        );

        $alumnos = Alumno::with('gradoEscolar')->orderBy('apellido_paterno')->get();
        $formasPago = FormaPago::active()->orderBy('nombre')->get();
        $gradosEscolares = GradoEscolar::active()->orderBy('nombre')->pluck('nombre', 'id')->all();
        $sucursales = Sucursal::active()->orderBy('nombre')->pluck('nombre', 'id')->all();

        $meses = Pago::query()->distinct()->orderByDesc('mes')->pluck('mes')->all();
        $mesOptions = array_combine(
            $meses,
            array_map(fn ($mes) => Pago::mesLabel($mes), $meses),
        );

        $filtros = [
            ['name' => 'mes', 'label' => 'Mes', 'options' => $mesOptions],
            ['name' => 'grado_escolar_id', 'label' => 'Grado escolar', 'options' => $gradosEscolares],
            ['name' => 'sucursal_id', 'label' => 'Sucursal', 'options' => $sucursales],
            ['name' => 'forma_pago_id', 'label' => 'Forma de pago', 'options' => FormaPago::orderBy('nombre')->pluck('nombre', 'id')->all()],
        ];

        return view('pagos.index', compact('pagos', 'filtros', 'formasPago'));
    }

    public function inlineUpdate(Request $request, Pago $pago)
    {
        $this->authorize('update', $pago);

        $camposEditables = array_diff_key($this->reglas(), ['alumno_id' => true]);
        $datos = $request->only(array_keys($camposEditables));

        if ($datos !== []) {
            $reglas = collect($camposEditables)->only(array_keys($datos))->all();
            $datos = $request->validate($reglas, $this->mensajes());
        }

        try {
            $pago->update($datos);
        } catch (QueryException) {
            return response()->json([
                'mensaje' => 'No se pudo guardar: ya existe un pago de ese mes para el alumno seleccionado.',
            ], 422);
        }

        $campos = array_keys($datos);

        return response()->json([
            'success' => true,
            'mensaje' => 'Cambios guardados.',
            'valores' => $pago->fresh()->only($campos),
        ]);
    }

    public function create(): View
    {
        $alumnos = Alumno::with('gradoEscolar')->orderBy('apellido_paterno')->get();
        $formasPago = FormaPago::active()->orderBy('nombre')->get();

        return view('pagos.create', compact('alumnos', 'formasPago'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate($this->reglas(), $this->mensajes());

        try {
            Pago::create($validated);
        } catch (QueryException) {
            return redirect()
                ->route('pagos.create')
                ->withInput()
                ->with('error', 'No se pudo guardar: ya existe un pago de ese mes para el alumno seleccionado.');
        }

        return redirect()->route('pagos.index')
            ->with('success', 'Pago registrado correctamente.');
    }

    public function show(Pago $pago): View
    {
        $this->authorize('view', $pago);

        $pago->load(['alumno.gradoEscolar', 'formaPago']);

        return view('pagos.show', compact('pago'));
    }

    public function edit(Pago $pago): View
    {
        $this->authorize('update', $pago);

        $alumnos = Alumno::with('gradoEscolar')->orderBy('apellido_paterno')->get();
        $formasPago = FormaPago::active()->orderBy('nombre')->get();

        return view('pagos.edit', compact('pago', 'alumnos', 'formasPago'));
    }

    public function update(Request $request, Pago $pago): RedirectResponse
    {
        $this->authorize('update', $pago);

        $validated = $request->validate($this->reglas($pago), $this->mensajes());

        try {
            $pago->update($validated);
        } catch (QueryException) {
            return redirect()
                ->route('pagos.edit', $pago)
                ->withInput()
                ->with('error', 'No se pudo guardar: ya existe un pago de ese mes para el alumno seleccionado.');
        }

        return redirect()->route('pagos.index')
            ->with('success', 'Pago actualizado correctamente.');
    }

    public function destroy(Pago $pago): RedirectResponse
    {
        $this->authorize('delete', $pago);

        $pago->delete();

        return redirect()->route('pagos.index')
            ->with('success', 'Pago eliminado correctamente.');
    }

    public function exportPdf(Request $request)
    {
        $pagos = $this->filteredQuery($request)
            ->orderBy($this->sortField($request, $this->allowedSorts(), 'alumno_id'), $this->sortDirection($request))
            ->get();

        $pdf = Pdf::loadView('pagos.pdf', compact('pagos'))->setPaper('a4', 'landscape');

        return $pdf->download('pagos-'.now()->format('Y-m-d').'.pdf');
    }

    public function exportExcel(Request $request)
    {
        $query = $this->filteredQuery($request)
            ->orderBy($this->sortField($request, $this->allowedSorts(), 'alumno_id'), $this->sortDirection($request));

        return Excel::download(new PagoExport($query), 'pagos-'.now()->format('Y-m-d').'.xlsx');
    }

    public function precargar(): View
    {
        $mesActual = now()->format('Y-m');
        $mesSiguiente = now()->startOfMonth()->addMonthNoOverflow()->format('Y-m');

        $pagosSiguientes = $this->pagosDelMes($mesSiguiente);
        $alumnosConPagoSiguiente = $pagosSiguientes->pluck('alumno_id')->all();

        $todos = $this->pagosParaPrecargar();
        $alumnosConPagoActual = $todos
            ->where('mes', $mesActual)
            ->pluck('alumno_id')
            ->all();

        $pagosActuales = $todos
            ->where('mes', $mesActual)
            ->whereNotIn('alumno_id', $alumnosConPagoSiguiente)
            ->values();

        $pagosAnteriores = $todos
            ->where('mes', '!=', $mesActual)
            ->whereNotIn('alumno_id', $alumnosConPagoActual)
            ->whereNotIn('alumno_id', $alumnosConPagoSiguiente)
            ->values();

        $formasPago = FormaPago::active()->orderBy('nombre')->get();

        $etiquetaMesActual = Pago::mesLabel($mesActual);
        $etiquetaMesSiguiente = Pago::mesLabel($mesSiguiente);

        return view('pagos.precargar', compact(
            'mesActual',
            'mesSiguiente',
            'etiquetaMesActual',
            'etiquetaMesSiguiente',
            'pagosActuales',
            'pagosAnteriores',
            'pagosSiguientes',
            'formasPago',
        ));
    }

    public function precargarStore(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'seleccionados' => ['required', 'array', 'min:1'],
            'seleccionados.*' => ['exists:pagos,id'],
            'pagos' => ['required', 'array'],
            'pagos.*.mes' => ['required', 'regex:/^\d{4}-\d{2}$/'],
        ], [
            'seleccionados.required' => 'Selecciona al menos un pago para precargar.',
            'seleccionados.min' => 'Selecciona al menos un pago para precargar.',
            'pagos.required' => 'Faltan los datos de los pagos seleccionados.',
            'pagos.*.mes.required' => 'Indica el mes del pago.',
            'pagos.*.mes.regex' => 'El formato del mes es inválido.',
        ]);

        $seleccionados = array_map('intval', $validated['seleccionados']);
        $filas = (array) $request->input('pagos', []);
        $origenes = Pago::with('alumno')->whereIn('id', $seleccionados)->get()->keyBy('id');

        foreach ($seleccionados as $id) {
            $origen = $origenes->get($id);

            if ($origen === null) {
                continue;
            }

            $fila = array_intersect_key((array) ($filas[$id] ?? []), $this->reglasPrecarga());
            $validador = Validator::make($fila, array_intersect_key($this->reglasPrecarga(), $fila), $this->mensajes());

            if ($validador->fails()) {
                return redirect()
                    ->route('pagos.precargar')
                    ->withInput()
                    ->with('error', 'No se pudo precargar el pago de '.$origen->alumno->nombre_completo.': '.$validador->errors()->first());
            }
        }

        try {
            [$creados, $omitidos] = DB::transaction(function () use ($filas, $origenes, $seleccionados) {
                $creados = 0;
                $omitidos = [];

                foreach ($seleccionados as $id) {
                    $origen = $origenes->get($id);

                    if ($origen === null) {
                        continue;
                    }

                    $datos = $this->datosParaNuevoPago($origen, (array) ($filas[$id] ?? []));

                    if (Pago::where('alumno_id', $origen->alumno_id)->where('mes', $datos['mes'])->exists()) {
                        $omitidos[] = $origen->alumno->nombre_completo;

                        continue;
                    }

                    Pago::create($datos);
                    $creados++;
                }

                return [$creados, $omitidos];
            });
        } catch (QueryException) {
            return redirect()
                ->route('pagos.precargar')
                ->with('error', 'Ocurrió un error al guardar los pagos. Intenta nuevamente.');
        }

        if ($creados === 0) {
            return redirect()
                ->route('pagos.precargar')
                ->with('error', 'No se crearon pagos nuevos. Se omitieron '.count($omitidos).': '.implode(', ', $omitidos).'.');
        }

        $mensaje = "Se crearon {$creados} pagos.";

        if ($omitidos !== []) {
            $mensaje .= ' Se omitieron '.count($omitidos).': '.implode(', ', $omitidos).'.';
        }

        return redirect()->route('pagos.precargar')->with('success', $mensaje);
    }

    private function pagosDelMes(string $mes)
    {
        return Pago::with(['alumno.gradoEscolar', 'formaPago'])
            ->where('mes', $mes)
            ->get()
            ->sortBy(fn ($pago) => [$pago->alumno->apellido_paterno, $pago->alumno->nombre])
            ->values();
    }

    private function pagosParaPrecargar()
    {
        $meses = [
            now()->format('Y-m'),
            now()->startOfMonth()->subMonthNoOverflow()->format('Y-m'),
            now()->startOfMonth()->subMonthsNoOverflow(2)->format('Y-m'),
        ];

        return Pago::with(['alumno.gradoEscolar', 'formaPago'])
            ->whereIn('mes', $meses)
            ->get()
            ->sortByDesc('mes')
            ->unique('alumno_id')
            ->sortBy(fn ($pago) => [$pago->alumno->apellido_paterno, $pago->alumno->nombre])
            ->values();
    }

    private function reglasPrecarga(): array
    {
        return collect($this->reglas())->except('alumno_id')->all();
    }

    private function datosParaNuevoPago(Pago $origen, array $fila): array
    {
        $mesDestino = $fila['mes'] ?? $this->mesSiguienteDe($origen->mes);

        $datos = [
            'alumno_id' => $origen->alumno_id,
            'mes' => $mesDestino,
            'fecha' => $origen->fecha?->copy()->addMonthNoOverflow(),
            'entrada_8am' => $origen->entrada_8am,
            'pronto_pago' => $origen->pronto_pago,
            'pago_normal' => $origen->pago_normal,
            'talleres' => $origen->talleres,
            'lunch' => $origen->lunch,
            'cursos' => $origen->cursos,
            'fotos' => $origen->fotos,
            'horario_extendido' => $origen->horario_extendido,
            'inscripcion' => $origen->inscripcion,
            'reinscripcion' => $origen->reinscripcion,
            'materiales' => $origen->materiales,
            'natgeo' => $origen->natgeo,
            'entrevista' => $origen->entrevista,
            'forma_pago_id' => $origen->forma_pago_id,
        ];

        foreach (array_keys($this->reglasPrecarga()) as $campo) {
            if (! array_key_exists($campo, $fila)) {
                continue;
            }

            $valor = $fila[$campo];
            $datos[$campo] = ($valor === null || $valor === '') ? null : $valor;
        }

        return $datos;
    }

    private function mesSiguienteDe(string $mes): string
    {
        return Carbon::createFromFormat('Y-m', $mes)->startOfMonth()->addMonthNoOverflow()->format('Y-m');
    }

    private function filteredQuery(Request $request): Builder
    {
        $query = Pago::with(['alumno.gradoEscolar', 'alumno.sucursal', 'formaPago']);

        if ($request->filled('q')) {
            $query->search($request->input('q'));
        }

        if ($request->filled('mes')) {
            $query->where('pagos.mes', $request->input('mes'));
        }

        if ($request->filled('forma_pago_id')) {
            $query->where('pagos.forma_pago_id', $request->input('forma_pago_id'));
        }

        if ($request->filled('grado_escolar_id')) {
            $query->whereHas('alumno', fn ($q) => $q->where('alumnos.grado_escolar_id', $request->input('grado_escolar_id')));
        }

        if ($request->filled('sucursal_id')) {
            $query->whereHas('alumno', fn ($q) => $q->where('alumnos.sucursal_id', $request->input('sucursal_id')));
        }

        return $query;
    }

    private function allowedSorts(): array
    {
        return ['id', 'alumno_id', 'mes', 'fecha', 'entrada_8am', 'pronto_pago', 'pago_normal', 'talleres', 'lunch', 'cursos', 'fotos', 'horario_extendido', 'inscripcion', 'reinscripcion', 'materiales', 'natgeo', 'entrevista', 'forma_pago_id'];
    }

    private function reglas(?Pago $pago = null): array
    {
        return [
            'alumno_id' => [
                'required',
                'exists:alumnos,id',
                Rule::unique('pagos', 'alumno_id')
                    ->where(fn ($query) => $query->where('mes', (string) request()->input('mes')))
                    ->ignore($pago?->getKey()),
            ],
            'mes' => ['required', 'regex:/^\d{4}-\d{2}$/'],
            'fecha' => ['nullable', 'date'],
            'entrada_8am' => ['nullable', 'numeric', 'min:0'],
            'pronto_pago' => ['nullable', 'numeric', 'min:0'],
            'pago_normal' => ['nullable', 'numeric', 'min:0'],
            'talleres' => ['nullable', 'numeric', 'min:0'],
            'lunch' => ['nullable', 'numeric', 'min:0'],
            'cursos' => ['nullable', 'numeric', 'min:0'],
            'fotos' => ['nullable', 'numeric', 'min:0'],
            'horario_extendido' => ['nullable', 'numeric', 'min:0'],
            'inscripcion' => ['nullable', 'numeric', 'min:0'],
            'reinscripcion' => ['nullable', 'numeric', 'min:0'],
            'materiales' => ['nullable', 'numeric', 'min:0'],
            'natgeo' => ['nullable', 'numeric', 'min:0'],
            'entrevista' => ['nullable', 'numeric', 'min:0'],
            'forma_pago_id' => ['nullable', 'exists:formas_pago,id'],
        ];
    }

    private function mensajes(): array
    {
        return [
            'alumno_id.required' => 'Selecciona un alumno.',
            'alumno_id.unique' => 'Ya existe un pago de ese mes para el alumno seleccionado.',
            'mes.required' => 'Indica el mes del pago.',
            'mes.regex' => 'El formato del mes es inválido.',
        ];
    }
}
