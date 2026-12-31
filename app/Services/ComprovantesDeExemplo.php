<?php

namespace App\Services;

use App\Models\Auditoria;
use App\Models\Despesa;
use App\Models\Fornecedor;
use App\Support\ReciboDeExemplo;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Anexa recibos fictícios às despesas de demonstração. As maiores usam uma foto pronta, as outras um PDF.
 * Uma em cada quatro fica sem, para o filtro "sem comprovante" ter o que mostrar.
 */
class ComprovantesDeExemplo
{
    /** Começo dos CNPJs fictícios do DemoSeeder. */
    private const RAIZ_FICTICIA = '99999';

    /** @return int quantas despesas receberam comprovante */
    public function criar(): int
    {
        $criados = 0;

        foreach ($this->semComprovante() as $despesa) {
            $foto = $this->foto($despesa);

            if ($foto === null && $despesa->id % 4 === 0) {
                continue;
            }

            $conteudo = $foto ?? ReciboDeExemplo::pdf($despesa);
            $caminho = 'comprovantes/exemplo-'.md5($conteudo).($foto === null ? '.pdf' : '.png');

            if (! Storage::put($caminho, $conteudo)) {
                throw new RuntimeException('Não foi possível gravar os comprovantes de exemplo. Confira o armazenamento.');
            }

            // Sem eventos: dado de demonstração não é alteração de ninguém e fica fora da auditoria.
            $despesa->forceFill([
                'comprovante_path' => $caminho,
                'comprovante_mime' => $foto === null ? 'application/pdf' : 'image/png',
            ])->saveQuietly();
            $criados++;
        }

        return $criados;
    }

    /**
     * Só as despesas do DemoSeeder em que ninguém mexeu: as cadastradas ou editadas por um gestor têm auditoria.
     *
     * @return iterable<int, Despesa>
     */
    private function semComprovante(): iterable
    {
        return Despesa::with(Despesa::RELACOES)
            ->whereNull('comprovante_path')
            ->whereIn('fornecedor_id', Fornecedor::where('document', 'like', self::RAIZ_FICTICIA.'%')->select('id'))
            ->whereNotIn('id', Auditoria::where('tipo', 'despesa')->select('registro_id'))
            ->orderBy('id')
            ->get();
    }

    /** As fotos têm no nome o valor da despesa que mostram. */
    private function foto(Despesa $despesa): ?string
    {
        $arquivo = database_path("seeders/comprovantes/{$despesa->valor}.png");

        return is_file($arquivo) ? (string) file_get_contents($arquivo) : null;
    }
}
