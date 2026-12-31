<?php

namespace App\Services\Assistente;

use App\Models\Fornecedor;
use App\Models\Orgao;
use App\Support\DadosPessoais;
use App\Support\Documento;
use App\Support\Texto;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Acha o órgão ou o fornecedor que a pessoa citou. */
class Entidades
{
    private const LIGACOES = ['a', 'o', 'as', 'os', 'e', 'de', 'da', 'do', 'das', 'dos'];

    /** Fazem parte de muitos nomes ou são só o jeito de falar: "a pasta da Saúde", "a empresa MedVida". */
    public const GENERICAS = ['secretaria', 'ministerio', 'orgao', 'pasta', 'municipal', 'estadual', 'empresa', 'fornecedor', 'cnpj', 'ltda', 'me', 'sa', 's.a.', 's/a'];

    private const CNPJ = '~(?<![0-9A-Z])[0-9A-Z]{2}\.?[0-9A-Z]{3}\.?[0-9A-Z]{3}/?[0-9A-Z]{4}-?\d{2}(?![0-9A-Z])~i';

    private const MAXIMO_DE_OPCOES = 10;

    public function orgao(string $nome): Orgao
    {
        return Orgao::findOrFail($this->unico(Orgao::query(), $nome, 'órgão'));
    }

    public function fornecedor(string $nome): Fornecedor
    {
        if (preg_match(self::CNPJ, $nome, $cnpj) && Documento::valido($cnpj[0])) {
            return Fornecedor::firstWhere('document', Documento::normalizar($cnpj[0]))
                ?? throw new ConsultaRecusada('Nenhum fornecedor do portal tem esse CNPJ.');
        }

        return Fornecedor::findOrFail($this->unico(Fornecedor::query(), $nome, 'fornecedor'));
    }

    /**
     * Como a IA e as opções mostram um fornecedor. O CNPJ separa empresas de mesmo nome.
     */
    public static function nomear(Orgao|Fornecedor $quem): string
    {
        $nome = DadosPessoais::esconder($quem->name);

        return $quem instanceof Fornecedor && self::temCnpj($quem) ? "{$nome} (CNPJ {$quem->document})" : $nome;
    }

    public static function temCnpj(Fornecedor $fornecedor): bool
    {
        return strlen(Documento::normalizar($fornecedor->document)) === 14;
    }

    /**
     * @param  Builder<Orgao>|Builder<Fornecedor>  $consulta
     * @return int O id do único registro com esse nome.
     */
    private function unico(Builder $consulta, string $nome, string $tipo): int
    {
        $nome = Texto::simplificar(trim((string) preg_replace('/\[[^\]]* retirado\]/u', ' ', DadosPessoais::esconder($nome))));
        $palavras = array_values(array_diff(preg_split('/[\s,()"“”]+/u', $nome, -1, PREG_SPLIT_NO_EMPTY), self::LIGACOES));

        if ($palavras === []) {
            throw new ConsultaRecusada("Informe o nome do {$tipo}. O portal não procura pessoas por CPF, e-mail ou telefone.");
        }

        $achados = $this->comPalavras($consulta, $palavras);

        if ($achados->isEmpty() && $marcantes = array_values(array_diff($palavras, self::GENERICAS))) {
            $achados = $this->comPalavras($consulta, $marcantes);
        }

        $parecidos = $this->maisParecidos($achados, $nome, $palavras);

        return match (true) {
            $parecidos->isEmpty() && $achados->isNotEmpty() => throw new ConsultaRecusada(
                "Nenhum {$tipo} do portal tem exatamente esse nome. Pergunte ao cidadão se é um destes: ".implode('; ', self::nomes($achados)).'.', self::nomes($achados),
            ),
            $achados->isEmpty() => throw new ConsultaRecusada("Nenhum {$tipo} do portal tem esse nome. Diga isso e sugira outro nome, ou use o filtro \"busca\"."),
            $parecidos->count() > 1 => throw new ConsultaRecusada(
                "Há mais de um {$tipo} com esse nome. Pergunte ao cidadão qual é: ".implode('; ', self::nomes($parecidos)).'.', self::nomes($parecidos),
            ),
            default => $parecidos->sole()->id,
        };
    }

    /**
     * @param  Collection<int, covariant Orgao|Fornecedor>  $achados
     * @return list<string>
     */
    private static function nomes(Collection $achados): array
    {
        return array_values($achados->take(self::MAXIMO_DE_OPCOES)->map(fn (Orgao|Fornecedor $quem) => self::nomear($quem))->all());
    }

    /**
     * @param  Builder<Orgao>|Builder<Fornecedor>  $consulta
     * @param  list<string>  $palavras
     * @return Collection<int, covariant Orgao|Fornecedor>
     */
    private function comPalavras(Builder $consulta, array $palavras): Collection
    {
        return (clone $consulta)
            ->tap(fn (Builder $q) => $q->comNome($palavras))
            ->orderBy('name')->orderBy('id')->limit(200)->get()->toBase();
    }

    /**
     * O nome exato ganha; depois, os nomes com palavras que começam como as ditas. "Cultura" não é "Agricultura".
     *
     * @param  Collection<int, covariant Orgao|Fornecedor>  $achados
     * @param  list<string>  $palavras
     * @return Collection<int, covariant Orgao|Fornecedor>
     */
    private function maisParecidos(Collection $achados, string $nome, array $palavras): Collection
    {
        $ditas = array_diff($palavras, self::GENERICAS) ?: $palavras;
        $exatos = $parecidos = [];

        foreach ($achados as $quem) {
            $simples = Texto::simplificar($quem->name);

            if ($simples === $nome) {
                $exatos[] = $quem->id;
            }
            if (collect($ditas)->every(fn (string $palavra) => preg_match('/(?<![\p{L}\p{N}])'.preg_quote($palavra, '/').'/u', $simples) === 1)) {
                $parecidos[] = $quem->id;
            }
        }

        $ids = $exatos ?: $parecidos;

        return $achados->whereIn('id', $ids)->values();
    }
}
