<?php

use App\Models\CategoriaOcupacion;
use App\Models\Pago;
use App\Models\RegistroResidencia;
use App\Models\Residencia;
use App\Models\TipoHabitacion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\delete;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\put;

uses(RefreshDatabase::class);

beforeEach(function () {
    /** @var User $admin */
    $admin = User::factory()->createOne(['rol' => 'admin']);
    actingAs($admin);
});

it('muestra los residentes vigentes de una habitación al administrador', function () {
    $residencia = Residencia::create(['nombre' => 'Norte', 'direccion' => 'EMI', 'capacidad' => 2]);
    $habitacion = $residencia->habitacions()->create(['numero' => '101', 'capacidad' => 2]);
    $compartidaDisponible = $residencia->habitacions()->create(['numero' => '102', 'capacidad' => 2]);
    $categoria = CategoriaOcupacion::create(['nombre' => 'Estudiante']);
    $hoy = today();

    foreach ([
        ['Ana Vigente', $hoy->copy()->subMonth(), null],
        ['Beatriz Vigente', $hoy, $hoy->copy()->addMonth()],
        ['Carla Finalizada', $hoy->copy()->subMonth(), $hoy],
        ['Diana Futura', $hoy->copy()->addDay(), null],
    ] as [$nombre, $ingreso, $salida]) {
        $residente = User::factory()->createOne(['name' => $nombre, 'rol' => 'residente']);
        $residente->registrosResidencia()->create([
            'habitacion_id' => $habitacion->id,
            'categoria_ocupacion_id' => $categoria->id,
            'fecha_ingreso' => $ingreso,
            'fecha_salida' => $salida,
        ]);
    }

    $otroResidente = User::factory()->createOne(['rol' => 'residente']);
    $otroResidente->registrosResidencia()->create([
        'habitacion_id' => $compartidaDisponible->id,
        'categoria_ocupacion_id' => $categoria->id,
        'fecha_ingreso' => $hoy,
    ]);

    $ruta = route('habitacions.show', $habitacion);
    Auth::logout();
    get($ruta)->assertRedirect(route('login'));


    /** @var User $admin */
    $admin = User::factory()->createOne(['rol' => 'admin']);
    actingAs($admin);
    get($ruta)->assertOk()
        ->assertSee('Ana Vigente')->assertSee('Beatriz Vigente')
        ->assertDontSee('Carla Finalizada')->assertDontSee('Diana Futura');

    get(route('registro_residencias.create'))->assertOk()
        ->assertSee('Carla Finalizada')->assertSee('Diana Futura')
        ->assertDontSee('Ana Vigente')->assertDontSee('Beatriz Vigente')
        ->assertViewHas('habitacions', fn ($opciones) => $opciones->modelKeys() === [$compartidaDisponible->id]);
});

it('aplica los límites al crear habitaciones, trasladarlas y editar la residencia', function () {
    $datos = ['nombre' => 'Varones', 'direccion' => 'EMI', 'capacidad' => 4, 'max_habitaciones' => 2];
    post(route('residencias.store'), $datos)->assertRedirectToRoute('residencias.index');
    $residencia = Residencia::firstOrFail();
    $otra = Residencia::create([...$datos, 'nombre' => 'Mujeres']);
    $tipo = TipoHabitacion::create(['nombre' => 'Doble', 'costo_mensual' => '150.00']);
    $habitacion = ['numero' => '101', 'capacidad' => 2, 'residencia_id' => $residencia->id, 'tipo_habitacion_id' => $tipo->id];

    post(route('habitacions.store'), $habitacion)->assertRedirectToRoute('habitacions.index');
    post(route('habitacions.store'), [...$habitacion, 'numero' => '102', 'capacidad' => 3])
        ->assertSessionHasErrors('capacidad');
    post(route('habitacions.store'), [...$habitacion, 'numero' => '102'])->assertSessionHasNoErrors();
    post(route('habitacions.store'), [...$habitacion, 'numero' => '103'])
        ->assertSessionHasErrors('residencia_id');

    $primera = $residencia->habitacions()->where('numero', '101')->firstOrFail();
    put(route('habitacions.update', $primera), $habitacion)->assertSessionHasNoErrors();
    put(route('residencias.update', $residencia), [...$datos, 'max_habitaciones' => 1])
        ->assertSessionHasErrors('max_habitaciones');

    $traslado = [...$habitacion, 'numero' => '103', 'residencia_id' => $otra->id];
    post(route('habitacions.store'), $traslado)->assertSessionHasNoErrors();
    $tercera = $otra->habitacions()->firstOrFail();
    put(route('habitacions.update', $tercera), [...$traslado, 'residencia_id' => $residencia->id])
        ->assertSessionHasErrors('residencia_id');
    expect($tercera->fresh()->residencia_id)->toBe($otra->id);
});

