<?php

namespace App\Domain\Ai\Exceptions;

use RuntimeException;

/**
 * La IA no se puede usar ahora (apagada, sin presupuesto, límite alcanzado, proveedor con error...).
 * $reason es un código estable; getMessage() es el texto en español para mostrar.
 */
class AiUnavailable extends RuntimeException
{
    public const MESSAGES = [
        'disabled' => 'La IA está desactivada. Actívala en Inteligencia → Configuración de IA.',
        'feature_disabled' => 'Esta función de IA está desactivada en la configuración.',
        'not_configured' => 'Falta completar la configuración de la IA (proveedor, modelo, clave, precios y presupuesto).',
        'budget' => 'Se alcanzó el presupuesto mensual de IA. Se reanuda el próximo mes o al aumentar el presupuesto.',
        'rate_limited' => 'Se alcanzó el límite de solicitudes de IA. Espera un momento e inténtalo de nuevo.',
        'provider' => 'El proveedor de IA no respondió correctamente. Inténtalo de nuevo más tarde.',
        'invalid_output' => 'La IA devolvió una respuesta con formato inválido. Inténtalo de nuevo.',
        'refused' => 'La IA no quiso responder esta solicitud.',
    ];

    public function __construct(public readonly string $reason, ?string $message = null, public readonly int $retryAfter = 0)
    {
        parent::__construct($message ?? (self::MESSAGES[$reason] ?? self::MESSAGES['provider']));
    }
}
