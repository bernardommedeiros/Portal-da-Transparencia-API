<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Histórico de alterações. Só recebe registros novos; nada o edita ou apaga. */
class Auditoria extends Model
{
    public const UPDATED_AT = null;

    public const TIPOS = ['orgao', 'fornecedor', 'despesa'];

    protected $fillable = ['user_id', 'acao', 'tipo', 'registro_id', 'antes', 'depois'];

    protected $casts = ['registro_id' => 'integer', 'antes' => 'array', 'depois' => 'array'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
