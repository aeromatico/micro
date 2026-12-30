<?php namespace Aero\Viral\Console;

use Aero\Viral\Classes\Account;
use Aero\Viral\Classes\Generations;
use Aero\Viral\Classes\Library\Library;
use Aero\Viral\Classes\Video\Storyboard;
use Aero\Viral\Classes\Video\VideoFactory;
use Aero\Viral\Classes\Video\VideoPresets;
use Aero\Viral\Classes\VideoStudio;
use Aero\Viral\Models\AiVideo;
use Aero\Viral\Models\Folder;
use Aero\Viral\Models\VideoPreset;
use ApplicationException;
use Backend\Models\User;
use Illuminate\Console\Command;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

/**
 * Videos IA desde la terminal, para probar con una sesión de IA. Usa las mismas clases que la pantalla
 * (/videos-ia): lo que se crea aquí aparece allá. Las reglas van en VideoFactory, nunca aquí.
 * Las opciones llevan el nombre de los campos del formulario (tests/AiVideoTest lo comprueba).
 */
class VideoCli extends Command
{
    protected $signature = 'viral:video
        {accion : opciones | guia | lista | ver | crear | escenas | corregir | cuadros | plantilla | carpetas | recursos | subir | borrar}
        {id? : id del video}
        {--preset= : id o slug de la plantilla}
        {--folder= : carpeta de recursos de la cuenta master (id o nombre)}
        {--rol= : para subir: logo | product | screenshot | background | reference | music | presenter | broll}
        {--descripcion= : para subir: qué se ve en el archivo}
        {--script= : guion (texto)}
        {--guion= : archivo con el guion}
        {--brand_name=} {--brand_say=} {--brand_url=} {--accent=} {--voice= : id de ElevenLabs o fish:<id>} {--voice2= : voz de los párrafos que empiezan con «—»} {--music= : archivo, gen:calma|alegre|suspenso|energia|8bit o vacío} {--sfx= : efectos de sonido 1|0} {--instructions=} {--layout= : split = pantalla dividida (tus fotos abajo); vacío = completa}
        {--mode= : normal | turbo}
        {--recurso=* : ruta::descripción (imagen o video)}
        {--logo=} {--audio=}
        {--escenas= : archivo JSON {"scenes":[...]} escrito a mano o por la sesión (no llama a la IA)}
        {--nombre= : nombre de la plantilla nueva}
        {--esperar : esperar a que termine}';

    protected $description = 'Crear y corregir Videos IA desde la terminal.';

