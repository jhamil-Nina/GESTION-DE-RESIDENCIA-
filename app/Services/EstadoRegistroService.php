<?php

namespace App\Services;

use App\Models\Habitacion;
use App\Models\RegistroResidencia;
use App\Models\Residencia;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EstadoRegistroService
{
    public function cambiar(Model $modelo, bool $eliminar = false, bool $confirmarDesactivacion = false): string
    {
        return DB::transaction(function () use ($modelo, $eliminar, $confirmarDesactivacion) {
            $registro = $modelo->newQuery()->lockForUpdate()->findOrFail($modelo->getKey());
            if ($registro instanceof User && $registro->id === auth()->id()) {
                throw ValidationException::withMessages(['estado' => 'No puede retirar su propia cuenta administrativa.']);
            }
            $historial = match (true) {
                $registro instanceof User => $registro->registrosResidencia()->exists() || $registro->antecedentes()->exists(),
                $registro instanceof Habitacion => $registro->registrosResidencia()->exists() || $registro->observaciones()->exists(),
                $registro instanceof Residencia => $registro->habitacions()->exists(),
            };
            if ($eliminar && ! $historial) {
                $registro->delete();

                return 'Registro eliminado correctamente.';
            }
            if ($eliminar && $historial && ! $confirmarDesactivacion) {
                throw ValidationException::withMessages(['estado' => 'Este registro tiene datos relacionados y no puede eliminarse. Pulse Eliminar nuevamente para confirmar su desactivación.']);
            }
            if ($eliminar && ! $registro->activo) {
                return 'El registro ya está inactivo. Su historial se conserva.';
            }
            $activar = ! $eliminar && ! $registro->activo;
            if (! $activar) {
                // Incluye reservas futuras para no retirar recursos ya comprometidos.
                $contratos = RegistroResidencia::where(fn ($q) => $q->whereNull('fecha_salida')->orWhereDate('fecha_salida', '>', today()));
                match (true) {
                    $registro instanceof User => $contratos->where('user_id', $registro->id),
                    $registro instanceof Habitacion => $contratos->where('habitacion_id', $registro->id),
                    $registro instanceof Residencia => $contratos->whereHas('habitacion', fn ($q) => $q->where('residencia_id', $registro->id)),
                };
                if ($contratos->exists()) {
                    throw ValidationException::withMessages(['estado' => 'Primero resuelva los contratos vigentes o futuros antes de desactivar este registro.']);
                }
            } elseif ($registro instanceof Habitacion && ! $registro->residencia->activo) {
                throw ValidationException::withMessages(['estado' => 'Primero reactive la residencia de esta habitación.']);
            }
            $registro->update(['activo' => $activar]);

            return $activar ? 'Registro reactivado correctamente.' : 'Registro desactivado. El historial se conserva.';
        }, 3);
    }
}
