<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Tira de fotos o que a câmera grava além da imagem: localização, aparelho, data e miniatura.
 * Mexe só nos blocos de metadados, então a imagem não perde qualidade. Mantém a orientação e o perfil de cor.
 */
final class MetadadosDeImagem
{
    private const ASSINATURA_PNG = "\x89PNG\r\n\x1a\n";

    private const BLOCOS_PNG_DESCARTADOS = ['eXIf', 'tEXt', 'zTXt', 'iTXt', 'tIME'];

    /** @throws InvalidArgumentException se a imagem estiver corrompida */
    public static function remover(string $conteudo): string
    {
        return match (true) {
            str_starts_with($conteudo, "\xFF\xD8") => self::limparJpeg($conteudo),
            str_starts_with($conteudo, self::ASSINATURA_PNG) => self::limparPng($conteudo),
            default => $conteudo,
        };
    }

    private static function limparJpeg(string $jpeg): string
    {
        $saida = "\xFF\xD8";
        $posicao = 2;
        $temImagem = false;
        $temOrientacao = false;

        while (preg_match('/\G\xFF+([^\x00\xFF])/', $jpeg, $achado, 0, $posicao)) {
            $marcador = ord($achado[1]);
            $posicao += strlen($achado[0]);

            // Fim da imagem. O que vem depois (miniaturas, vídeo de "foto em movimento") também traz metadados.
            if ($marcador === 0xD9) {
                break;
            }

            $tamanho = self::inteiro('n', $jpeg, $posicao);

            if ($tamanho === null || $tamanho < 2 || $posicao + $tamanho > strlen($jpeg)) {
                break;
            }

            $dados = substr($jpeg, $posicao + 2, $tamanho - 2);
            $posicao += $tamanho;

            if ($marcador === 0xE1 && ! $temOrientacao && ($orientacao = self::orientacao($dados)) !== null) {
                $saida .= self::blocoDeOrientacao($orientacao);
                $temOrientacao = true;
            } elseif (self::manterNoJpeg($marcador, $dados)) {
                $saida .= "\xFF".chr($marcador).pack('n', $tamanho).$dados;
            }

            if ($marcador === 0xDA) {
                // Os pontos da imagem vão até o próximo marcador; FF00 e FFD0 a FFD7 fazem parte deles.
                $fim = preg_match('/\xFF[^\x00\xD0-\xD7\xFF]/', $jpeg, $achado, PREG_OFFSET_CAPTURE, $posicao)
                    ? $achado[0][1]
                    : strlen($jpeg);
                $saida .= substr($jpeg, $posicao, $fim - $posicao);
                $posicao = $fim;
                $temImagem = true;
            }
        }

        if (! $temImagem) {
            throw new InvalidArgumentException('JPEG corrompido.');
        }

        return $saida."\xFF\xD9";
    }

    private static function manterNoJpeg(int $marcador, string $dados): bool
    {
        return match (true) {
            $marcador === 0xE0 => str_starts_with($dados, "JFIF\0"),
            $marcador === 0xE2 => str_starts_with($dados, "ICC_PROFILE\0"),
            $marcador === 0xEE => str_starts_with($dados, 'Adobe'),
            $marcador === 0xFE => false,
            default => $marcador < 0xE0 || $marcador > 0xEF,
        };
    }

    /** Lê do Exif só a orientação (etiqueta 0x0112), de 1 a 8. */
    private static function orientacao(string $dados): ?int
    {
        if (! str_starts_with($dados, "Exif\0\0")) {
            return null;
        }

        $tiff = substr($dados, 6);
        [$curto, $longo] = str_starts_with($tiff, 'II') ? ['v', 'V'] : ['n', 'N'];
        $inicio = self::inteiro($longo, $tiff, 4);
        $etiquetas = $inicio === null ? null : self::inteiro($curto, $tiff, $inicio);

        for ($i = 0; $i < ($etiquetas ?? 0); $i++) {
            $etiqueta = $inicio + 2 + $i * 12;

            if (self::inteiro($curto, $tiff, $etiqueta) === 0x0112) {
                $valor = self::inteiro($curto, $tiff, $etiqueta + 8);

                return $valor >= 1 && $valor <= 8 ? $valor : null;
            }
        }

        return null;
    }

    private static function blocoDeOrientacao(int $orientacao): string
    {
        $dados = "Exif\0\0MM\0*".pack('NnnnNnnN', 8, 1, 0x0112, 3, 1, $orientacao, 0, 0);

        return "\xFF\xE1".pack('n', strlen($dados) + 2).$dados;
    }

    private static function limparPng(string $png): string
    {
        $saida = self::ASSINATURA_PNG;
        $posicao = strlen($saida);

        while (($tamanho = self::inteiro('N', $png, $posicao)) !== null) {
            $total = $tamanho + 12;

            if ($posicao + $total > strlen($png)) {
                break;
            }

            $tipo = substr($png, $posicao + 4, 4);

            if (! in_array($tipo, self::BLOCOS_PNG_DESCARTADOS, true)) {
                $saida .= substr($png, $posicao, $total);
            }

            if ($tipo === 'IEND') {
                return $saida;
            }

            $posicao += $total;
        }

        throw new InvalidArgumentException('PNG corrompido.');
    }

    private static function inteiro(string $formato, string $dados, int $posicao): ?int
    {
        $tamanho = in_array($formato, ['n', 'v'], true) ? 2 : 4;

        return $posicao + $tamanho <= strlen($dados) ? unpack($formato, $dados, $posicao)[1] : null;
    }
}
