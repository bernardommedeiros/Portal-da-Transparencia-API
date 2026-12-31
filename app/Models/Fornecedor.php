<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use App\Models\Concerns\Pesquisavel;
use App\Support\Acesso;
use App\Support\Documento;
use App\Support\Texto;
use Database\Factories\FornecedorFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** @property string $document */
class Fornecedor extends Model
{
    /** @use HasFactory<FornecedorFactory> */
    use Auditavel, HasFactory, Pesquisavel;

    protected $table = 'fornecedores';

    protected $fillable = ['name', 'document'];

    protected function procurarPalavra(Builder $query, string $palavra): void
    {
        self::ouContem($query, 'name', $palavra);

        // Uma palavra só de pontuação ficaria vazia sem a máscara, e vazio está em todo documento.
        if (($documento = Documento::normalizar($palavra)) !== '') {
            // Sem login, a busca não olha o CPF: testar número por número revelaria os dígitos escondidos.
            $query->orWhere(fn (Builder $q) => $q
                ->whereRaw("document LIKE ? ESCAPE '!'", [Texto::contendo($documento)])
                ->when(! Acesso::gestor(), fn (Builder $q) => $q->whereRaw('LENGTH(document) = 14')));
        }
    }

    /** @return HasMany<Despesa, $this> */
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
