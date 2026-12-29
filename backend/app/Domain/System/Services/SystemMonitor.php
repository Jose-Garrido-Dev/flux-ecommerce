<?php

namespace App\Domain\System\Services;

use App\Domain\System\Models\SystemHeartbeat;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Salud del servidor (Fase 14): procesos en segundo plano, respaldos, disco y colas.
 * La usan las alertas del escritorio y el comando flux:monitorear, que avisa por correo.
 * No depende de servicios externos: todo se mide en el mismo servidor.
 */
class SystemMonitor
{
    /**
     * Problemas detectados ahora. Lista vacía = todo bien.
     *
     * @return list<array{key: string, label: string, detail: string, color: string}>
     */
    public function problems(): array
    {
        return array_values(array_filter([
            $this->background(),
            $this->backup(),
            $this->disk(),
            $this->queue(),
            $this->failedJobs(),
        ]));
    }

    /** Último respaldo exitoso y último fallo registrado por infra/scripts/backup.sh. */
    public function backupStatus(): array
    {
        $beats = SystemHeartbeat::query()->whereIn('name', ['backup', 'backup_failed'])->pluck('last_seen_at', 'name');

        return ['last_ok' => $beats['backup'] ?? null, 'last_failed' => $beats['backup_failed'] ?? null];
    }

    /** Espacio del disco donde están la base de archivos y los registros. */
    public function diskStatus(?string $path = null): ?array
    {
        $path ??= storage_path();
        $free = @disk_free_space($path);
        $total = @disk_total_space($path);
        if ($free === false || $total === false || $total <= 0) {
            return null;
        }

        return ['free' => (float) $free, 'total' => (float) $total, 'percent' => $free / $total * 100];
    }

    private function background(): ?array
    {
        $stale = collect(['scheduler' => 'programador de tareas', 'worker' => 'procesador de colas'])
            ->filter(function ($label, $name) {
                $seen = SystemHeartbeat::query()->where('name', $name)->value('last_seen_at');

                return ! $seen || now()->diffInMinutes($seen, true) > 3;
            });

        return $stale->isEmpty() ? null : [
            'key' => 'background',
            'label' => 'Tareas programadas detenidas',
            'detail' => 'Sin señal de: '.$stale->implode(', ').'. Correos, reservas y despachos dependen de ellos.',
            'color' => 'danger',
        ];
    }

    private function backup(): ?array
    {
        ['last_ok' => $ok, 'last_failed' => $failed] = $this->backupStatus();
        $max = max(1, (int) config('flux.backup_max_hours'));

        if ($failed && (! $ok || $failed->greaterThan($ok))) {
            return ['key' => 'backup_failed', 'label' => 'El último respaldo falló',
                'detail' => 'Falló el '.$this->date($failed).'. Revisa el registro del respaldo en el servidor (sección 7 de la guía de instalación).',
                'color' => 'danger'];
        }
        if (! $ok) {
            return ['key' => 'backup_missing', 'label' => 'No hay respaldos registrados',
                'detail' => 'Programa el respaldo diario en el servidor (sección 7 de la guía de instalación).',
                'color' => 'danger'];
        }
        if (now()->diffInHours($ok, true) > $max) {
            return ['key' => 'backup_old', 'label' => 'Respaldo atrasado',
                'detail' => 'El último respaldo exitoso es del '.$this->date($ok)."; se esperaba uno cada {$max} horas como máximo.",
                'color' => 'danger'];
        }

        return null;
    }

    private function disk(): ?array
    {
        $disk = $this->diskStatus();
        if (! $disk) {
            return null;
        }
        $gb = $disk['free'] / 1024 ** 3;
        if ($disk['percent'] >= (int) config('flux.disk_min_free_percent') && $gb >= (float) config('flux.disk_min_free_gb')) {
            return null;
        }

        return ['key' => 'disk', 'label' => 'Poco espacio en disco',
            'detail' => sprintf('Quedan %s GB libres (%s %%). Sin espacio fallan los pedidos, las imágenes y los respaldos.',
                number_format($gb, 1, ',', '.'), number_format($disk['percent'], 1, ',', '.')),
            'color' => 'danger'];
    }

    private function queue(): ?array
    {
        if (! Schema::hasTable('jobs')) {
            return null;
        }
        $minutes = max(1, (int) config('flux.queue_max_wait_minutes'));
        $late = DB::table('jobs')->whereNull('reserved_at')
            ->where('available_at', '<=', now()->subMinutes($minutes)->getTimestamp())->count();

        return $late === 0 ? null : ['key' => 'queue', 'label' => 'Cola de tareas atrasada',
            'detail' => "{$late} tareas esperan hace más de {$minutes} minutos (correos, exportaciones, avisos a la tienda).",
            'color' => 'warning'];
    }

    private function failedJobs(): ?array
    {
        if (! Schema::hasTable('failed_jobs')) {
            return null;
        }
        $count = DB::table('failed_jobs')->where('failed_at', '>=', now()->subDay())->count();

        return $count === 0 ? null : ['key' => 'failed_jobs', 'label' => 'Tareas en segundo plano fallidas',
            'detail' => "{$count} en las últimas 24 horas. Revisa el registro del servidor.", 'color' => 'danger'];
    }

    private function date(\DateTimeInterface $at): string
    {
        return Carbon::instance($at)->timezone(config('flux.display_timezone'))->format('d-m-Y H:i');
    }
}
