<?php

namespace App\Domains\Barbearia\Support;

/** Códigos legíveis sem letras que confundem (0/O, 1/I/L). */
final class Codes
{
    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public static function random(int $len): string
    {
        $out = '';
        for ($i = 0; $i < $len; $i++) {
            $out .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return $out;
    }
}
