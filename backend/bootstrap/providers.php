<?php

use App\Providers\AppServiceProvider;
use App\Providers\Filament\AdminPanelProvider;
use Custom\CustomServiceProvider;

return [
    AppServiceProvider::class,
    AdminPanelProvider::class,
    // Personalización de un cliente fuera del núcleo (docs/PERSONALIZACION.md): se carga solo si existe
    ...(class_exists(CustomServiceProvider::class) ? [CustomServiceProvider::class] : []),
];
