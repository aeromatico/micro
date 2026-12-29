<?php namespace Aero\Viral\Console;

use Aero\Viral\Classes\Ads\AdBilling;
use Aero\Viral\Classes\Ads\AdFactory;
use Aero\Viral\Models\Ad;
use Illuminate\Console\Command;

/** Diseña los Ads IA en cola. Se queda atento casi un minuto para que no haya que esperar al cron. */
class DesignAds extends Command
{
    protected $signature = 'viral:design-ads {--watch=55 : segundos esperando pedidos}';

    protected $description = 'Diseña los anuncios IA pendientes.';

    public function handle(): int
    {
        foreach (Ad::where('status', 'working')->where('updated_at', '<', now()->subMinutes(20))->get() as $stuck) {
            $this->fail_($stuck, 'El diseño se interrumpió. Vuelve a pedirlo.');
        }

        $until = time() + (int) $this->option('watch');
        do {
            $ad = Ad::where('status', 'queued')->orderBy('id')->first();
            if (!$ad) {
                sleep(3);
                continue;
            }
            if (!Ad::where('id', $ad->id)->where('status', 'queued')->update(['status' => 'working', 'updated_at' => now()])) {
                continue;
            }
            $ad->refresh();
            try {
                AdFactory::produce($ad);
                $this->info("Anuncio {$ad->id} listo.");
            } catch (\Throwable $e) {
                \Log::error("Viral: anuncio IA {$ad->id}: " . $e->getMessage());
                $this->fail_($ad, $e->getMessage());
                $this->error($e->getMessage());
            }
        } while (time() < $until);

        return self::SUCCESS;
    }

    protected function fail_(Ad $ad, string $reason): void
    {
        $ad->status = 'failed';
        $ad->error_message = mb_substr($reason, 0, 400);
        $ad->save();
        AdBilling::refund($ad);
    }
}
