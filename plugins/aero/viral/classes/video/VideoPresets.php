<?php namespace Aero\Viral\Classes\Video;

use Aero\Viral\Models\AiVideo;
use Aero\Viral\Models\VideoPreset;
use ApplicationException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class VideoPresets
{
    /** Carpeta de las imágenes de una plantilla. */
    public static function path(VideoPreset $preset): string
    {
        return storage_path('app/viral-videos/presets/' . $preset->slug);
    }

    /** Instala una plantilla que viene con el plugin (presets/{slug}). Repetirlo la actualiza. */
    public static function install(string $slug, string $name): VideoPreset
    {
        $source = plugins_path('aero/viral/presets/' . $slug);
        $preset = VideoPreset::firstOrNew(['slug' => $slug]);
        $preset->name = $name;
        if (\Schema::hasColumn($preset->getTable(), 'account')) {
            $preset->account = \Aero\Viral\Classes\Account::masterKey();
        }
        $preset->config = json_decode(File::get($source . '/preset.json'), true);
        $preset->save();
        File::ensureDirectoryExists(self::path($preset));
        File::isDirectory($source . '/img') && File::copyDirectory($source . '/img', self::path($preset));

        return $preset;
    }

    /** Guarda el estilo de un video ya producido como plantilla nueva. */
    public static function fromVideo(AiVideo $video, string $name): VideoPreset
    {
        $name = trim(mb_substr($name, 0, 80));
        if ($name === '') {
            throw new ApplicationException('Ponle un nombre a la plantilla.');
        }
        if ($video->status !== 'ready') {
            throw new ApplicationException('Solo se puede guardar un video terminado.');
        }

        $preset = VideoPreset::create([
            'name'   => $name,
            'account' => \Aero\Viral\Classes\Account::masterKey(),
            'slug'   => Str::slug($name) . '-' . Str::lower(Str::random(5)),
            'config' => array_diff_key((array) $video->config, ['words' => 1, 'example' => 1]),
        ]);
        File::ensureDirectoryExists(self::path($preset));
        File::copyDirectory(VideoFactory::workPath($video) . '/assets/img', self::path($preset));

        return $preset;
    }
}
