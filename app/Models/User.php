<?php

// Substitua o User.php padrão do Laravel por este (mantém tudo + role/phone + Sanctum).

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = ['name', 'email', 'password', 'role', 'phone', 'notify_email'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'notify_email' => 'boolean',
        ];
    }

    public function store(): HasOne
    {
        return $this->hasOne(Store::class);
    }

    /** Usuário Master (desenvolvedor): passa por todas as policies e acessa o painel /admin. */
    public function isMaster(): bool
    {
        return $this->role === 'master';
    }

    public function isSeller(): bool
    {
        return $this->role === 'seller';
    }
}
