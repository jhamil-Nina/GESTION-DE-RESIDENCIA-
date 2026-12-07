<?php

use App\Http\Controllers\AntecedenteController;
use App\Http\Controllers\CategoriaOcupacionController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HabitacionController;
use App\Http\Controllers\ObservacionController;
use App\Http\Controllers\PagoController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RegistroResidenciaController;
use App\Http\Controllers\ReporteController;
use App\Http\Controllers\ResidenciaController;
use App\Http\Controllers\TipoHabitacionController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome');

Route::middleware(['auth', 'admin'])->group(function () {
    Route::patch('users/{id}/estado', [UserController::class, 'estado'])->name('users.estado');
    Route::patch('habitacions/{id}/estado', [HabitacionController::class, 'estado'])->name('habitacions.estado');
    Route::patch('residencias/{id}/estado', [ResidenciaController::class, 'estado'])->name('residencias.estado');

    Route::resource('categoria_ocupacions', CategoriaOcupacionController::class);

    Route::resource('residencias', ResidenciaController::class);

    Route::resource('habitacions', HabitacionController::class);
    Route::resource('tipos_habitacion', TipoHabitacionController::class)
        ->parameters(['tipos_habitacion' => 'tipo'])
        ->except('show');

    Route::resource('users', UserController::class);

    Route::resource('registro_residencias', RegistroResidenciaController::class);

    Route::resource('observacions', ObservacionController::class);

    Route::resource('pagos', PagoController::class);

    Route::resource('antecedentes', AntecedenteController::class);

    Route::get('/dashboard', [DashboardController::class, 'index'])
        ->middleware(['auth', 'verified'])
        ->name('dashboard');

    Route::get('/reportes/{tipo?}', ReporteController::class)
        ->whereIn('tipo', ['danos', 'deudores'])
        ->middleware(['auth', 'verified'])
        ->name('reportes');

});

Route::middleware('auth')->group(function () {

    Route::get('/profile', [ProfileController::class, 'edit'])
        ->name('profile.edit');

    Route::patch('/profile', [ProfileController::class, 'update'])
        ->name('profile.update');

    Route::delete('/profile', [ProfileController::class, 'destroy'])
        ->name('profile.destroy');
});

require __DIR__.'/auth.php';
