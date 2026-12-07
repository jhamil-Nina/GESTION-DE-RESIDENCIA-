<?php

namespace App\Http\Controllers;

use App\Models\Habitacion;
use App\Models\Residencia;
use App\Models\TipoHabitacion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class HabitacionController extends Controller
{
    public function index(Request $request)
    {
        $buscar = $request->buscar;

        $residencias = Residencia::with(['habitacions' => function ($query) use ($buscar) {

            if ($buscar) {
                $query->where('numero', 'like', "%{$buscar}%");
            }

            $query->with('tipoHabitacion')->withExists(['registrosResidencia', 'observaciones', 'registrosResidencia as contratos_comprometidos_exists' => fn ($q) => $q->where(fn ($fechas) => $fechas->whereNull('fecha_salida')->orWhereDate('fecha_salida', '>', today()))])->orderBy('numero');
        }])->get();

        return view(
            'habitacions.index',
            compact('residencias', 'buscar')
        );
    }

    public function create()
    {
        $residencias = Residencia::where('activo', true)->get();
        $tipos = TipoHabitacion::orderBy('nombre')->get();

        return view('habitacions.create', compact('residencias', 'tipos'));
    }

    public function store(Request $request)
    {
        $this->guardar($request);

        return redirect()->route('habitacions.index')
            ->with('success', 'Habitación creada correctamente');
    }

    public function show(Request $request, int $id)
    {
        $habitacion = Habitacion::with(['residencia', 'tipoHabitacion'])
            ->findOrFail($id);

        // Usa las fechas del contrato: una compartida puede tener ocupantes y aún tener plazas libres.
        $ocupantes = $request->user()?->rol === 'admin'
            ? $habitacion->registrosResidencia()
                ->vigenteEn(today()->toDateString())
                ->with('user:id,name')
                ->orderBy('fecha_ingreso')
                ->get(['user_id'])
                ->unique('user_id')
                ->pluck('user.name')
                ->filter()
            : null;

        return view('habitacions.show', compact('habitacion', 'ocupantes'));
    }

    public function edit(int $id)
    {
        $habitacion = Habitacion::findOrFail($id);

        $residencias = Residencia::all();
        $tipos = TipoHabitacion::orderBy('nombre')->get();

        return view('habitacions.edit', compact('habitacion', 'residencias', 'tipos'));
    }

    public function update(Request $request, int $id)
    {
        $this->guardar($request, $id);

        return redirect()->route('habitacions.index')
            ->with('success', 'Habitación actualizada correctamente');
    }

    private function guardar(Request $request, ?int $id = null): void
    {
        $datos = $request->validate([
            'numero' => 'required|string|max:50',
            'capacidad' => 'required|integer|min:1',
            'residencia_id' => 'required|exists:residencias,id',
            'tipo_habitacion_id' => 'required|exists:tipos_habitacion,id',
        ]);

        DB::transaction(function () use ($datos, $id) {
            // Comparte el bloqueo de residencia con la edición de sus límites.
            $residencia = Residencia::lockForUpdate()->findOrFail($datos['residencia_id']);
            $habitacion = $id === null ? new Habitacion : Habitacion::lockForUpdate()->findOrFail($id);
            if (! $residencia->activo && (! $habitacion->exists || $habitacion->residencia_id !== $residencia->id)) {
                throw ValidationException::withMessages([
                    'residencia_id' => 'No se pueden asignar habitaciones a una residencia inactiva.',
                ]);
            }
            $otras = $residencia->habitacions();

            if ($habitacion->exists) {
                $otras->whereKeyNot($habitacion->id);
            }

            $uso = $otras->selectRaw('COUNT(*) AS habitaciones, COALESCE(SUM(capacidad), 0) AS plazas')->first();

            if ($residencia->max_habitaciones !== null && $uso->habitaciones >= $residencia->max_habitaciones) {
                throw ValidationException::withMessages([
                    'residencia_id' => 'La residencia alcanzó su máximo de habitaciones.',
                ]);
            }

            if ($uso->plazas + $datos['capacidad'] > $residencia->capacidad) {
                throw ValidationException::withMessages([
                    'capacidad' => 'La suma de plazas supera la capacidad de la residencia.',
                ]);
            }

            if (TipoHabitacion::sharedLock()->find($datos['tipo_habitacion_id']) === null) {
                throw ValidationException::withMessages([
                    'tipo_habitacion_id' => 'El tipo seleccionado ya no está disponible.',
                ]);
            }

            $habitacion->fill($datos)->save();
        }, 3);
    }

    public function estado(int $id)
    {
        $mensaje = app(\App\Services\EstadoRegistroService::class)->cambiar(Habitacion::findOrFail($id));
        return redirect()->route('habitacions.index')->with('success', $mensaje);
    }

    public function destroy(Request $request, int $id)
    {
        $habitacion = Habitacion::findOrFail($id);

        $mensaje = app(\App\Services\EstadoRegistroService::class)->cambiar($habitacion, true, $request->boolean('confirmar_desactivacion'));

        return redirect()->route('habitacions.index')
            ->with('success', $mensaje);
    }
}
