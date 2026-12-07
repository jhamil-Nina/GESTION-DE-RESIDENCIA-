<?php

namespace App\Http\Controllers;

use App\Models\Residencia;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ResidenciaController extends Controller
{
    public function index(Request $request)
    {
        $buscar = $request->buscar;

        $residencias = Residencia::query()->withExists(['habitacions', 'habitacions as contratos_comprometidos_exists' => fn ($q) => $q->whereHas('registrosResidencia', fn ($contratos) => $contratos->where(fn ($fechas) => $fechas->whereNull('fecha_salida')->orWhereDate('fecha_salida', '>', today())))])

            // Buscar por nombre  dirección   id
            ->when($buscar, function ($query, $buscar) {

                $query->where('nombre', 'like', "%{$buscar}%")
                    ->orWhere('direccion', 'like', "%{$buscar}%")
                    ->orWhere('id', $buscar);
            })

            ->get();

        return view('residencias.index', compact('residencias', 'buscar'));
    }

    public function create()
    {
        return view('residencias.create');
    }

    public function store(Request $request)
    {
        $datos = $this->validar($request);

        Residencia::create($datos);

        return redirect()->route('residencias.index')
            ->with('success', 'Residencia creada correctamente');
    }

    public function show(int $id)
    {
        $residencia = Residencia::findOrFail($id);

        return view('residencias.show', compact('residencia'));
    }

    public function edit(int $id)
    {
        $residencia = Residencia::findOrFail($id);

        return view('residencias.edit', compact('residencia'));
    }

    public function update(Request $request, int $id)
    {
        $datos = $this->validar($request);

        DB::transaction(function () use ($id, $datos) {
            $residencia = Residencia::lockForUpdate()->findOrFail($id);
            $uso = $residencia->habitacions()
                ->selectRaw('COUNT(*) AS habitaciones, COALESCE(SUM(capacidad), 0) AS plazas')->first();

            if ($uso->habitaciones > $datos['max_habitaciones']) {
                throw ValidationException::withMessages([
                    'max_habitaciones' => 'El máximo debe cubrir las habitaciones ya registradas.',
                ]);
            }

            if ($uso->plazas > $datos['capacidad']) {
                throw ValidationException::withMessages([
                    'capacidad' => 'La capacidad debe cubrir las plazas de las habitaciones registradas.',
                ]);
            }

            $residencia->update($datos);
        }, 3);

        return redirect()->route('residencias.index')
            ->with('success', 'Residencia actualizada correctamente');
    }

    public function estado(int $id)
    {
        $mensaje = app(\App\Services\EstadoRegistroService::class)->cambiar(Residencia::findOrFail($id));
        return redirect()->route('residencias.index')->with('success', $mensaje);
    }

    public function destroy(Request $request, int $id)
    {
        $residencia = Residencia::findOrFail($id);

        $mensaje = app(\App\Services\EstadoRegistroService::class)->cambiar($residencia, true, $request->boolean('confirmar_desactivacion'));

        return redirect()->route('residencias.index')
            ->with('success', $mensaje);
    }

    private function validar(Request $request): array
    {
        return $request->validate([
            'nombre' => 'required|string|max:255',
            'direccion' => 'required|string|max:255',
            'capacidad' => 'required|integer|min:1',
            'max_habitaciones' => 'required|integer|min:1|max:2147483647',
        ]);
    }
}
