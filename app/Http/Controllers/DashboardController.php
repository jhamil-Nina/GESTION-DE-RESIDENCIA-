<?php

namespace App\Http\Controllers;

use App\Models\Habitacion;
use App\Models\Mensualidad;
use App\Models\Observacion;
use App\Models\Pago;
use App\Models\RegistroResidencia;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $hoy = today()->toDateString();

        $usuarios = User::count();
        $habitaciones = Habitacion::count();

        // Cuenta cada habitación y cada residente una sola vez, aunque existan varios contratos.
        $ocupacion = RegistroResidencia::vigenteEn($hoy)
            ->selectRaw('COUNT(DISTINCT user_id) AS residentes, COUNT(DISTINCT habitacion_id) AS habitaciones')
            ->first();
        $residentesActivos = (int) $ocupacion->residentes;
        $habitacionesOcupadas = (int) $ocupacion->habitaciones;
        $habitacionesDisponibles = max(0, $habitaciones - $habitacionesOcupadas);

        $porcentajeOcupacion = $habitaciones > 0
            ? round(($habitacionesOcupadas / $habitaciones) * 100)
            : 0;

        $periodos = [
            'mes' => 'Último mes',
            'semestre' => 'Últimos 6 meses',
            'anio' => 'Últimos 12 meses',
            'historial' => 'Todo el historial',
        ];
        $periodo = $request->validate(['periodo' => ['sometimes', Rule::in(array_keys($periodos))]])['periodo'] ?? 'mes';
        $desde = match ($periodo) {
            'mes' => today()->subMonthNoOverflow(),
            'semestre' => today()->subMonthsNoOverflow(6),
            'anio' => today()->subYearNoOverflow(),
            default => null,
        };
        $cobros = Pago::where('estado', 'Pagado')
            ->when($desde, fn ($query) => $query->whereBetween('fecha_pago', [$desde->toDateString(), $hoy]));
        $recaudacion = (clone $cobros)->selectRaw('COUNT(*) AS pagos, COALESCE(SUM(monto), 0) AS total')->first();
        $totalRecaudado = $recaudacion->total;
        $pagos = $recaudacion->pagos;

        // El filtro por fecha de pago no cambia el saldo de las mensualidades pendientes.
        $pendientes = Mensualidad::where('estado', 'Pendiente')
            ->selectRaw('COUNT(*) AS cuotas, COALESCE(SUM(monto), 0) AS total')->first();
        $deudaPendiente = $pendientes->total;
        $cuotasPendientes = $pendientes->cuotas;

        $observaciones = Observacion::query()->selectRaw('estado, COUNT(*) AS total')
            ->groupBy('estado')->pluck('total', 'estado');
        $observacionesPendientes = $observaciones->get('Pendiente', 0);
        $observacionesReparacion = $observaciones->get('En reparación', 0);
        $observacionesSolucionadas = $observaciones->get('Solucionado', 0);

        $ultimosIngresos = RegistroResidencia::with([
            'user',
            'habitacion',
        ])
            ->orderByDesc('fecha_ingreso')
            ->take(5)
            ->get();

        $ultimosPagos = $cobros->with([
            'registroResidencia.user',
        ])
            ->orderByDesc('fecha_pago')
            ->orderByDesc('id')
            ->take(5)
            ->get();

        return view('dashboard', compact(
            'usuarios',
            'habitaciones',
            'pagos',
            'periodos',
            'periodo',
            'desde',
            'hoy',
            'residentesActivos',
            'habitacionesOcupadas',
            'habitacionesDisponibles',
            'porcentajeOcupacion',
            'totalRecaudado',
            'deudaPendiente',
            'cuotasPendientes',
            'observacionesPendientes',
            'observacionesReparacion',
            'observacionesSolucionadas',
            'ultimosIngresos',
            'ultimosPagos'
        ));
    }
}
