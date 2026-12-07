@extends('layouts.app')

@section('content')

@if($errors->any())
    <div role="alert" class="mb-4 rounded-lg bg-red-100 p-4 text-red-800">{{ $errors->first() }}</div>
@endif
@if(session('error'))
    <div role="alert" class="mb-4 rounded-lg bg-red-100 p-4 text-red-800">{{ session('error') }}</div>
@endif


<div class="max-w-6xl mx-auto">

    <!-- HEADER -->
    <div class="module-heading p-6 rounded-t-xl ">

        <h2 class="text-2xl font-bold flex items-center gap-2">
            📦 Lista de Categorías de Ocupación
        </h2>

        <p class="text-sm opacity-90">
            Administra las categorías de ocupación del sistema
        </p>

    </div>

    <!-- CARD -->
    <div class="bg-white p-6 rounded-b-xl shadow">

        <!-- MENSAJE -->
        @if(session('success'))

        <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded mb-4">
            {{ session('success') }}
        </div>

        @endif


        <!-- BUSCADOR -->
        <div class="flex justify-between items-center mb-6 gap-4">

            <!-- FORM -->
            <form
                method="GET"
                action="{{ route('categoria_ocupacions.index') }}"
                class="flex gap-2 w-2/3">

                
                <!-- INPUT -->
                <input
                    type="text"
                    name="buscar"
                    value="{{ $buscar ?? '' }}"
                    placeholder="Buscar por ID o nombre..."
                    class="w-full border border-gray-300 rounded-lg px-4 py-2 focus:outline-none focus:ring-2 ">

                <!-- BOTON -->
                <button
                    type="submit"
                    class="module-secondary px-5 py-2 rounded-lg">
                    Buscar
                </button>

            </form>

            <!-- NUEVO -->
            <a href="{{ route('categoria_ocupacions.create') }}"
                class="module-primary px-5 py-2 rounded-lg shadow">
                + Nueva Categoría
            </a>

        </div>


        <!-- TABLA -->
        <table class="w-full border rounded-lg overflow-hidden">

            <!-- CABECERA -->
            <thead class="bg-gray-100">

                <tr>

                    <th class="text-left px-4 py-3">
                        ID
                    </th>

                    <th class="text-left px-4 py-3">
                        Nombre
                    </th>

                    <th class="text-center px-4 py-3">
                        Acciones
                    </th>

                </tr>

            </thead>


            <!-- CUERPO -->
            <tbody>

                @forelse ($categorias as $categoria)

                <tr class="border-t hover:bg-gray-50">

                    <!-- ID -->
                    <td class="px-4 py-3">
                        {{ $categoria->id }}
                    </td>

                    <!-- NOMBRE -->
                    <td class="px-4 py-3">
                        • {{ $categoria->nombre }}
                    </td>

                    <!-- ACCIONES -->
                    <td class="px-4 py-3">

                        <div class="flex justify-center items-center gap-2">

                            <!-- VER -->
                            <a href="{{ route('categoria_ocupacions.show',$categoria->id) }}"
                                class="w-24 text-center module-secondary py-2 rounded-lg shadow">
                                Ver
                            </a>

                            <!-- EDITAR -->
                            <a href="{{ route('categoria_ocupacions.edit',$categoria->id) }}"
                                class="w-24 text-center module-accent py-2 rounded-lg shadow">
                                Editar
                            </a>

                            <!-- ELIMINAR -->
                            @include('components.accion-eliminar', ['accion' => route('categoria_ocupacions.destroy', $categoria), 'bloqueo' => ($categoria->users_exists || $categoria->registros_residencia_exists) ? 'No se puede eliminar esta categoría porque tiene usuarios o contratos relacionados.' : ''])

                        </div>

                    </td>

                </tr>

                @empty

                <tr>

                    <td colspan="3" class="text-center py-6 text-gray-500">
                        No se encontraron categorías
                    </td>

                </tr>

                @endforelse

            </tbody>

        </table>


        <!-- FOOTER -->
        <div class="mt-4 text-sm text-gray-500">

            Mostrando {{ $categorias->count() }} categorías

        </div>

    </div>

</div>

@endsection