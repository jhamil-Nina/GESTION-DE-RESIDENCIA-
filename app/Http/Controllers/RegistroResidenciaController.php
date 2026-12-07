<?php

namespace App\Http\Controllers;

use App\Models\Antecedente;
use App\Models\Habitacion;
use App\Models\RegistroResidencia;
use App\Models\Residencia;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RegistroResidenciaController extends Controller
{
    public function index(Request $request)
    {
        $buscar = $request->buscar;

        $registro_residencias = RegistroResidencia::with([
            'user',
            'habitacion',
            'categoriaOcupacion',
        ])->withExists(['pagos', 'mensualidades', 'observaciones'])
            ->when($buscar, function ($query, $buscar) {
                $query->whereHas('user', function ($q) use ($buscar) {
                    $q->where('name', 'like', "%$buscar%");
                });
            })

            ->get();

        return view('registro_residencias.index', compact(
            'registro_residencias',
            'buscar'
        ));
    }

    public function create()
    {
        $hoy = today()->toDateString();
        $users = User::with('categoriaOcupacion')
            ->where('rol', 'residente')->where('activo', true)
            ->whereDoesntHave('registrosResidencia', fn ($consulta) => $consulta->vigenteEn($hoy))
            ->orderBy('name')
            ->get();

        $residencias = Residencia::where('activo', true)->get();

        // Una habitación compartida sigue disponible mientras tenga alguna plaza libre.
        $ocupacionActual = RegistroResidencia::vigenteEn($hoy)
            ->whereColumn('registro_residencias.habitacion_id', 'habitacions.id')
            ->selectRaw('COUNT(*)');
        $habitacions = Habitacion::with(['residencia', 'tipoHabitacion'])->where('activo', true)->whereHas('residencia', fn ($q) => $q->where('activo', true))
            ->where('capacidad', '>', $ocupacionActual)
            ->get();

        return view('registro_residencias.create', compact(
            'users',
            'residencias',
            'habitacions'
        ));
    }

    public function store(Request $request)
    {
        $datos = $request->validate([
            'user_id' => 'required|exists:users,id',
            'habitacion_id' => 'required|exists:habitacions,id',
            'categoria_ocupacion_id' => 'required|exists:categoria_ocupacions,id',
            'fecha_ingreso' => 'required|date',
            'cantidad_meses' => 'required|integer|min:1|max:120',
        ]);

        // Verificar antecedentes
        $tieneAntecedente = Antecedente::where(
            'user_id',
            $datos['user_id']
        )->exists();

        if ($tieneAntecedente) {
            return back()
                ->withInput()
                ->with('error', 'Este residente tiene antecedentes y no puede registrarse.');
        }

        // Calcular el período contratado
        $fechaIngreso = Carbon::parse($datos['fecha_ingreso'])->startOfDay();

        $fechaSalida = $fechaIngreso->copy()->addMonthsNoOverflow((int) $datos['cantidad_meses']);

        DB::transaction(function () use ($datos, $fechaIngreso, $fechaSalida) {

            // Bloquear la habitación durante la validación y el registro
            $habitacion = Habitacion::whereKey($datos['habitacion_id'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($habitacion->capacidad < 1) {
                throw ValidationException::withMessages([
                    'habitacion_id' => 'La habitación no tiene una capacidad válida.',
                ]);
            }

            // Serializa las asignaciones del mismo residente entre habitaciones distintas.
            User::lockForUpdate()->findOrFail($datos['user_id']);
            $this->validarEstancia($habitacion, (int) $datos['user_id'], $fechaIngreso, $fechaSalida);

            // Obtener el precio desde la base de datos
            $precioMensual = $habitacion->costo_mensual;

            if ($precioMensual <= 0) {
                throw ValidationException::withMessages([
                    'habitacion_id' => 'La habitación debe tener un costo mensual mayor a cero.',
                ]);
            }

            $montoTotal = round(
                $precioMensual * $datos['cantidad_meses'],
                2
            );

            // Crear registro de residencia
            $registro = RegistroResidencia::create([
                'user_id' => $datos['user_id'],
                'habitacion_id' => $habitacion->id,
                'categoria_ocupacion_id' => $datos['categoria_ocupacion_id'],
                'fecha_ingreso' => $fechaIngreso->toDateString(),
                'fecha_salida' => $fechaSalida->toDateString(),
                'cantidad_meses' => $datos['cantidad_meses'],
                'precio_mensual' => $precioMensual,
                'monto_total' => $montoTotal,
            ]);

            $this->generarMensualidades($registro);
            $this->actualizarEstadoHabitacion($habitacion);
        }, 3);

        return redirect()
            ->route('registro_residencias.index')
            ->with(
                'success',
                'Registro creado correctamente. Se generaron las mensualidades pendientes.'
            );
    }

    public function show(string $id)
    {
        $registro = RegistroResidencia::with([
            'user',
            'habitacion',
            'categoriaOcupacion',
        ])->findOrFail($id);

        return view('registro_residencias.show', compact('registro'));
    }

    public function edit(string $id)
    {
        $registro = RegistroResidencia::with(['mensualidades', 'user', 'habitacion'])->findOrFail($id);

        $tienePagos = $registro->tienePagosRegistrados();

        return view('registro_residencias.edit', compact(
            'registro',
            'tienePagos'
        ));
    }

    public function update(Request $request, string $id)
    {
        $registro = RegistroResidencia::findOrFail($id);

        // Bloquear cualquier modificación de contratos con pagos
        if ($registro->tienePagosRegistrados()) {
            return back()->with(
                'error',
                'Este contrato tiene pagos registrados y no puede modificarse.'
            );
        }

        $datos = $request->validate([
            'fecha_ingreso' => 'required|date',
            'cantidad_meses' => 'required|integer|min:1|max:120',
        ]);

        $fechaIngreso = Carbon::parse($datos['fecha_ingreso'])->startOfDay();

        $fechaSalida = $fechaIngreso->copy()->addMonthsNoOverflow((int) $datos['cantidad_meses']);

        DB::transaction(function () use ($registro, $datos, $fechaIngreso, $fechaSalida) {

            // Bloquear habitación para evitar registros simultáneos
            $habitacion = Habitacion::whereKey($registro->habitacion_id)
                ->lockForUpdate()
                ->firstOrFail();

            // Comparte el bloqueo que utiliza el registro de pagos.
            $registro = RegistroResidencia::lockForUpdate()->findOrFail($registro->id);
            User::lockForUpdate()->findOrFail($registro->user_id);

            if ($registro->tienePagosRegistrados()) {
                throw ValidationException::withMessages([
                    'cantidad_meses' => 'El contrato ya tiene pagos registrados.',
                ]);
            }

            $this->validarEstancia($habitacion, (int) $registro->user_id, $fechaIngreso, $fechaSalida, $registro->id);

            // Conservar el precio original del contrato
            $precioMensual = $registro->precio_mensual;

            if ($precioMensual === null || $precioMensual <= 0) {
                throw ValidationException::withMessages([
                    'cantidad_meses' => 'Este contrato no tiene un precio mensual válido.',
                ]);
            }

            $montoTotal = round(
                $precioMensual * $datos['cantidad_meses'],
                2
            );

            // Actualizar contrato
            $registro->update([
                'fecha_ingreso' => $fechaIngreso->toDateString(),
                'fecha_salida' => $fechaSalida->toDateString(),
                'cantidad_meses' => $datos['cantidad_meses'],
                'monto_total' => $montoTotal,
            ]);

            $registro->mensualidades()->delete();
            $this->generarMensualidades($registro);
            $this->actualizarEstadoHabitacion($habitacion);
        }, 3);

        return redirect()
            ->route('registro_residencias.index')
            ->with('success', 'Contrato actualizado y mensualidades regeneradas correctamente.');
    }

    public function destroy(string $id)
    {
        DB::transaction(function () use ($id) {

            $registro = RegistroResidencia::findOrFail($id);

            // Bloquear la habitación durante la operación
            $habitacion = Habitacion::whereKey($registro->habitacion_id)
                ->lockForUpdate()
                ->firstOrFail();

            // Volver a consultar el registro dentro del bloqueo
            $registro = RegistroResidencia::whereKey($id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($registro->fecha_salida === null || $registro->fecha_salida->isAfter(today())) {
                throw ValidationException::withMessages([
                    'registro' => 'No se puede eliminar un contrato vigente o futuro. Primero debe resolver o finalizar la estancia.',
                ]);
            }

            if ($registro->tienePagosRegistrados()) {
                throw ValidationException::withMessages([
                    'registro' => 'No se puede eliminar este contrato porque tiene pagos registrados.',
                ]);
            }

            if ($registro->mensualidades()->exists() || $registro->observaciones()->exists()) {
                throw ValidationException::withMessages([
                    'registro' => 'No se puede eliminar este contrato porque tiene mensualidades u observaciones relacionadas. Debe conservarse su historial.',
                ]);
            }

            // Eliminar contrato
            $registro->delete();

            // Actualizar disponibilidad de la habitación
            $this->actualizarEstadoHabitacion($habitacion);

        }, 3);

        return redirect()
            ->route('registro_residencias.index')
            ->with('success', 'Registro de residencia eliminado correctamente.');
    }

    private function validarEstancia(
        Habitacion $habitacion,
        int $usuarioId,
        Carbon $fechaIngreso,
        Carbon $fechaSalida,
        ?int $contratoId = null,
    ): void {
        if (! $habitacion->activo || ! Residencia::lockForUpdate()->findOrFail($habitacion->residencia_id)->activo || ! User::findOrFail($usuarioId)->activo) {
            throw ValidationException::withMessages(['habitacion_id' => 'El residente, la habitación y la residencia deben estar activos.']);
        }
        $inicio = $fechaIngreso->toDateString();
        $fin = $fechaSalida->toDateString();

        $estancias = RegistroResidencia::seSuperpone($inicio, $fin)
            ->when($contratoId !== null, fn ($consulta) => $consulta->whereKeyNot($contratoId));

        if ((clone $estancias)->where('user_id', $usuarioId)->exists()) {
            $campo = $contratoId === null ? 'user_id' : 'fecha_ingreso';
            $mensaje = $contratoId === null
                ? 'El residente ya tiene un registro que coincide con este período.'
                : 'El residente ya tiene otro contrato durante este período.';

            throw ValidationException::withMessages([$campo => $mensaje]);
        }

        $registros = $estancias->where('habitacion_id', $habitacion->id)
            ->get(['fecha_ingreso', 'fecha_salida']);

        // Las entradas y salidas del mismo día se compensan antes de calcular el pico de ocupación.
        $cambios = [];
        foreach ($registros as $registro) {
            $entrada = max($registro->fecha_ingreso->toDateString(), $inicio);
            $salida = min($registro->fecha_salida?->toDateString() ?? $fin, $fin);
            $cambios[$entrada] = ($cambios[$entrada] ?? 0) + 1;
            $cambios[$salida] = ($cambios[$salida] ?? 0) - 1;
        }

        ksort($cambios);
        $ocupantes = 0;
        foreach ($cambios as $cambio) {
            $ocupantes += $cambio;
            if ($ocupantes >= $habitacion->capacidad) {
                $campo = $contratoId === null ? 'habitacion_id' : 'fecha_ingreso';
                $mensaje = $contratoId === null
                    ? 'La habitación no tiene capacidad suficiente durante todo el período solicitado.'
                    : 'La habitación no tiene capacidad suficiente durante el período solicitado.';

                throw ValidationException::withMessages([$campo => $mensaje]);
            }
        }
    }

    private function generarMensualidades(RegistroResidencia $registro): void
    {
        $mensualidades = [];
        $ahora = now();

        // Ancla cada cuota al inicio original para conservar el día de pago después de meses cortos.
        for ($mes = 0; $mes < $registro->cantidad_meses; $mes++) {
            $mensualidades[] = [
                'registro_residencia_id' => $registro->id,
                'numero_mes' => $mes + 1,
                'fecha_inicio' => $registro->fecha_ingreso->copy()->addMonthsNoOverflow($mes)->toDateString(),
                'fecha_fin' => $registro->fecha_ingreso->copy()->addMonthsNoOverflow($mes + 1)->toDateString(),
                'monto' => $registro->precio_mensual,
                'estado' => 'Pendiente',
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ];
        }

        $registro->mensualidades()->insert($mensualidades);
    }

    private function actualizarEstadoHabitacion(Habitacion $habitacion): void
    {
        $ocupantesActuales = RegistroResidencia::where(
            'habitacion_id',
            $habitacion->id
        )
            ->where(function ($query) {
                $query->whereNull('fecha_salida')
                    ->orWhere('fecha_salida', '>=', now()->toDateString());
            })
            ->count();

        $habitacion->estado = $ocupantesActuales >= $habitacion->capacidad
            ? 'Ocupada'
            : 'Disponible';

        $habitacion->save();
    }
}
