<?php

namespace App\Support;

/**
 * CPF e CNPJ, incluindo o CNPJ alfanumérico emitido desde julho de 2026.
 */
final class Documento
{
    public static function normalizar(string $documento): string
    {
        return strtoupper(preg_replace('/[.\-\/\s]/', '', $documento));
    }

    public static function formatar(string $documento): string
    {
        return match (strlen($documento)) {
            11 => vsprintf('%s.%s.%s-%s', [substr($documento, 0, 3), substr($documento, 3, 3), substr($documento, 6, 3), substr($documento, 9)]),
            14 => vsprintf('%s.%s.%s/%s-%s', [substr($documento, 0, 2), substr($documento, 2, 3), substr($documento, 5, 3), substr($documento, 8, 4), substr($documento, 12)]),
            default => $documento,
        };
    }

    /** "123.456.789-09" vira "***.456.789-**". O CNPJ identifica uma empresa e continua inteiro. */
    public static function esconderCpf(string $documento): string
    {
        $documento = self::normalizar($documento);

        return self::formatar(strlen($documento) === 11 ? '***'.substr($documento, 3, 6).'**' : $documento);
    }

    public static function valido(string $documento): bool
    {
        $documento = self::normalizar($documento);

        if (preg_match('/^(.)\1+$/', $documento)) {
            return false;
        }

        if (preg_match('/^\d{11}$/D', $documento)) {
            return self::digitosConferem($documento, 9, 11);
        }

        if (preg_match('/^[0-9A-Z]{12}\d{2}$/D', $documento)) {
            return self::digitosConferem($documento, 12, 9);
        }

        return false;
    }

    /**
     * Módulo 11 da direita para a esquerda, com pesos de 2 até $pesoMaximo.
     */
    private static function digitosConferem(string $documento, int $tamanhoBase, int $pesoMaximo): bool
    {
        for ($tamanho = $tamanhoBase; $tamanho < $tamanhoBase + 2; $tamanho++) {
            $soma = 0;
            $peso = 2;

            for ($i = $tamanho - 1; $i >= 0; $i--) {
                // Letras valem o código ASCII menos 48 (A = 17), regra da Receita Federal.
                $soma += (ord($documento[$i]) - 48) * $peso;
                $peso = $peso === $pesoMaximo ? 2 : $peso + 1;
            }

            $resto = $soma % 11;

            if ((int) $documento[$tamanho] !== ($resto < 2 ? 0 : 11 - $resto)) {
                return false;
            }
        }

        return true;
    }
}
