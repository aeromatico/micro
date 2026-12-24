<?php namespace Aero\Viral\Tests;

use Aero\Producer\Models\Credential;
use Aero\Viral\Classes\VideoStudio;
use Aero\Viral\Components\ViralCharacters;
use Aero\Viral\Models\Character;
use Aero\Viral\Models\CharacterVideo;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use October\Rain\Exception\ApplicationException;
use PluginTestCase;

class VideoStudioTest extends PluginTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->app->register(\Aero\Producer\Plugin::class);
        \System\Classes\UpdateManager::instance()->updatePlugin('Aero.Producer');
        Cache::flush();
        Queue::fake();
        Credential::create(['provider' => 'heygen', 'label' => 'h', 'api_key' => 'k', 'is_active' => true]);
        Credential::create(['provider' => 'elevenlabs', 'label' => 'e', 'api_key' => 'k', 'is_active' => true]);
        Http::preventStrayRequests();
        Http::fake([
            'api.elevenlabs.io/v2/voices*' => Http::response(['voices' => [['voice_id' => 'v1', 'name' => 'Lautaro - Host']]]),
            'api.elevenlabs.io/v1/text-to-speech/*' => Http::response('mp3'),
            'api.heygen.com/v3/avatars/looks*' => Http::response(['data' => [
                ['id' => 'look1', 'name' => 'Saco', 'group_id' => 'g1', 'avatar_type' => 'photo_avatar', 'status' => 'completed'],
                ['id' => 'look2', 'name' => 'Polera', 'group_id' => 'g1', 'avatar_type' => 'digital_twin', 'status' => 'completed'],
                ['id' => 'ajeno', 'name' => 'Otro', 'group_id' => 'g2', 'status' => 'completed'],
            ]]),
            'api.heygen.com/v3/avatars*' => Http::response(['data' => [
                ['id' => 'g1', 'name' => 'Lautaro', 'looks_count' => 2, 'default_voice_id' => 'dv'],
                ['id' => 'g2', 'name' => 'Amparo', 'looks_count' => 1],
            ]]),
            'api.heygen.com/v3/assets' => Http::response(['data' => ['asset_id' => 'a1']]),
            'api.heygen.com/v3/videos' => Http::response(['data' => ['video_id' => 'vid1']]),
        ]);
    }

    protected function character(?string $group = 'g1'): Character
    {
        $c = new Character;
        $c->forceFill(['name' => 'Lautaro', 'uuid' => (string) \Str::uuid(), 'is_active' => true]);
        \DB::table($c->table)->where('heygen_group_id', $group)->update(['heygen_group_id' => null]);
        $id = \DB::table($c->table)->insertGetId($c->getAttributes() + ['heygen_group_id' => $group]);

        return Character::find($id);
    }

    protected function sentVideoBody(): array
    {
        return Http::recorded(fn ($r) => $r->url() === 'https://api.heygen.com/v3/videos')->first()[0]->data();
    }

    public function testDefaultVoiceSendsScriptWithoutVoiceId(): void
    {
        $video = VideoStudio::request($this->character(), 1, ['script' => 'Hola', 'aspect_ratio' => '4:5', 'background' => 'original']);
        VideoStudio::submit($video);

        $body = $this->sentVideoBody();
        $this->assertSame(['avatar', 'look1', 'Hola', '4:5'], [$body['type'], $body['avatar_id'], $body['script'], $body['aspect_ratio']]);
        $this->assertArrayNotHasKey('voice_id', $body);
        $this->assertArrayNotHasKey('audio_asset_id', $body);
        $this->assertSame(['vid1', 'producing'], [$video->provider_ref, $video->status]);
    }

    public function testElevenVoiceSendsAudioInsteadOfScript(): void
    {
        $video = VideoStudio::request($this->character(), 1, ['script' => 'Hola', 'voice' => 'v1', 'captions' => '1']);
        VideoStudio::submit($video);

        $body = $this->sentVideoBody();
        $this->assertSame('a1', $body['audio_asset_id']);
        $this->assertArrayNotHasKey('script', $body);
        $this->assertSame('srt', $body['caption']['file_format']);
    }

    public function testImageBackgroundIsUploadedAndIncludedInVideo(): void
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/a5sAAAAASUVORK5CYII=');
        $file = \Illuminate\Http\UploadedFile::fake()->createWithContent('fondo.png', $png);
        $video = VideoStudio::request($this->character(), 1, ['script' => 'Hola', 'background' => 'image', 'background_image' => $file]);
        VideoStudio::submit($video);

        $body = $this->sentVideoBody();
        $this->assertSame(['type' => 'image', 'asset_id' => 'a1'], $body['background']);
        $this->assertTrue($body['remove_background']);
    }

    public function testRejectsBeforeSpending(): void
    {
        $linked = $this->character();
        $unlinked = $this->character(null);
        foreach ([
            [$linked, ['script' => '']],
            [$linked, ['script' => str_repeat('a', VideoStudio::MAX_SCRIPT + 1)]],
            [$linked, ['script' => 'x', 'voice' => 'otra']],
            [$unlinked, ['script' => 'x']],
            [$linked, ['script' => 'x', 'look_id' => 'ajeno']],
            [$linked, ['script' => 'x', 'look_id' => 'look2', 'motion_prompt' => 'saluda']],
        ] as [$c, $input]) {
            try {
                VideoStudio::request($c, 1, $input);
                $this->fail('Debía fallar: ' . json_encode($input));
            } catch (ApplicationException $e) {
                $this->assertNotEmpty($e->getMessage());
            }
        }
        $this->assertSame(0, CharacterVideo::count());

        VideoStudio::request($linked, 1, ['script' => 'uno']);
        $this->expectException(ApplicationException::class);
        VideoStudio::request($linked, 1, ['script' => 'dos']);
    }

    public function testVisitorsCannotGenerateNorTestVoices(): void
    {
        foreach (['onGenerate', 'onVoiceSample', 'onVideoStatus'] as $handler) {
            try {
                (new ViralCharacters)->{$handler}();
                $this->fail($handler);
            } catch (ApplicationException $e) {
                $this->assertStringContainsString('solo está disponible', $e->getMessage());
            }
        }
        Http::assertNothingSent();
    }

    public function testChosenLookIsTheOneProduced(): void
    {
        $video = VideoStudio::request($this->character(), 1, ['script' => 'Hola', 'look_id' => 'look2']);
        VideoStudio::submit($video);

        $this->assertSame('look2', $this->sentVideoBody()['avatar_id']);
    }

    public function testCatalogShowsOnlyChosenAvatarsWithTheirLooks(): void
    {
        $this->character();
        $this->character(null);
        $catalog = ViralCharacters::catalog();

        $this->assertCount(1, $catalog);
        $this->assertSame(['look1', 'look2'], array_column($catalog[0]['looks'], 'id'));
    }

    public function testCreatingTakesNameFromAvatarAndRejectsRepeats(): void
    {
        $this->assertSame('Amparo', Character::create(['heygen_group_id' => 'g2'])->name);
        $this->expectException(\October\Rain\Database\ModelException::class);
        Character::create(['heygen_group_id' => 'g2']);
    }

    public function testLinkByNameOnlyWhenUnambiguous(): void
    {
        $a = $this->character(null);
        $r = VideoStudio::linkByName([['id' => 'g1', 'name' => 'Lautaro'], ['id' => 'g3', 'name' => 'Lautaro 2']]);
        $this->assertSame(['Lautaro'], $r['pending']);
        VideoStudio::linkByName([['id' => 'g1', 'name' => 'Lautaro']]);
        $this->assertSame('g1', $a->fresh()->heygen_group_id);
    }
}
