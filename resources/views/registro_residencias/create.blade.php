@extends('layouts.app')

@section('content')

<div class="max-w-3xl mx-auto">

    <div class="module-heading p-6 rounded-t-xl ">

        <h2 class="text-2xl font-bold">
            ➕ Nuevo Registro de Residencia
        </h2>

    </div>

    <div class="bg-white p-6 rounded-b-xl shadow">

        @if(session('error'))

        <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded-lg mb-4">

            <strong>Error:</strong>
            {{ session('error') }}

        </div>

        @endif

        <form action="{{ route('registro_residencias.store') }}" method="POST">

            @csrf

            <!-- USUARIO -->
            <div class="mb-4">

                <label class="font-semibold block mb-2">Residente</label>

                <select name="user_id" class="w-full border rounded-lg px-4 py-2">

                    <option value="">{{ $users->isEmpty() ? 'No hay residentes sin contrato vigente' : 'Seleccione un residente' }}</option>

                    @foreach($users as $user)

                    <option
                        value="{{ $user->id }}"
                        data-categoria-id="{{ $user->categoria_ocupacion_id }}"
                        data-categoria="{{ $user->categoriaOcupacion->nombre ?? '' }}"
                        @selected(old('user_id') == $user->id)>

                        {{ $user->name }}

                    </option>

                    @endforeach

                </select>

            </div>

            <div class="mb-4">

                <label for="residencia_id" class="font-semibold block mb-2">
                    Residencia
                </label>

                <select
                    id="residencia_id"
                    class="w-full border rounded-lg px-4 py-2">

                    <option value="">
                        Seleccione una residencia
                    </option>

                    @foreach($residencias as $residencia)

                    <option value="{{ $residencia->id }}">
                        {{ $residencia->nombre }}
                    </option>

                    @endforeach

                </select>

            </div>



            <div class="mb-4">
                <label for="tipo_habitacion_id" class="font-semibold block mb-2">Tipo de habitación</label>
                <select id="tipo_habitacion_id" disabled class="w-full border rounded-lg px-4 py-2">
                    <option value="">Seleccione primero una residencia</option>
                </select>
            </div>

            <!-- HABITACION -->
            <div class="mb-4">

                <label for="habitacion_id" class="font-semibold block mb-2">
                    Habitación
                </label>

                <select
                    name="habitacion_id"
                    id="habitacion_id"
                    required
                    class="w-full border rounded-lg px-4 py-2">

                    <option value="">Seleccione una habitación</option>

                    @foreach($habitacions as $habitacion)

                        <option
                            value="{{ $habitacion->id }}"
                            data-residencia="{{ $habitacion->residencia_id }}"
                            data-tipo="{{ $habitacion->tipo_habitacion_id ?? 'sin-tipo' }}"
                            data-nombre-tipo="{{ $habitacion->tipoHabitacion?->nombre ?? 'Sin tipo asignado' }}"
                            data-precio="{{ $habitacion->costo_mensual }}"
                            @selected(old('habitacion_id') == $habitacion->id)>

                            Habitación {{ $habitacion->numero }}

                        </option>

                    @endforeach

                </select>

                @error('habitacion_id')
                    <p class="text-red-500 text-sm mt-1">{{ $message }}</p>
                @enderror

            </div>


            <!-- CATEGORIA -->
            <div class="mb-4">

                <label class="font-semibold block mb-2">Categoría</label>

                <div class="mb-4">

                    <input
                        type="text"
                        id="categoria_nombre"
                        class="w-full border rounded-lg px-4 py-2 bg-gray-100"
                        readonly>

                    <input
                        type="hidden"
                        name="categoria_ocupacion_id"
                        id="categoria_id">

                </div>

            </div>



        {{-- FECHA DE INGRESO --}}
        <div class="mb-4">
            <label class="font-semibold block mb-2">
                Fecha de Ingreso
            </label>

            <input
                type="date"
                name="fecha_ingreso"
                id="fecha_ingreso"
                value="{{ old('fecha_ingreso') }}"
                required
                class="w-full border rounded-lg px-4 py-2">

            @error('fecha_ingreso')
                <p class="text-red-500 text-sm mt-1">{{ $message }}</p>
            @enderror
        </div>

        {{-- CANTIDAD DE MESES --}}
        <div class="mb-4">
            <label class="font-semibold block mb-2">
                Cantidad de Meses
            </label>

            <input
                type="number"
                name="cantidad_meses"
                id="cantidad_meses"
                min="1"
                step="1"
                value="{{ old('cantidad_meses', 1) }}"
                required
                class="w-full border rounded-lg px-4 py-2">

            @error('cantidad_meses')
                <p class="text-red-500 text-sm mt-1">{{ $message }}</p>
            @enderror
        </div>

        {{-- RESUMEN DEL COSTO --}}
        <div class="mb-6 bg-green-50 border border-green-200 rounded-lg p-4">

            <h3 class="font-semibold text-green-800 mb-3">
                Resumen del Registro
            </h3>

            <div class="space-y-2 text-sm text-gray-700">

                <p>
                    <strong>Fecha de finalización:</strong>
                    <span id="fecha_fin_calculada">—</span>
                </p>

                <p>
                    <strong>Precio mensual:</strong>
                    Bs <span id="precio_mensual">0.00</span>
                </p>

                <p>
                    <strong>Meses contratados:</strong>
                    <span id="meses_resumen">1</span>
                </p>

                <p class="text-lg font-bold text-green-700">
                    Total a pagar:
                    Bs <span id="monto_total">0.00</span>
                </p>

            </div>

        </div>



            <div class="flex justify-end gap-3">

                <a href="{{ route('registro_residencias.index') }}"
                    class="module-secondary px-5 py-2 rounded-lg">

                    Cancelar

                </a>

                <button
                    class="module-primary px-5 py-2 rounded-lg">

                    Guardar

                </button>

            </div>

        </form>

    </div>

</div>

<script src="{{ asset('js/registro-residencia.js') }}" defer></script>

@endsection
