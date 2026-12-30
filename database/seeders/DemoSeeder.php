<?php

namespace Database\Seeders;

use App\Models\Despesa;
use App\Models\Fornecedor;
use App\Models\Orgao;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Dados fictícios para demonstração. Não usa Faker, que não é instalado em produção.
 */
class DemoSeeder extends Seeder
{
    // Dado de demonstração não é alteração de ninguém: fica fora da auditoria.
    use WithoutModelEvents;

    private const ORGAOS = [
        'Secretaria de Saúde',
        'Secretaria de Educação',
        'Secretaria de Infraestrutura',
        'Secretaria de Segurança Pública',
        'Secretaria de Assistência Social',
        'Secretaria de Meio Ambiente',
        'Secretaria de Cultura e Turismo',
        'Secretaria de Administração',
    ];

    /** Nome, CNPJ fictício com dígitos válidos, e itens [descrição, valor mínimo, valor máximo]. */
    private const FORNECEDORES = [
        ['MedVida Distribuidora Ltda', '99999001000159', [['Medicamentos da atenção básica', 18000, 95000], ['Material hospitalar descartável', 6000, 42000]]],
        ['Construtora Horizonte Azul S.A.', '99999002000101', [['Recapeamento de vias urbanas', 120000, 480000], ['Reforma de prédio público', 60000, 260000]]],
        ['Papelaria Ponto Certo ME', '99999003000148', [['Material de expediente', 800, 9500], ['Kits escolares', 12000, 68000]]],
        ['Sabor da Terra Alimentos Ltda', '99999004000192', [['Gêneros para merenda escolar', 22000, 110000], ['Cestas básicas', 9000, 54000]]],
        ['TecnoRede Informática Ltda', '99999005000137', [['Computadores e periféricos', 15000, 88000], ['Manutenção de rede e servidores', 4500, 19000]]],
        ['Limpa Mais Serviços Ltda', '99999006000181', [['Serviços de limpeza predial', 14000, 37000], ['Material de limpeza', 1200, 11000]]],
        ['Rota Segura Transportes Ltda', '99999007000126', [['Transporte escolar', 28000, 92000], ['Locação de veículos', 7000, 33000]]],
        ['Verde Vivo Paisagismo ME', '99999008000170', [['Manutenção de praças e jardins', 5000, 27000], ['Plantio de mudas nativas', 2000, 16000]]],
        ['Guardião Vigilância Ltda', '99999009000115', [['Vigilância patrimonial', 19000, 58000], ['Instalação de câmeras', 8000, 46000]]],
        ['Palco Aberto Produções ME', '99999010000140', [['Estrutura para evento cultural', 10000, 72000], ['Sonorização e iluminação', 3500, 21000]]],
    ];

    public function run(): void
    {
        if (Despesa::exists() || Orgao::exists() || Fornecedor::exists()) {
            return;
        }

        // Semente fixa: a demonstração tem sempre os mesmos números.
        $sorteio = new Randomizer(new Mt19937(2026));

        $orgaos = array_map(
            fn (string $nome, int $i) => Orgao::create(['name' => $nome, 'cor' => $i + 1, 'motivo' => $i]),
            self::ORGAOS,
            array_keys(self::ORGAOS),
        );

        foreach (self::FORNECEDORES as [$nome, $documento, $itens]) {
            $fornecedor = Fornecedor::create(['name' => $nome, 'document' => $documento]);

            for ($i = 0; $i < 12; $i++) {
                [$descricao, $minimo, $maximo] = $itens[$i % count($itens)];
                $data = today(Despesa::FUSO)->subDays($sorteio->getInt(1, 360));

                Despesa::create([
                    'orgao_id' => $orgaos[$sorteio->getInt(0, count($orgaos) - 1)]->id,
                    'fornecedor_id' => $fornecedor->id,
                    'descricao' => $descricao,
                    'valor' => number_format($sorteio->getInt($minimo * 100, $maximo * 100) / 100, 2, '.', ''),
                    'data_despesa' => $data->toDateString(),
                ]);
            }
        }
    }
}
