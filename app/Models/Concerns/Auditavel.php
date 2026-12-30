<?php

namespace App\Models\Concerns;

use App\Models\Auditoria;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Guarda quem criou, editou ou excluiu cada registro, e o que mudou. */
trait Auditavel
{
    protected static function bootAuditavel(): void
    {
        static::created(fn (self $registro) => $registro->auditar('criou', null, $registro->getAttributes()));
        static::updated(fn (self $registro) => $registro->auditar('editou', $registro->getPrevious(), $registro->getChanges()));
        static::deleted(fn (self $registro) => $registro->auditar('excluiu', $registro->getRawOriginal(), null));
    }

    /** Na mesma transação: nenhuma alteração fica sem auditoria, nem o contrário. */
    public function save(array $options = []): bool
    {
        return DB::transaction(fn () => parent::save($options));
    }

    public function delete(): ?bool
    {
        return DB::transaction(fn () => parent::delete());
    }

    /**
     * @param  array<string, mixed>|null  $antes
     * @param  array<string, mixed>|null  $depois
     */
    private function auditar(string $acao, ?array $antes, ?array $depois): void
    {
        $semDatas = fn (?array $dados) => $dados === null ? null : Arr::except($dados, ['id', 'created_at', 'updated_at']);

        Auditoria::create([
            'user_id' => Auth::id(),
            'acao' => $acao,
            'tipo' => strtolower(class_basename($this)),
            'registro_id' => $this->getKey(),
            'antes' => $semDatas($antes),
            'depois' => $semDatas($depois),
        ]);
    }
}
