<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $attributes = ['activo' => true];

    protected $fillable = [
        'activo',
        'name',
        'ci',
        'email',
        'telefono',
        'direccion',
        'categoria_ocupacion_id',
        'rol',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    // RELACIONES

    public function categoriaOcupacion()
    {
        return $this->belongsTo(CategoriaOcupacion::class);
    }

    public function registrosResidencia()
    {
        return $this->hasMany(RegistroResidencia::class);
    }

    public function antecedentes()
    {
        return $this->hasMany(Antecedente::class);
    }
}
