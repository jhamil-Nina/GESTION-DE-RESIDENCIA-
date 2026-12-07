<?php

namespace App\Http\Controllers;

use App\Models\Habitacion;
use App\Models\Observacion;
use App\Models\RegistroResidencia;
use App\Models\Residencia;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ObservacionController extends Controller
{
    public function index(Request $request)
    {
        $buscar = $request->buscar;

        $observaciones = Observacion::with('habitacion.residencia')->withExists('registrosResidencia')
            ->when($buscar, function ($query, $buscar) {
                $query->where(function ($q) use ($buscar) {
                    $q->where('descripcion', 'like', "%{$buscar}%")
                        ->orWhereHas('habitacion', function ($h) use ($buscar) {
                            $h->where('numero', 'like', "%{$buscar}%");
                        });

                    if (ctype_digit((string) $buscar)) {
                        $q->orWhere('id', $buscar);
                    }
                });
            })
            ->get();

        return view('observacions.index', compact('observaciones', 'buscar'));
    }

    public function create()
    {
        $residencias = Residencia::orderBy('nombre')->get();

        $habitaciones = Habitacion::with('residencia')
            ->orderBy('numero')
            ->get();

        return view('observacions.create', compact(
            'residencias',
            'habitaciones'
        ));
    }

    public function store(Request $request)
    {
        $datos = $request->validate([
            'habitacion_id' => 'required|exists:habitacions,id',
            'descripcion' => 'required|string',
        ]);

        DB::transaction(function () use ($datos) {

            $fecha = today();

            $observacion = Observacion::create([
                'habitacion_id' => $datos['habitacion_id'],
                'descripcion' => $datos['descripcion'],
                'fecha' => $fecha,
                'estado' => 'Pendiente',
                'fecha_solucion' => null,
            ]);

            // Guarda el vínculo con las estancias vigentes en la fecha de la incidencia.
            $residentes = RegistroResidencia::vigenteEn($fecha->toDateString())
                ->where('habitacion_id', $datos['habitacion_id'])
                ->pluck('id')
                ->all();

            $observacion->registrosResidencia()->attach($residentes);
        });

        return redirect()->route('observacions.index')
            ->with('success', 'Observación registrada correctamente');
    }

    public function show(int $id)
    {
        $observacion = Observacion::with([
            'habitacion.residencia',
            'registrosResidencia.user',
        ])->findOrFail($id);

        return view('observacions.show', compact('observacion'));
    }

    public function edit(int $id)
    {
        $observacion = Observacion::findOrFail($id);

        $habitaciones = Habitacion::with('residencia')
            ->orderBy('numero')
            ->get();

        return view('observacions.edit', compact('observacion', 'habitaciones'));
    }

    public function update(Request $request, int $id)
    {
        $datos = $request->validate([
            'habitacion_id' => 'required|exists:habitacions,id',
            'descripcion' => 'required|string',
            'estado' => [
                'required',
                Rule::in([
                    'Pendiente',
                    'En reparación',
                    'Solucionado',
                ]),
            ],
        ]);

        $observacion = Observacion::findOrFail($id);

        // Mantener la habitación original para conservar el historial
        if ((int) $datos['habitacion_id'] !== (int) $observacion->habitacion_id) {
            return back()
                ->withErrors([
                    'habitacion_id' => 'No se puede cambiar la habitación de una observación existente.',
                ])
                ->withInput();
        }

        // Registrar automáticamente la fecha de solución
        if ($datos['estado'] === 'Solucionado') {
            if ($observacion->estado !== 'Solucionado'
                || $observacion->fecha_solucion === null) {
                $datos['fecha_solucion'] = now();
            }
        } else {
            $datos['fecha_solucion'] = null;
        }

        $observacion->update($datos);

        return redirect()->route('observacions.index')
            ->with('success', 'Observación actualizada correctamente');
    }

    public function destroy(int $id)
    {
        DB::transaction(function () use ($id) {
            $observacion = Observacion::lockForUpdate()->findOrFail($id);
            if ($observacion->registrosResidencia()->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'observacion' => 'No se puede eliminar esta observación porque está vinculada a contratos de residentes. Conserve el historial y actualice su estado cuando se solucione.',
                ]);
            }
            $observacion->delete();
        }, 3);

        return redirect()->route('observacions.index')
            ->with('success', 'Observación eliminada correctamente');
    }
}
