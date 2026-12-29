<?php

namespace App\Console\Commands;

use App\Domain\System\Mail\SystemAlertMail;
use App\Domain\System\Services\SystemMonitor;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Monitoreo del servidor (Fase 14). Corre cada 5 minutos desde el programador.
 * Si hay problemas, avisa por correo a los usuarios con permiso de sistema (y a FLUX_ALERT_EMAIL),
 * sin repetir el mismo aviso más de una vez cada FLUX_ALERT_REPEAT_HOURS horas.
 */
class MonitorCommand extends Command
{
    protected $signature = 'flux:monitorear {--sin-correo : Solo muestra el resultado, no envía avisos}';

    protected $description = 'Revisa procesos en segundo plano, respaldos, disco y colas, y avisa por correo si algo falla';

    public function handle(SystemMonitor $monitor): int
    {
        $problems = $monitor->problems();
        if ($problems === []) {
            $this->info('Todo en orden.');

            return self::SUCCESS;
        }

        foreach ($problems as $problem) {
            $this->warn("{$problem['label']}: {$problem['detail']}");
            Log::warning('Monitoreo: '.$problem['label'], ['detalle' => $problem['detail']]);
        }

        if ($this->option('sin-correo')) {
            return self::FAILURE;
        }

        $hours = max(1, (int) config('flux.alert_repeat_hours'));
        $new = array_values(array_filter($problems, fn ($p) => Cache::add('flux:monitor:'.$p['key'], true, now()->addHours($hours))));
        $recipients = $this->recipients();
        if ($new !== [] && $recipients !== []) {
            try {
                Mail::to($recipients)->send(new SystemAlertMail($new));
                $this->info('Aviso enviado a: '.implode(', ', $recipients));
            } catch (\Throwable $e) {
                // Si el correo falla, se reintenta en la próxima pasada
                foreach ($new as $p) {
                    Cache::forget('flux:monitor:'.$p['key']);
                }
                Log::error('Monitoreo: no se pudo enviar el aviso por correo', ['error' => $e->getMessage()]);
                $this->error('No se pudo enviar el aviso por correo: '.$e->getMessage());
            }
        }

        return self::FAILURE;
    }

    /** @return list<string> */
    private function recipients(): array
    {
        $emails = User::query()->where('status', 'active')->get()
            ->filter(fn (User $u) => $u->can('system.view'))
            ->pluck('email');
        if (filled(config('flux.alert_email'))) {
            $emails->push(config('flux.alert_email'));
        }

        return $emails->map(fn ($e) => mb_strtolower(trim($e)))->unique()->values()->all();
    }
}
