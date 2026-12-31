<?php

namespace App\Services\Assistente;

use App\Models\Fornecedor;
use App\Models\Orgao;
use App\Support\DadosPessoais;
use App\Support\EnderecoDoApp;
use App\Support\Formato;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;

/** Os filtros de uma consulta, já conferidos. Os meses vêm sempre em par. */
final readonly class Recorte
{
    public const REGRA_DO_MES = 'regex:/^(19|20)\d\d-(0[1-9]|1[0-2])$/D';

    public function __construct(
        public ?Orgao $orgao = null,
        public ?Fornecedor $fornecedor = null,
        public ?string $de = null,
        public ?string $ate = null,
        public ?string $busca = null,
        public ?float $min = null,
        public ?float $max = null,
        public ?string $comprovante = null,
    ) {}

    /** @param array<string, mixed> $mudancas */
    public function com(array $mudancas): self
    {
        return new self(...[...get_object_vars($this), ...$mudancas]);
    }

    public function vazio(): bool
    {
        return $this->valores() === [];
    }

    /**
     * No formato do contrato com o app.
     *
     * @return array{orgao_id?: int, fornecedor_id?: int, de?: string, ate?: string, busca?: string, min?: float, max?: float, comprovante?: string}
     */
    public function valores(): array
    {
        return Arr::whereNotNull([
            'orgao_id' => $this->orgao?->id,
            'fornecedor_id' => $this->fornecedor?->id,
            'de' => $this->de,
            'ate' => $this->ate,
            'busca' => $this->busca,
            'min' => $this->min,
            'max' => $this->max,
            'comprovante' => $this->comprovante,
        ]);
    }

    /**
     * No formato de Despesa::filtrar, o mesmo das rotas públicas de totais.
     *
     * @return array<string, mixed>
     */
    public function filtros(): array
    {
        return Arr::whereNotNull([
            'orgao_id' => $this->orgao?->id,
            'fornecedor_id' => $this->fornecedor?->id,
            'data_inicio' => $this->de ? "{$this->de}-01" : null,
            'data_fim' => $this->ate ? Carbon::parse("{$this->ate}-01")->endOfMonth()->toDateString() : null,
            'search' => $this->busca,
            'valor_min' => $this->min,
            'valor_max' => $this->max,
            'comprovante' => $this->comprovante,
        ]);
    }

    public function endereco(?string $ordem = null): string
    {
        return EnderecoDoApp::despesas($this->valores(), $ordem);
    }

    public function nomeDoOrgao(): ?string
    {
        return $this->orgao ? DadosPessoais::esconder($this->orgao->name) : null;
    }

    public function nomeDoFornecedor(): ?string
    {
        return $this->fornecedor ? DadosPessoais::esconder($this->fornecedor->name) : null;
    }

    public function periodo(): string
    {
        return match (true) {
            ! $this->de || ! $this->ate => 'todo o período registrado',
            $this->de === $this->ate => Formato::mes($this->de),
            $this->anoInteiro() => substr($this->de, 0, 4),
            default => Formato::mes($this->de).' a '.Formato::mes($this->ate),
        };
    }

    public function emPeriodo(): string
    {
        $variosMeses = $this->de && $this->de !== $this->ate && ! $this->anoInteiro();

        return ($variosMeses ? 'De ' : 'Em ').$this->periodo();
    }

    /**
     * O que foi consultado, em palavras.
     *
     * @return list<string>
     */
    public function descrever(): array
    {
        return array_values(Arr::whereNotNull([
            $this->nomeDoOrgao(),
            $this->nomeDoFornecedor(),
            $this->busca !== null ? "busca por “{$this->busca}”" : null,
            $this->min !== null ? 'a partir de '.Formato::moeda($this->min) : null,
            $this->max !== null ? 'até '.Formato::moeda($this->max) : null,
            $this->comprovante !== null ? ($this->comprovante === 'sim' ? 'com' : 'sem').' comprovante' : null,
            $this->periodo(),
        ]));
    }

    private function anoInteiro(): bool
    {
        return $this->de !== null && str_ends_with($this->de, '-01') && $this->ate === substr($this->de, 0, 4).'-12';
    }
}
