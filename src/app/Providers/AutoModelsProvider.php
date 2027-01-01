<?php

namespace App\Providers;

use App\Architecture\ModuleRegistry;
use Illuminate\Support\ServiceProvider;

/**
 * Registriert die explizit in `config/model_modules.php` deklarierten Modulverträge.
 *
 * Die frühere Laufzeitsuche im Dateisystem ist entfernt; neue Modelle werden
 * bewusst in der Modulregistrierung ergänzt.
 */
class AutoModelsProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void {}

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        app(ModuleRegistry::class)->registerContracts($this->app);
    }
}
