<form action="{{ $accion }}" method="POST"
      data-bloqueo="{{ $bloqueo ?? '' }}" data-advertencia="{{ $advertencia ?? '¿Desea eliminar definitivamente este registro? Esta acción no se puede deshacer.' }}"
      onsubmit="if (this.dataset.bloqueo) { alert(this.dataset.bloqueo); return false; } return confirm(this.dataset.advertencia);">
    @csrf
    @method('DELETE')
    @if($desactivar ?? false)
        <input type="hidden" name="confirmar_desactivacion" value="1">
    @endif
    <button type="submit" class="module-danger px-4 py-2 rounded-lg shadow text-sm font-medium">Eliminar</button>
</form>
