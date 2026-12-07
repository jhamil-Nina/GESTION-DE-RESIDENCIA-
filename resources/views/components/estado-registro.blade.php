@php
    $tieneHistorial = $registro->registros_residencia_exists
        || $registro->antecedentes_exists
        || $registro->observaciones_exists
        || $registro->habitacions_exists;
    $bloqueo = ($registro->contratos_comprometidos_exists ?? false)
        ? 'No puede eliminar ni desactivar este registro porque tiene contratos vigentes o futuros. Primero debe resolver esas estancias.' : '';
    if ($modulo === 'users' && $registro->id === auth()->id()) {
        $bloqueo = 'No puede eliminar ni desactivar su propia cuenta administrativa.';
    }
    $advertencia = $tieneHistorial
        ? 'Este registro tiene datos relacionados y no puede eliminarse. Puede desactivarlo para conservar su historial. ¿Desea desactivarlo?'
        : '¿Desea eliminar definitivamente este registro? Esta acción no se puede deshacer.';
@endphp

@if(! $registro->activo)
    <span class="text-sm text-red-700">Inactivo</span>
    <form action="{{ route($modulo.'.estado', $registro->id) }}" method="POST">
        @csrf
        @method('PATCH')
        <button type="submit" class="module-secondary px-3 py-2 rounded-lg">Reactivar</button>
    </form>
@endif

@if($registro->activo || ! $tieneHistorial)
    @include('components.accion-eliminar', [
        'accion' => route($modulo.'.destroy', $registro->id),
        'bloqueo' => $bloqueo,
        'advertencia' => $advertencia,
        'desactivar' => $tieneHistorial,
    ])
@endif
