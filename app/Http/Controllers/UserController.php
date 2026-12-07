<?php

namespace App\Http\Controllers;

use App\Models\CategoriaOcupacion;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $buscar = $request->buscar;

        $users = User::with('categoriaOcupacion')->withExists(['registrosResidencia', 'antecedentes', 'registrosResidencia as contratos_comprometidos_exists' => fn ($q) => $q->where(fn ($fechas) => $fechas->whereNull('fecha_salida')->orWhereDate('fecha_salida', '>', today()))])

            ->when($buscar, function ($query, $buscar) {

                $query->where('name', 'like', "%{$buscar}%")
                    ->orWhere('ci', 'like', "%{$buscar}%")
                    ->orWhere('email', 'like', "%{$buscar}%");
            })

            ->get();

        return view('users.index', compact('users', 'buscar'));
    }

    public function create()
    {
        $categorias = CategoriaOcupacion::all();

        return view('users.create', compact('categorias'));
    }

    public function store(Request $request)
    {
        User::create($this->validar($request));

        return redirect()->route('users.index')
            ->with('success', 'Usuario creado correctamente');
    }

    public function show(int $id)
    {
        $user = User::with('categoriaOcupacion')->withExists(['registrosResidencia', 'antecedentes', 'registrosResidencia as contratos_comprometidos_exists' => fn ($q) => $q->where(fn ($fechas) => $fechas->whereNull('fecha_salida')->orWhereDate('fecha_salida', '>', today()))])
            ->findOrFail($id);

        return view('users.show', compact('user'));
    }

    public function edit(int $id)
    {
        $user = User::findOrFail($id);

        $categorias = CategoriaOcupacion::all();

        return view('users.edit', compact('user', 'categorias'));
    }

    public function update(Request $request, int $id)
    {
        $datos = $this->validar($request, $id);
        User::findOrFail($id)->update($datos);

        return redirect()->route('users.index')
            ->with('success', 'Usuario actualizado correctamente');
    }

    public function estado(int $id)
    {
        $mensaje = app(\App\Services\EstadoRegistroService::class)->cambiar(User::findOrFail($id));
        return redirect()->route('users.index')->with('success', $mensaje);
    }

    public function destroy(Request $request, int $id)
    {
        $user = User::findOrFail($id);

        $mensaje = app(\App\Services\EstadoRegistroService::class)->cambiar($user, true, $request->boolean('confirmar_desactivacion'));

        return redirect()->route('users.index')
            ->with('success', $mensaje);
    }

    private function validar(Request $request, ?int $id = null): array
    {
        $ciUnico = Rule::unique('users', 'ci');
        $correoUnico = Rule::unique('users', 'email');

        if ($id !== null) {
            $ciUnico->ignore($id);
            $correoUnico->ignore($id);
        }

        $reglas = [
            'name' => 'required|string|max:255',
            'ci' => ['nullable', 'string', 'max:50', $ciUnico],
            'email' => ['required', 'email', $correoUnico],
            'telefono' => 'nullable|string|max:50',
            'direccion' => 'nullable|string|max:255',
            'categoria_ocupacion_id' => 'nullable|exists:categoria_ocupacions,id',
            'rol' => 'required|in:admin,residente',
        ];

        // El perfil administrativo se edita sin cambiar la contraseña.
        if ($id === null) {
            $reglas['password'] = 'required|string|min:6';
        }

        return $request->validate($reglas) + array_fill_keys(
            ['ci', 'telefono', 'direccion', 'categoria_ocupacion_id'],
            null,
        );
    }
}
