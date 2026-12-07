<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private array $relations = [
        ['habitacions', 'residencia_id', 'residencias'],
        ['registro_residencias', 'user_id', 'users'],
        ['registro_residencias', 'habitacion_id', 'habitacions'],
        ['registro_residencias', 'categoria_ocupacion_id', 'categoria_ocupacions'],
        ['pagos', 'registro_residencia_id', 'registro_residencias'],
        ['mensualidades', 'registro_residencia_id', 'registro_residencias'],
        ['observacions', 'habitacion_id', 'habitacions'],
        ['antecedentes', 'user_id', 'users'],
        ['users', 'categoria_ocupacion_id', 'categoria_ocupacions'],
    ];

    public function up(): void
    {
        foreach (['users', 'habitacions', 'residencias'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->boolean('activo')->default(true));
        }
        $this->changeRules('restrict');
    }

    public function down(): void
    {
        $this->changeRules('cascade');
        foreach (['users', 'habitacions', 'residencias'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('activo'));
        }
    }

    private function changeRules(string $rule): void
    {
        foreach ($this->relations as [$name, $column, $parent]) {
            Schema::table($name, function (Blueprint $table) use ($column, $parent, $rule) {
                $table->dropForeign([$column]);
                $table->foreign($column)->references('id')->on($parent)->onDelete($rule);
            });
        }
    }
};
