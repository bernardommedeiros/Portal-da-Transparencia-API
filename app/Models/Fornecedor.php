<?php

namespace App\Models;

use App\Support\Documento;
use Database\Factories\FornecedorFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Fornecedor extends Model
{
    /** @use HasFactory<FornecedorFactory> */
    use HasFactory;

    protected $table = 'fornecedores';

    protected $fillable = ['name', 'document'];

    public function despesas(): HasMany
    {
        return $this->hasMany(Despesa::class);
    }

    /** Gravado sem máscara e exibido com máscara. */
    protected function document(): Attribute
    {
        return Attribute::make(
            get: fn (string $value) => Documento::formatar($value),
            set: fn (string $value) => Documento::normalizar($value),
        );
    }
}
