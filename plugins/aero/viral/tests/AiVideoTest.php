<?php namespace Aero\Viral\Tests;

use Aero\Viral\Classes\Video\Storyboard;
use Aero\Viral\Classes\Video\VideoFactory;
use Aero\Viral\Classes\Video\VideoPresets;
use Illuminate\Support\Facades\File;
use October\Rain\Exception\ApplicationException;
use PluginTestCase;

class AiVideoTest extends PluginTestCase
{
    protected array $made = [];

    public function tearDown(): void
    {
        foreach ($this->made as $video) {
            File::deleteDirectory(VideoFactory::workPath($video));
        }
        parent::tearDown();
    }

    protected function input(array $extra = []): array
    {
        $preset = \Aero\Viral\Models\VideoPreset::firstOrFail();
        $c = $preset->config;

        return $extra + [
            'preset' => $preset->id, 'script' => $c['script'], 'brand_name' => 'HOST', 'brand_say' => 'Bolivia Host',
            'voice' => $c['voice_id'], 'music' => '../../.env', 'instructions' => $c['instructions'],
        ];
    }

    public function testApprovedStoryboardIsReusedOnlyWithTheSameScript(): void
    {
        $this->made[] = $same = VideoFactory::request(1, $this->input());
        $this->made[] = $other = VideoFactory::request(1, $this->input(['script' => 'Un guion completamente distinto al de la plantilla.']));

        $this->assertNotEmpty($same->config['storyboard']);
        $this->assertSame('scream', $same->config['brand']['font']);
        $this->assertNull($same->config['music'], 'Solo pistas de la lista.');
        $this->assertNull($other->config['storyboard']);
    }

    public function testAFolderBringsResourcesAndLogoToTheVideo(): void
    {
        $account = new \Aero\Viral\Classes\Account('admin', 1);
        \DB::table('aero_viral_folders')->insert(['id' => $id = random_int(800000000, 900000000), 'account' => $account->key(), 'name' => 'Carpeta video']);
        $folder = \Aero\Viral\Classes\Library\Library::folder($account, $id);
        foreach (['logo.png', 'local.png'] as $name) {
            $path = sys_get_temp_dir() . '/' . uniqid() . $name;
            imagepng(imagecreatetruecolor(40, 80), $path);
            \Aero\Viral\Classes\Library\Library::import($account, $folder, $path, $name);
        }
        try {
            $this->made[] = $video = VideoFactory::request(1, $this->input(['folder' => $id]));
        } finally {
            \Aero\Viral\Classes\Library\Library::deleteFolder($account, $id);
        }

        $this->assertSame('logo.png', $video->config['logo']);
        $this->assertSame(['imagen1'], array_keys($video->config['images']));
        $this->assertNull($video->config['storyboard'], 'Con recursos nuevos las escenas se diseñan de nuevo.');
    }

    public function testRejectsBadInput(): void
    {
        $this->expectException(ApplicationException::class);
        VideoFactory::request(1, $this->input(['voice' => '../x']));
    }

    public function testWordsAndStoryboardParsing(): void
    {
        $words = VideoFactory::words([
            'characters' => ['H', 'i', ' ', 'y', 'o'],
            'character_start_times_seconds' => [0, .1, .2, .3, .4],
            'character_end_times_seconds' => [.1, .2, .3, .4, .5],
        ]);
        $this->assertSame(['Hi', 'yo'], array_column($words, 'w'));

        $scenes = Storyboard::parse('```json {"scenes":[{"type":"brand"},{"type":"inventada"},{"type":"end"}]} ```');
        $this->assertSame(['brand', 'end'], array_column($scenes, 'type'));
    }

    /** La pantalla y la terminal van a la par: todo campo del formulario existe como opción del CLI. */
    public function testElCliTieneTodosLosCamposDelFormulario(): void
    {
        preg_match_all('/<(?:input|textarea|select)[^>]*\bname="([a-z_]+)"/', file_get_contents(themes_path('viral/pages/videos-ia.htm')), $m);
        $options = (new \Aero\Viral\Console\VideoCli)->getDefinition()->getOptions();

        $this->assertContains('script', $m[1]);
        $this->assertSame([], array_values(array_diff(array_unique($m[1]), array_keys($options))));
    }

    public function testLosEstilosNuevosSeInstalanConGuiaYGuionGraficoValido(): void
    {
        foreach (\Aero\Viral\Classes\Video\Storyboard::LOOKS as $look) {
            $config = json_decode(file_get_contents(plugins_path("aero/viral/presets/{$look}/preset.json")), true);
            $scenes = \Aero\Viral\Classes\Video\Storyboard::parse(json_encode(['scenes' => $config['storyboard']]));

            $this->assertSame($look, $config['look']);
            $this->assertCount(count($config['storyboard']), $scenes);
            $this->assertLessThanOrEqual(\Aero\Viral\Classes\Video\VideoFactory::MAX_SCRIPT, mb_strlen($config['script']));
            $this->assertContains($config['music'], \Aero\Viral\Classes\Video\VideoFactory::GENERATED);
            $this->assertFileExists(plugins_path("aero/viral/styles/{$look}/GUIDE.md"));
            $this->assertFileExists(plugins_path("aero/viral/styles/{$look}/catalog.txt"));
        }
    }

    public function testLaPantallaDivididaPideAlMenosUnaFoto(): void
    {
        $this->expectExceptionMessage('necesita al menos una foto');
        VideoFactory::request(1, $this->input(['layout' => 'split']));
    }
}
