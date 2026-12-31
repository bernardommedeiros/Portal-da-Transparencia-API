<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/** @property string $email */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    public const SENHA_MINIMA = 10;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /** Gravado em minúsculas: o teclado do celular costuma começar o e-mail com maiúscula. */
    protected function email(): Attribute
    {
        return Attribute::make(set: fn (string $value) => mb_strtolower($value));
    }

    /** Não depende de como o e-mail foi gravado por versões anteriores. */
    public function scopeComEmail(Builder $query, string $email): void
    {
        $query->whereRaw('LOWER(email) = ?', [mb_strtolower($email)]);
    }

    /** O Sanctum recusa os tokens vencidos, mas não os apaga. */
    public function apagarTokensVencidos(): void
    {
        $minutos = config('sanctum.expiration');

        $this->tokens()->where(function (Builder $query) use ($minutos) {
            $query->where('expires_at', '<', now());

            if ($minutos) {
                $query->orWhere('created_at', '<', now()->subMinutes($minutos));
            }
        })->delete();
    }
}
