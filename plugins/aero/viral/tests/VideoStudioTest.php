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
            'api.heygen.com/v3/assets' => Http::response(['data' => ['asset_id' => 'a1']]),
            'api.heygen.com/v3/videos' => Http::response(['data' => ['video_id' => 'vid1']]),
        ]);
    }

    protected function character(array $over = []): Character
    {
        $c = Character::create(['name' => 'Lautaro', 'outfit_count' => 5, 'is_active' => true]);
        $c->forceFill(array_merge(['heygen_avatar_id' => 'look1', 'heygen_avatar_type' => 'photo_avatar', 'heygen_voice_id' => 'hv'], $over));
        Character::where('id', $c->id)->update($c->only(['heygen_avatar_id', 'heygen_avatar_type', 'heygen_voice_id']));

        return $c->fresh();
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

    public function testRejectsBeforeSpending(): void
    {
        $linked = $this->character();
        $unlinked = $this->character(['heygen_avatar_id' => null]);
        foreach ([
            [$linked, ['script' => '']],
            [$linked, ['script' => str_repeat('a', VideoStudio::MAX_SCRIPT + 1)]],
            [$linked, ['script' => 'x', 'voice' => 'otra']],
            [$unlinked, ['script' => 'x']],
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

    public function testLinkByNameOnlyWhenUnambiguous(): void
    {
        $a = $this->character(['heygen_avatar_id' => null]);
        $r = VideoStudio::linkByName([['id' => 'x', 'name' => 'Lautaro'], ['id' => 'y', 'name' => 'Lautaro saco']]);
        $this->assertSame(['Lautaro'], $r['pending']);
        VideoStudio::linkByName([['id' => 'x', 'name' => 'LAUTARO', 'default_voice_id' => 'dv', 'avatar_type' => 'photo_avatar']]);
        $this->assertSame(['x', 'dv'], [$a->fresh()->heygen_avatar_id, $a->fresh()->heygen_voice_id]);
    }
}
