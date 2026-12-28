<?php

namespace App\Domain\Ai\Services;

use App\Domain\Ai\Data\ChatRequest;
use App\Domain\Ai\Exceptions\AiUnavailable;
use App\Domain\Ai\Models\AiSetting;
use App\Domain\System\Services\AuditLogger;
use App\Models\User;

/**
 * Prueba real contra el proveedor con la configuración guardada. Hasta que pase, la conexión figura
 * como "No verificada". Si después cambia el proveedor, el modelo, la dirección o la clave, vuelve a "No verificada".
 */
class ConnectionTester
{
    public function __construct(private readonly AiGateway $gateway) {}

    /** @return array{ok: bool, message: string} */
    public function run(User $user): array
    {
        $settings = AiSetting::current();
        if (! $settings->exists) {
            return ['ok' => false, 'message' => 'Primero guarda la configuración.'];
        }

        try {
            $session = $this->gateway->open('connection_test', ['type' => 'user', 'id' => $user->id], checkFeature: false);
            $response = $session->chat(new ChatRequest(
                system: 'Eres una prueba de conexión.',
                messages: [['role' => 'user', 'content' => 'Responde solamente con la palabra: listo']],
                maxTokens: 1000,
            ));
            $session->finish();
            $ok = trim($response->text) !== '' && ! $response->refused();
            $message = $ok
                ? 'Conexión correcta con '.($response->model ?: $settings->model).'. Respondió: «'.mb_substr(trim($response->text), 0, 60).'».'
                : 'El proveedor respondió, pero sin texto. Revisa el modelo elegido.';
        } catch (AiUnavailable $e) {
            $ok = false;
            $message = $e->getMessage();
        }

        $settings->forceFill([
            'verified_at' => $ok ? now() : null,
            'verified_fingerprint' => $ok ? $settings->fingerprint() : null,
            'last_check_at' => now(),
            'last_check_message' => mb_substr($message, 0, 500),
        ])->saveQuietly();
        app(AuditLogger::class)->record('AiSetting.tested', $settings, [], ['resultado' => $ok ? 'correcta' : 'fallida', 'detalle' => $message]);

        return ['ok' => $ok, 'message' => $message];
    }
}