it('usa la tarifa vigente del tipo al crear contratos y conserva el precio pactado', function () {
    post(route('tipos_habitacion.store'), ['nombre' => 'Doble', 'costo_mensual' => '150.50'])
        ->assertRedirectToRoute('tipos_habitacion.index');
    $tipo = TipoHabitacion::firstOrFail();
    $residencia = Residencia::create(['nombre' => 'Varones', 'direccion' => 'EMI', 'capacidad' => 3]);
    $habitacion = $residencia->habitacions()->create(['numero' => '101', 'capacidad' => 2, 'tipo_habitacion_id' => $tipo->id]);
    $anterior = $residencia->habitacions()->create(['numero' => '102', 'capacidad' => 1, 'costo_mensual' => 100]);
    $categoria = CategoriaOcupacion::create(['nombre' => 'Estudiante']);
    $residente = User::factory()->create(['ci' => '100001']);
    $registro = [
        'user_id' => $residente->id,
        'habitacion_id' => $habitacion->id,
        'categoria_ocupacion_id' => $categoria->id,
        'fecha_ingreso' => '2027-01-01',
        'cantidad_meses' => 1,
    ];

    get(route('habitacions.index'))->assertOk()->assertSee('150.50');
    post(route('registro_residencias.store'), $registro)->assertRedirectToRoute('registro_residencias.index');
    put(route('tipos_habitacion.update', $tipo), ['nombre' => 'Doble', 'costo_mensual' => '200.00'])
        ->assertSessionHasNoErrors();
    post(route('registro_residencias.store'), [...$registro, 'fecha_ingreso' => '2027-02-01'])
        ->assertRedirectToRoute('registro_residencias.index');

    expect(RegistroResidencia::whereDate('fecha_ingreso', '2027-01-01')->firstOrFail()->precio_mensual)->toBe('150.50')
        ->and(RegistroResidencia::whereDate('fecha_ingreso', '2027-02-01')->firstOrFail()->precio_mensual)->toBe('200.00');
    expect((float) $anterior->fresh()->costo_mensual)->toBe(100.0);
    delete(route('tipos_habitacion.destroy', $tipo))->assertSessionHas('error');
    assertDatabaseHas('tipos_habitacion', ['id' => $tipo->id]);
});

it('valida el cruce de estancias y conserva el importe aplicado a cada cuota', function () {
    $residencia = Residencia::create(['nombre' => 'Norte', 'direccion' => 'EMI', 'capacidad' => 1]);
    $habitacion = $residencia->habitacions()->create(['numero' => '101', 'capacidad' => 1, 'costo_mensual' => 150]);
    $categoria = CategoriaOcupacion::create(['nombre' => 'Estudiante']);
    [$residente, $otro] = User::factory()->count(2)->create();
    $datos = [
        'user_id' => $residente->id,
        'habitacion_id' => $habitacion->id,
        'categoria_ocupacion_id' => $categoria->id,
        'fecha_ingreso' => '2027-01-31',
        'cantidad_meses' => 2,
    ];

    post(route('registro_residencias.store'), $datos)->assertRedirectToRoute('registro_residencias.index');
    $contrato = RegistroResidencia::where('user_id', $residente->id)->firstOrFail();
    $cuotas = $contrato->mensualidades()->orderBy('numero_mes')->get();
    expect($cuotas->map(fn ($cuota) => $cuota->fecha_fin->toDateString())->all())
        ->toBe(['2027-02-28', '2027-03-31']);

    $otraEstancia = [...$datos, 'user_id' => $otro->id, 'cantidad_meses' => 1];
    post(route('registro_residencias.store'), [...$otraEstancia, 'fecha_ingreso' => '2027-03-30'])
        ->assertSessionHasErrors('habitacion_id');
    post(route('registro_residencias.store'), [...$otraEstancia, 'fecha_ingreso' => '2027-03-31'])
        ->assertRedirectToRoute('registro_residencias.index');

    $cobro = [
        'registro_residencia_id' => $contrato->id,
        'mensualidades' => $cuotas->modelKeys(),
        'fecha_pago' => '2027-03-15',
        'metodo_pago' => 'Efectivo',
    ];
    post(route('pagos.store'), $cobro)->assertRedirectToRoute('pagos.index');
    $pago = Pago::firstOrFail();
    expect($pago->mensualidades()->count())->toBe(2)
        ->and($contrato->mensualidades()->where('estado', 'Pagado')->count())->toBe(2);
    foreach ($cuotas as $cuota) {
        assertDatabaseHas('mensualidad_pago', ['pago_id' => $pago->id, 'mensualidad_id' => $cuota->id, 'monto_aplicado' => 150]);
    }
    get(route('pagos.index'))->assertOk()->assertSee('300.00');
});
