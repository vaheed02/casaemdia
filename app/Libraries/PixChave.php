<?php

namespace App\Libraries;

/**
 * Chave Pix do prestador (recebimento do repasse em qualquer banco):
 * validação, normalização para guardar e formatação para exibir.
 */
class PixChave
{
    public const TIPOS = [
        'cpf'       => 'CPF',
        'cnpj'      => 'CNPJ',
        'email'     => 'E-mail',
        'celular'   => 'Celular',
        'aleatoria' => 'Chave aleatória',
    ];

    /**
     * Valida e normaliza. Retorna [chaveNormalizada, null] ou [null, mensagemDeErro].
     */
    public static function normalizar(string $tipo, string $valor): array
    {
        $valor = trim($valor);
        if (! isset(self::TIPOS[$tipo])) {
            return [null, 'Escolha o tipo da chave Pix.'];
        }
        if ($valor === '') {
            return [null, 'Informe sua chave Pix para receber os repasses.'];
        }

        $dig = preg_replace('/\D/', '', $valor);

        switch ($tipo) {
            case 'cpf':
                return self::cpfValido($dig) ? [$dig, null] : [null, 'CPF da chave Pix inválido.'];

            case 'cnpj':
                return self::cnpjValido($dig) ? [$dig, null] : [null, 'CNPJ da chave Pix inválido.'];

            case 'email':
                $email = mb_strtolower($valor);

                return filter_var($email, FILTER_VALIDATE_EMAIL) && mb_strlen($email) <= 77
                    ? [$email, null] : [null, 'E-mail da chave Pix inválido.'];

            case 'celular':
                if (str_starts_with($dig, '55') && in_array(strlen($dig), [12, 13], true)) {
                    $dig = substr($dig, 2);
                }
                // DDD + 9 dígitos (celular)
                if (strlen($dig) !== 11 || $dig[2] !== '9' || (int) substr($dig, 0, 2) < 11) {
                    return [null, 'Celular da chave Pix inválido. Use DDD + número, ex.: (11) 91234-5678.'];
                }

                return ['+55' . $dig, null];

            case 'aleatoria':
                $chave = mb_strtolower($valor);

                return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $chave)
                    ? [$chave, null] : [null, 'Chave aleatória inválida. Copie a chave completa do app do seu banco.'];
        }

        return [null, 'Chave Pix inválida.'];
    }

    /** Chave formatada para leitura (ex.: 123.456.789-09, (11) 91234-5678). */
    public static function formatar(?string $tipo, ?string $chave): string
    {
        $chave = (string) $chave;
        if ($chave === '') {
            return '';
        }

        return match ($tipo) {
            'cpf'     => preg_replace('/^(\d{3})(\d{3})(\d{3})(\d{2})$/', '$1.$2.$3-$4', $chave),
            'cnpj'    => preg_replace('/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})$/', '$1.$2.$3/$4-$5', $chave),
            'celular' => preg_replace('/^\+55(\d{2})(\d{5})(\d{4})$/', '($1) $2-$3', $chave),
            default   => $chave,
        };
    }

    public static function rotulo(?string $tipo): string
    {
        return self::TIPOS[$tipo] ?? 'Pix';
    }

    private static function cpfValido(string $c): bool
    {
        if (strlen($c) !== 11 || preg_match('/^(\d)\1{10}$/', $c)) {
            return false;
        }
        for ($t = 9; $t < 11; $t++) {
            $s = 0;
            for ($i = 0; $i < $t; $i++) {
                $s += (int) $c[$i] * (($t + 1) - $i);
            }
            if ((int) $c[$t] !== ((10 * $s) % 11) % 10) {
                return false;
            }
        }

        return true;
    }

    private static function cnpjValido(string $c): bool
    {
        if (strlen($c) !== 14 || preg_match('/^(\d)\1{13}$/', $c)) {
            return false;
        }
        foreach ([12, 13] as $t) {
            $pesos = $t === 12 ? [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2] : [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
            $s = 0;
            foreach ($pesos as $i => $p) {
                $s += (int) $c[$i] * $p;
            }
            $d = $s % 11 < 2 ? 0 : 11 - $s % 11;
            if ((int) $c[$t] !== $d) {
                return false;
            }
        }

        return true;
    }
}
