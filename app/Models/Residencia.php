<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Residencia extends Model
{
    protected $casts = ['activo' => 'boolean'];

    protected $attributes = ['activo' => true];

    protected $fillable = [
        'activo',
        'nombre',
        'direccion',
        'capacidad',
        'max_habitaciones',
    ];

    // RELACIONES

    public function habitacions()
    {
        return $this->hasMany(Habitacion::class);
    }
}
