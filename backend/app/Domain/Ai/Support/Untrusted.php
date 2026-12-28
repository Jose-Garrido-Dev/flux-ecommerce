<?php

namespace App\Domain\Ai\Support;

/**
 * Texto que no escribió la tienda para la IA (fichas, reseñas, mensajes del comprador). Se limpia y se acorta
 * antes de enviarlo, y siempre viaja como dato dentro de JSON, nunca dentro de las instrucciones del sistema.
 */
final class Untrusted
{
    public static function text(?string $value, int $max = 600): string
    {
        $text = html_entity_decode(strip_tags((string) $value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        // Sin caracteres de control ni secuencias invisibles que suelen usarse para esconder instrucciones
        $text = preg_replace('/[\p{Cc}\p{Cf}]+/u', ' ', $text) ?? '';
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');

        return mb_strlen($text) > $max ? rtrim(mb_substr($text, 0, $max - 1)).'…' : $text;
    }

    /** JSON compacto para un resultado de herramienta o un bloque de datos. */
    public static function json(array $data): string
    {
        return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) ?: '{}';
    }
}