    public function handle(): int
    {
        try {
            $action = 'do' . ucfirst((string) $this->argument('accion'));
            if (!method_exists($this, $action)) {
                throw new ApplicationException('Acción desconocida. Usa: opciones, guia, lista, ver, crear, escenas, corregir, cuadros, plantilla, carpetas, recursos, subir o borrar.');
            }
            $this->{$action}();

            return self::SUCCESS;
        } catch (ApplicationException | \RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }

    protected function doOpciones(): void
    {
        $this->json([
            'plantillas' => VideoPreset::orderBy('id')->get()->map(fn ($p) => ['id' => $p->id, 'slug' => $p->slug, 'nombre' => $p->name, 'voz' => $p->config['voice_name'] ?? null])->all(),
            'voces'      => array_map(fn ($v) => ['id' => $v['id'], 'nombre' => $v['name']], VideoStudio::voices()),
            'musica'     => VideoFactory::music(),
            'modos'      => ['normal', 'turbo'],
            'escenas'    => Storyboard::TYPES,
            'limites'    => ['guion' => VideoFactory::MAX_SCRIPT, 'recursos' => VideoFactory::MAX_RESOURCES, 'total_mb' => VideoFactory::MAX_TOTAL_MB],
        ]);
    }

    protected function doGuia(): void
    {
        $look = $this->preset()?->config['look'] ?? 'lamina';
        $this->line(File::get(plugins_path($look === 'lamina' ? 'aero/viral/docs/guia-relato-ilustrado.md' : "aero/viral/styles/{$look}/GUIDE.md")));
    }

    protected function doLista(): void
    {
        $this->json(AiVideo::latest('id')->limit(20)->get()->map(fn ($v) => VideoFactory::present($v))->all());
    }

    protected function doVer(): void
    {
        $video = $this->video();
        $config = (array) $video->config;
        unset($config['words'], $config['storyboard']);
        $this->json(VideoFactory::present($video) + ['pedido' => $config, 'carpeta' => VideoFactory::workPath($video)]);
    }

    protected function doCrear(): void
    {
        $preset = $this->preset();
        $base = (array) ($preset?->config ?? []);
        // Lo que la pantalla rellena al elegir una plantilla.
        $defaults = [
            'script' => $base['script'] ?? '', 'brand_name' => $base['brand']['name'] ?? '', 'brand_say' => $base['brand']['say'] ?? '',
            'brand_url' => $base['brand']['url'] ?? '', 'accent' => $base['brand']['accent'] ?? '', 'voice' => $base['voice_id'] ?? '', 'voice2' => $base['voice2_id'] ?? '',
            'layout' => $base['layout'] ?? '', 'music' => $base['music'] ?? '', 'sfx' => ($base['sfx'] ?? true) ? '1' : '0', 'instructions' => $base['instructions'] ?? '', 'mode' => 'normal',
        ];
        $input = ['preset' => $preset?->id];
        foreach ($defaults as $key => $value) {
            $input[$key] = $this->option($key) ?? $value;
        }
        if ($this->option('guion')) {
            $input['script'] = File::get($this->option('guion'));
        }
        $input['storyboard'] = $this->scenes();
        if ($this->option('folder')) {
            $input['folder'] = $this->folder()->id;
        }

        $files = ['resources' => [], 'logo' => $this->upload($this->option('logo')), 'audio' => $this->upload($this->option('audio'))];
        foreach ($this->option('recurso') as $i => $item) {
            [$path, $about] = explode('::', $item, 2) + [1 => ''];
            $files['resources'][$i] = $this->upload($path);
            $input['descriptions'][$i] = $about;
        }

        $this->finish(VideoFactory::request($this->owner(), $input, $files, true));
    }

    protected function doEscenas(): void
    {
        $scenes = $this->video()->config['storyboard'] ?? null;
        if (!$scenes) {
            throw new ApplicationException('Este video todavía no tiene guion gráfico.');
        }
        $this->json(['scenes' => $scenes]);
    }

    protected function doCorregir(): void
    {
        $changes = array_filter([
            'brand_say' => $this->option('brand_say'), 'brand_url' => $this->option('brand_url'), 'accent' => $this->option('accent'),
            'music' => $this->option('music'), 'sfx' => $this->option('sfx'), 'instructions' => $this->option('instructions'), 'mode' => $this->option('mode'),
            'storyboard' => $this->scenes(),
            'layout' => $this->option('layout'),
        ], fn ($v) => $v !== null);

        $this->finish(VideoFactory::revise($this->video(), $changes, $this->owner()));
    }

    /** Hoja de contacto de un video terminado, para que la sesión pueda mirarlo. */
    protected function doCuadros(): void
    {
        $video = $this->video();
        $source = $video->output_path ? storage_path('app/media/' . $video->output_path) : null;
        if (!$source || !is_file($source)) {
            throw new ApplicationException('El video no está terminado o no está en este servidor.');
        }
        $target = VideoFactory::workPath($video) . '/cuadros.jpg';
        $seconds = (float) trim(Process::run(['ffprobe', '-v', 'error', '-show_entries', 'format=duration', '-of', 'csv=p=0', $source])->output());
        $result = Process::timeout(120)->run(['ffmpeg', '-v', 'error', '-y', '-i', $source,
            '-vf', 'fps=' . (18 / max(1, $seconds)) . ',scale=270:480,tile=6x3', '-frames:v', '1', $target]);
        if ($result->failed()) {
            throw new \RuntimeException($result->errorOutput());
        }
        $this->line($target);
    }

    protected function doPlantilla(): void
    {
        $preset = VideoPresets::fromVideo($this->video(), (string) $this->option('nombre'));
        $this->json(['id' => $preset->id, 'slug' => $preset->slug, 'nombre' => $preset->name]);
    }

    protected function doCarpetas(): void
    {
        $this->json(Library::folders($this->account()));
    }

    protected function doRecursos(): void
    {
        $this->json(Library::assets($this->account(), $this->folder()->id));
    }

    /** Guarda archivos (--recurso=ruta::descripción) en una carpeta; si no existe, se crea. */
    protected function doSubir(): void
    {
        $folder = $this->folder(true);
        $saved = [];
        foreach ($this->option('recurso') as $item) {
            [$path, $about] = explode('::', $item, 2) + [1 => ''];
            $this->upload($path);
            $saved[] = Library::present(Library::import($this->account(), $folder, $path, basename($path), $this->option('rol'), $about ?: (string) $this->option('descripcion')));
        }
        $this->json(['carpeta' => ['id' => $folder->id, 'nombre' => $folder->name], 'guardados' => $saved]);
    }

    protected function doBorrar(): void
    {
        Generations::delete($this->account(), 'video', $this->video()->id);
        $this->line('Borrado.');
    }

    protected function account(): Account
    {
        return new Account('admin', $this->owner());
    }

    protected function folder(bool $create = false): Folder
    {
        $key = trim((string) $this->option('folder'));
        if ($key === '') {
            throw new ApplicationException('Indica --folder=<id o nombre>.');
        }
        $folder = Folder::where('account', $this->account()->key())->where(ctype_digit($key) ? 'id' : 'name', $key)->first();

        return $folder ?? ($create && !ctype_digit($key) ? Library::createFolder($this->account(), $key)
            : throw new ApplicationException('Esa carpeta no existe (mira «carpetas»).'));
    }

    protected function finish(AiVideo $video): void
    {
        while ($this->option('esperar') && !in_array($video->status, ['ready', 'failed'], true)) {
            sleep(10);
            $video->refresh();
        }
        $this->json(VideoFactory::present($video));
    }

    protected function video(): AiVideo
    {
        return AiVideo::find((int) $this->argument('id')) ?? throw new ApplicationException('Indica el id de un video (mira «lista»).');
    }

    protected function preset(): ?VideoPreset
    {
        $key = $this->option('preset');

        return $key === null ? null : (VideoPreset::where('slug', $key)->orWhere('id', (int) $key)->first()
            ?? throw new ApplicationException('Esa plantilla no existe.'));
    }

    protected function scenes(): ?array
    {
        return $this->option('escenas') ? Storyboard::parse(File::get($this->option('escenas'))) : null;
    }

    protected function upload(?string $path): ?UploadedFile
    {
        if (!$path) {
            return null;
        }
        if (!is_file($path)) {
            throw new ApplicationException("No existe el archivo {$path}.");
        }

        return new UploadedFile($path, basename($path), null, null, true);
    }

    /** Los videos de la terminal quedan a nombre del primer superadministrador. */
    protected function owner(): int
    {
        return (int) User::where('is_superuser', true)->orderBy('id')->value('id');
    }

    protected function json(array $data): void
    {
        $this->line(json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
