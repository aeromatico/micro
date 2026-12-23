<?php namespace Aero\Viral\Jobs;

use Aero\Viral\Classes\VideoStudio;
use Aero\Viral\Models\CharacterVideo;
use Cache;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Envía el video a HeyGen y revisa cada 30 s hasta que esté listo (máx. ~30 min). */
class GenerateCharacterVideo implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public const MAX_CHECKS = 60;

    public int $tries = 1;
    public int $timeout = 300;

    public function __construct(public int $videoId, public int $checks = 0)
    {
    }

    public function handle(): void
    {
        // El candado evita que dos workers envíen (y paguen) el mismo video.
        $lock = Cache::lock('aero.viral.video.' . $this->videoId, $this->timeout);
        if (!$lock->get()) {
            return;
        }

        try {
            $video = CharacterVideo::find($this->videoId);
            if (!$video || !in_array($video->status, ['queued', 'producing'], true)) {
                return;
            }

            try {
                if (!$video->provider_ref) {
                    VideoStudio::submit($video);
                }
                if (VideoStudio::poll($video)) {
                    return;
                }
            } catch (\Throwable $e) {
                // Sin provider_ref no llegó a enviarse. Con él ya está pagado: se sigue consultando.
                if (!$video->provider_ref) {
                    VideoStudio::fail($video, $e->getMessage());

                    return;
                }
                \Log::warning("Viral: consulta del video {$video->id}: " . $e->getMessage());
            }

            if ($this->checks >= self::MAX_CHECKS) {
                VideoStudio::fail($video, 'El video tardó demasiado. Revisa el panel de HeyGen antes de repetirlo.');

                return;
            }

            static::dispatch($this->videoId, $this->checks + 1)->delay(now()->addSeconds(30));
        } finally {
            $lock->release();
        }
    }
}
