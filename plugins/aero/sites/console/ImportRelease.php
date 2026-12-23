<?php namespace Aero\Sites\Console;

use Aero\Sites\Classes\Releases\ReleaseStore;
use Aero\Sites\Models\Tenant;
use Illuminate\Console\Command;

/** Importa una carpeta con un sitio estático como versión de portada de un tenant. */
class ImportRelease extends Command
{
    protected $signature = 'aero.sites:import-release {handle} {dir} {--source=upload} {--label=} {--publish}';
    protected $description = 'Importa una carpeta (index.html + archivos) como versión de portada de un tenant.';

    public function handle(): int
    {
        $tenant = Tenant::where('handle', $this->argument('handle'))->first();
        $dir = rtrim($this->argument('dir'), '/');

        if (!$tenant || !is_dir($dir)) {
            $this->error('Tenant o carpeta inexistente.');
            return self::FAILURE;
        }

        $source = $this->option('source') === 'ai' ? 'ai' : 'upload';
        $release = ReleaseStore::fromDirectory($tenant, $dir, $source, $this->option('label') ?: null);

        foreach ($release->report['warnings'] ?? [] as $warning) {
            $this->warn($warning);
        }
        if ($this->option('publish')) {
            $release->publish();
        }

        $this->info('Versión #' . $release->id . ($this->option('publish') ? ' publicada.' : ' en borrador.') . ' Vista previa: ' . $release->previewUrl());

        return self::SUCCESS;
    }
}
