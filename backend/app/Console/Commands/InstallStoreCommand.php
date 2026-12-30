<?php

namespace App\Console\Commands;

use App\Domain\System\Services\AuditLogger;
use App\Domain\System\Services\SettingsRepository;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

/**
 * Fase 15: datos iniciales de una tienda nueva. Lo llama infra/scripts/instalar.sh después del
 * primer despliegue; también sirve a mano. No borra ni reemplaza datos que ya se cargaron en el panel,
 * salvo con --reemplazar.
 */
class InstallStoreCommand extends Command
{
    protected $signature = 'flux:instalar
        {--tienda= : Nombre de la tienda}
        {--correo-contacto= : Correo de contacto que se muestra en la tienda y recibe avisos de pedidos}
        {--reemplazar : Reemplaza el nombre y el correo aunque ya estén cargados}';

    protected $description = 'Carga el nombre y el correo de contacto de una tienda nueva';

    public function handle(SettingsRepository $settings, AuditLogger $audit): int
    {
        $data = ['tienda' => trim((string) $this->option('tienda')), 'correo' => trim((string) $this->option('correo-contacto'))];
        $validator = Validator::make($data, [
            'tienda' => ['required', 'string', 'max:80'],
            'correo' => ['nullable', 'email', 'max:190'],
        ], [], ['tienda' => 'nombre de la tienda', 'correo' => 'correo de contacto']);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $current = $settings->group('business');
        $values = [];
        if ($this->option('reemplazar') || blank($current['store_name'] ?? null)) {
            $values['store_name'] = $data['tienda'];
        }
        if ($data['correo'] !== '' && ($this->option('reemplazar') || blank($current['contact_email'] ?? null))) {
            $values['contact_email'] = mb_strtolower($data['correo']);
        }

        if ($values === []) {
            $this->info('La tienda ya tenía nombre y correo de contacto: no se cambió nada (usa --reemplazar para cambiarlos).');

            return self::SUCCESS;
        }

        $settings->putMany('business', $values);
        $audit->record('Setting.installed', null, [], $values);
        $this->info('Datos de la tienda cargados: '.implode(', ', array_map(fn ($k, $v) => "$k = $v", array_keys($values), $values)));

        return self::SUCCESS;
    }
}
