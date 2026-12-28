<?php namespace Aero\Viral\Console;

use Aero\Viral\Classes\Video\VideoFactory;
use Aero\Viral\Models\AiVideo;
use Illuminate\Console\Command;

/** Produce los Videos IA en cola, de uno en uno (el render usa casi todo el servidor). */
class RenderVideos extends Command
{
    protected $signature = 'viral:render-videos';

    protected $description = 'Produce los Videos IA pendientes.';

    public function handle(): int
    {
        // Los que quedaron a medias (reinicio del servidor) se dan por fallidos.
        foreach (AiVideo::whereIn('status', AiVideo::RUNNING)->where('updated_at', '<', now()->subMinutes(40))->get() as $stale) {
            $stale->fail('La producción se interrumpió. Vuelve a generarlo.');
        }

        while ($video = AiVideo::where('status', 'queued')->oldest('id')->first()) {
            if (!AiVideo::where('id', $video->id)->where('status', 'queued')->update(['status' => 'voice', 'updated_at' => now()])) {
                continue;
            }
            $video->refresh();
            try {
                VideoFactory::produce($video);
                $this->info("Video {$video->id} listo.");
            } catch (\Throwable $e) {
                \Log::error("Viral: video IA {$video->id}: " . $e->getMessage());
                $video->fail($e->getMessage());
                $this->error($e->getMessage());
            }
        }

        return self::SUCCESS;
    }
}
