<?php namespace Aero\Viral\Console;

use Aero\Viral\Classes\Logo\LogoBilling;
use Aero\Viral\Classes\Logo\LogoFactory;
use Aero\Viral\Models\Logo;
use Illuminate\Console\Command;

/** Diseña los Logos IA en cola. Se queda atento casi un minuto para que no haya que esperar al cron. */
class DesignLogos extends Command
{
    protected $signature = 'viral:design-logos {--watch=55 : segundos esperando pedidos}';

    protected $description = 'Diseña los Logos IA pendientes.';

    public function handle(): int
    {
        foreach (Logo::where('status', 'working')->where('updated_at', '<', now()->subMinutes(20))->get() as $stuck) {
            $stuck->status = 'failed';
            $stuck->error_message = 'El diseño se interrumpió. Vuelve a pedirlo.';
            $stuck->save();
            LogoBilling::refund($stuck);
        }

        $until = time() + (int) $this->option('watch');
        do {
            $logo = Logo::where('status', 'queued')->orderBy('id')->first();
            if (!$logo) {
                sleep(3);
                continue;
            }
            if (!Logo::where('id', $logo->id)->where('status', 'queued')->update(['status' => 'working', 'updated_at' => now()])) {
                continue;
            }
            $logo->refresh();
            try {
                LogoFactory::produce($logo);
                $this->info("Logo {$logo->id} listo.");
            } catch (\Throwable $e) {
                \Log::error("Viral: logo IA {$logo->id}: " . $e->getMessage());
                $logo->status = 'failed';
                $logo->error_message = mb_substr($e->getMessage(), 0, 400);
                $logo->save();
                LogoBilling::refund($logo);
                $this->error($e->getMessage());
            }
        } while (time() < $until);

        return self::SUCCESS;
    }
}
