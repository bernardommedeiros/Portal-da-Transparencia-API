<?php

namespace App\Support;

use App\Models\Despesa;

/**
 * Recibo fictício em PDF, para a demonstração ter comprovantes. Escreve o arquivo à mão: uma página de texto
 * não justifica uma biblioteca. O app desenha o mesmo recibo em src/demo/recibo.ts.
 */
final class ReciboDeExemplo
{
    public static function pdf(Despesa $despesa): string
    {
        $desenho = implode("\n", [
            '0.04 0.23 0.2 rg 0 742 595 100 re f',
            self::texto('F2', 24, 48, 782, 'Recibo de exemplo', '1 1 1'),
            self::texto('F1', 12, 48, 760, 'Documento fictício, sem valor fiscal', '1 1 1'),
            self::campo(690, 'Despesa', "nº {$despesa->id}"),
            self::campo(636, 'Quem gastou', $despesa->orgao->name ?? ''),
            self::campo(582, 'Quem recebeu', $despesa->fornecedor->name ?? ''),
            self::campo(528, 'Descrição', $despesa->descricao),
            self::campo(474, 'Data da despesa', $despesa->data_despesa->format('d/m/Y')),
            '0.8 0.84 0.82 RG 48 424 m 547 424 l S',
            self::texto('F1', 12, 48, 394, 'Valor', '0.35 0.42 0.4'),
            self::texto('F2', 32, 48, 356, 'R$ '.number_format((float) $despesa->valor, 2, ',', '.')),
            self::texto('F1', 11, 48, 48, 'Portal da Transparência: órgãos, empresas e valores inventados.', '0.35 0.42 0.4'),
        ]);

        return self::montar([
            '<< /Type /Catalog /Pages 2 0 R /Lang (pt-BR) >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R /F2 6 0 R >> >> >>',
            '<< /Length '.strlen($desenho)." >>\nstream\n{$desenho}\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
        ]);
    }

    private static function campo(int $y, string $rotulo, string $valor): string
    {
        return self::texto('F1', 12, 48, $y, $rotulo, '0.35 0.42 0.4')."\n".self::texto('F2', 15, 48, $y - 20, $valor);
    }

    private static function texto(string $fonte, int $tamanho, int $x, int $y, string $texto, string $cor = '0.04 0.13 0.11'): string
    {
        $texto = addcslashes(mb_convert_encoding($texto, 'Windows-1252', 'UTF-8'), '\\()');

        return "BT {$cor} rg /{$fonte} {$tamanho} Tf {$x} {$y} Td ({$texto}) Tj ET";
    }

    /** @param  list<string>  $objetos */
    private static function montar(array $objetos): string
    {
        $pdf = "%PDF-1.4\n";
        $posicoes = '';

        foreach ($objetos as $i => $objeto) {
            $posicoes .= sprintf("%010d 00000 n \n", strlen($pdf));
            $pdf .= ($i + 1)." 0 obj\n{$objeto}\nendobj\n";
        }

        $total = count($objetos) + 1;

        return $pdf."xref\n0 {$total}\n0000000000 65535 f \n{$posicoes}"
            ."trailer\n<< /Size {$total} /Root 1 0 R >>\nstartxref\n".strlen($pdf)."\n%%EOF\n";
    }
}
