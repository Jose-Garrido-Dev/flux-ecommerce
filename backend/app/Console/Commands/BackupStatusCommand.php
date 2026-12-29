<?php

namespace App\Console\Commands;

use App\Domain\System\Models\SystemHeartbeat;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Lo llama infra/scripts/backup.sh al terminar: registra si el respaldo salió bien o falló.
 * El escritorio y flux:monitorear avisan si falló o si pasa demasiado tiempo sin respaldo.
 */
class BackupStatusCommand extends Command
{
    protected $signature = 'flux:respaldo-registrar {estado : ok o fallido} {--detalle= : Carpeta del respaldo o motivo del fallo}';

    protected $description = 'Registra el resultado del último respaldo (lo usa infra/scripts/backup.sh)';

    public function handle(): int
    {
        $state = $this->argument('estado');
        if (! in_array($state, ['ok', 'fallido'], true)) {
            $this->error('El estado debe ser "ok" o "fallido".');

            return self::INVALID;
        }

        SystemHeartbeat::beat($state === 'ok' ? 'backup' : 'backup_failed');
        $detail = (string) $this->option('detalle');
        $state === 'ok'
            ? Log::info('Respaldo exitoso', ['detalle' => $detail])
            : Log::error('Respaldo fallido', ['detalle' => $detail]);
        $this->info($state === 'ok' ? 'Respaldo registrado.' : 'Fallo del respaldo registrado.');

        return self::SUCCESS;
    }
}
