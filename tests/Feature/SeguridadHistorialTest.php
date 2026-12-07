<?php

use App\Models\CategoriaOcupacion;
use App\Models\Residencia;
use App\Models\User;
use Illuminate\Database\QueryException;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\assertDatabaseMissing;
use function Pest\Laravel\delete;
use function Pest\Laravel\from;
use function Pest\Laravel\get;
use function Pest\Laravel\patch;

it('protege todos los módulos administrativos y rechaza usuarios inactivos', function () {
    $routes = ['users.index', 'residencias.index', 'habitacions.index', 'registro_residencias.index', 'pagos.index', 'observacions.index', 'antecedentes.index', 'categoria_ocupacions.index', 'tipos_habitacion.index', 'dashboard', 'reportes'];
    foreach ($routes as $route) {
        get(route($route))->assertRedirect(route('login'));
    }
    /** @var User $residente */
    $residente = User::factory()->createOne(['rol' => 'residente']);
    actingAs($residente);
    foreach ($routes as $route) {
        get(route($route))->assertForbidden();
    }
    /** @var User $adminInactivo */
    $adminInactivo = User::factory()->createOne(['rol' => 'admin', 'activo' => false]);
    actingAs($adminInactivo);
    get(route('users.index'))->assertForbidden();
});

it('conserva deudas históricas al desactivar y permite cobrar desde el listado', function () {
    /** @var User $admin */
    $admin = User::factory()->createOne(['rol' => 'admin']);
    $user = User::factory()->create(['rol' => 'residente']);
    $residencia = Residencia::create(['nombre' => 'Norte', 'direccion' => 'EMI', 'capacidad' => 2]);
    $habitacion = $residencia->habitacions()->create(['numero' => '101', 'capacidad' => 1, 'costo_mensual' => 100]);
    $categoria = CategoriaOcupacion::create(['nombre' => 'Estudiante']);
    $contrato = $user->registrosResidencia()->create(['habitacion_id' => $habitacion->id, 'categoria_ocupacion_id' => $categoria->id, 'fecha_ingreso' => today()->subMonths(3), 'fecha_salida' => today()->subMonth(), 'precio_mensual' => 100, 'cantidad_meses' => 2, 'monto_total' => 200]);
    $cuota = $contrato->mensualidades()->create(['numero_mes' => 1, 'fecha_inicio' => today()->subMonths(3), 'fecha_fin' => today()->subMonths(2), 'monto' => 100, 'estado' => 'Pendiente']);
    $contrato->pagos()->create(['monto' => 100, 'fecha_pago' => today()->subMonth(), 'metodo_pago' => 'Efectivo', 'estado' => 'Pagado']);
    actingAs($admin);
    delete(route('users.destroy', $user))->assertSessionHasErrors('estado');
    expect($user->fresh()->activo)->toBeTrue();
    delete(route('users.destroy', $user), ['confirmar_desactivacion' => 1])->assertRedirect();
    expect($user->fresh()->activo)->toBeFalse();
    assertDatabaseHas('mensualidades', ['id' => $cuota->id, 'estado' => 'Pendiente']);
    get(route('pagos.index'))->assertOk()->assertSee('Cobrar')->assertSee('Ver último pago');
    get(route('pagos.create', ['registro_residencia_id' => $contrato->id]))->assertOk()->assertViewHas('registroSeleccionado', fn ($registro) => $registro->id === $contrato->id);
    get(route('registro_residencias.create'))->assertOk()->assertViewHas('users', fn ($users) => ! $users->contains('id', $user->id));
    patch(route('users.estado', $user))->assertRedirect();
    expect($user->fresh()->activo)->toBeTrue();
    expect(fn () => $user->delete())->toThrow(QueryException::class);
});

it('rechaza desactivaciones con contratos actuales y elimina registros sin historial', function () {
    /** @var User $admin */
    $admin = User::factory()->createOne(['rol' => 'admin']);
    actingAs($admin);
    $residencia = Residencia::create(['nombre' => 'Norte', 'direccion' => 'EMI', 'capacidad' => 2]);
    $habitacion = $residencia->habitacions()->create(['numero' => '101', 'capacidad' => 1]);
    $user = User::factory()->create(['rol' => 'residente']);
    $categoria = CategoriaOcupacion::create(['nombre' => 'Estudiante']);
    $user->registrosResidencia()->create(['habitacion_id' => $habitacion->id, 'categoria_ocupacion_id' => $categoria->id, 'fecha_ingreso' => today(), 'fecha_salida' => today()->addMonth()]);
    foreach (['users' => $user, 'habitacions' => $habitacion, 'residencias' => $residencia] as $route => $model) {
        patch(route($route.'.estado', $model))->assertSessionHasErrors('estado');
        expect($model->fresh()->activo)->toBeTrue();
    }
    $vacio = User::factory()->create(['rol' => 'residente']);
    delete(route('users.destroy', $vacio))->assertRedirect();
    assertDatabaseMissing('users', ['id' => $vacio->id]);
});

it('bloquea contratos vigentes, futuros y finalizados con deuda mostrando el motivo', function () {
    /** @var User $admin */
    $admin = User::factory()->createOne(['rol' => 'admin']);
    actingAs($admin);
    $residencia = Residencia::create(['nombre' => 'Norte', 'direccion' => 'EMI', 'capacidad' => 2]);
    $habitacion = $residencia->habitacions()->create(['numero' => '101', 'capacidad' => 1]);
    $categoria = CategoriaOcupacion::create(['nombre' => 'Estudiante']);
    $user = User::factory()->create(['rol' => 'residente']);
    foreach (['vigente', 'futuro', 'deuda', 'observacion', 'sin_historial'] as $caso) {
        $contrato = $user->registrosResidencia()->create([
            'habitacion_id' => $habitacion->id,
            'categoria_ocupacion_id' => $categoria->id,
            'fecha_ingreso' => $caso === 'futuro' ? today()->addMonth() : today()->subMonths(2),
            'fecha_salida' => in_array($caso, ['vigente', 'futuro']) ? today()->addMonths(2) : today()->subMonth(),
        ]);
        if ($caso === 'deuda') {
            $contrato->mensualidades()->create(['numero_mes' => 1, 'fecha_inicio' => today()->subMonths(2), 'fecha_fin' => today()->subMonth(), 'monto' => 100, 'estado' => 'Pendiente']);
        }
        if ($caso === 'observacion') {
            $observacion = \App\Models\Observacion::create(['habitacion_id' => $habitacion->id, 'descripcion' => 'Daño vinculado', 'fecha' => today(), 'estado' => 'Pendiente']);
            $observacion->registrosResidencia()->attach($contrato->id);
            from(route('observacions.index'))->delete(route('observacions.destroy', $observacion))->assertSessionHasErrors('observacion');
            get(route('observacions.index'))->assertSee('No se puede eliminar esta observación');
            assertDatabaseHas('observacions', ['id' => $observacion->id]);
        }
        $respuesta = from(route('registro_residencias.index'))->delete(route('registro_residencias.destroy', $contrato));
        if ($caso === 'sin_historial') {
            $respuesta->assertRedirect(route('registro_residencias.index'));
            assertDatabaseMissing('registro_residencias', ['id' => $contrato->id]);
        } else {
            $respuesta->assertSessionHasErrors('registro');
            get(route('registro_residencias.index'))->assertSee('No se puede eliminar');
            assertDatabaseHas('registro_residencias', ['id' => $contrato->id]);
        }
    }
});
