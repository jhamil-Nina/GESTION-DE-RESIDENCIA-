<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->changeRules('restrict');
    }

    public function down(): void
    {
        $this->changeRules('cascade');
    }

    private function changeRules(string $rule): void
    {
        Schema::table('observacion_residentes', function (Blueprint $table) use ($rule) {
            $table->dropForeign(['observacion_id']);
            $table->dropForeign(['registro_residencia_id']);
            $table->foreign('observacion_id')->references('id')->on('observacions')->onDelete($rule);
            $table->foreign('registro_residencia_id')->references('id')->on('registro_residencias')->onDelete($rule);
        });
    }
};
