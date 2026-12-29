<?php

use App\Domain\Ai\Models\AiConversation;
use App\Domain\Ai\Models\AiRequest;
use App\Domain\Ai\Models\AiSetting;
use App\Domain\Ai\Models\AiSuggestion;
use App\Domain\Marketing\Models\Campaign;
use App\Domain\Marketing\Services\AutomationRunner;
use App\Domain\Marketing\Services\CampaignService;
use App\Domain\System\Models\SystemHeartbeat;
use App\Jobs\RecordWorkerHeartbeat;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// Latido del scheduler: el panel y /api/health/ready alertan si deja de correr
Schedule::call(fn () => SystemHeartbeat::beat('scheduler'))
    ->name('flux:heartbeat')
    ->everyMinute();

// Latido del worker de colas: se encola y el worker lo procesa
Schedule::job(new RecordWorkerHeartbeat)->everyMinute();

// Monitoreo (Fase 14): procesos, respaldos, disco y colas; avisa por correo si algo falla
Schedule::command('flux:monitorear')->everyFiveMinutes()->withoutOverlapping();

// Limpieza de trabajos fallidos antiguos (colas en base de datos)
Schedule::command('queue:prune-failed --hours=720')->daily();

// Libera el stock de reservas vencidas (carritos o pedidos sin pagar)
Schedule::command('orders:expire-unpaid')->everyMinute()->withoutOverlapping();
Schedule::command('inventory:expire-reservations')->everyMinute()->withoutOverlapping();

// Marketing (Fase 10): campañas programadas y automatizaciones de correo
Artisan::command('marketing:send-due-campaigns', function (CampaignService $campaigns) {
    $due = Campaign::query()->where('status', 'scheduled')->where('scheduled_at', '<=', now())->get();
    foreach ($due as $campaign) {
        $campaigns->start($campaign);
    }
    $this->info("Campañas iniciadas: {$due->count()}");
})->purpose('Inicia el envío de las campañas programadas que ya llegaron a su hora');

Artisan::command('marketing:run-automations', function (AutomationRunner $runner) {
    foreach ($runner->run() as $trigger => $sent) {
        $this->info("$trigger: $sent correos");
    }
})->purpose('Envía los correos automáticos (bienvenida, carrito abandonado, después de la compra)');

Schedule::command('marketing:send-due-campaigns')->everyMinute()->withoutOverlapping();
Schedule::command('marketing:run-automations')->everyTenMinutes()->withoutOverlapping();

// IA (Fase 12): borra las conversaciones del asistente más antiguas que la retención configurada
// y el historial de solicitudes de más de 13 meses (que no tiene datos personales).
Artisan::command('ai:purge', function () {
    $days = max(1, (int) AiSetting::current()->retention_days);
    $conversations = AiConversation::query()->where('last_activity_at', '<', now()->subDays($days))->delete();
    $requests = AiRequest::query()->where('created_at', '<', now()->subMonths(13))
        ->whereNotIn('id', AiSuggestion::query()->whereNotNull('ai_request_id')->select('ai_request_id'))
        ->delete();
    $this->info("Conversaciones borradas: {$conversations}. Solicitudes antiguas borradas: {$requests}.");
})->purpose('Aplica la retención de conversaciones e historial de la IA');

Schedule::command('ai:purge')->dailyAt('03:30')->withoutOverlapping();
