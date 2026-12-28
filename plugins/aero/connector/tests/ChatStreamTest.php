<?php namespace Aero\Connector\Tests;

use Aero\Connector\Drivers\AiOpenAiCompatibleDriver;
use Aero\Connector\Models\Connector;
use Illuminate\Support\Facades\Http;
use PluginTestCase;

/** Una respuesta entregada por partes llega igual que sin partes; si se corta, es un error (no media respuesta). */
class ChatStreamTest extends PluginTestCase
{
    protected function ask(string $sse, array &$seen, string $type = 'text/event-stream')
    {
        Http::fake(['*' => Http::response($sse, 200, ['Content-Type' => $type])]);
        $c = new Connector();
        $c->type = 'ai_openai_compatible';
        $c->provider_hint = 'openai';
        $c->base_url = 'https://ia.test/v1';
        $c->config = [];
        $c->credentials = ['api_key' => 'x'];

        return (new AiOpenAiCompatibleDriver())->send($c, ['prompt' => 'hola', 'on_text' => function ($t) use (&$seen) {
            $seen[] = $t;
        }]);
    }

    protected function part(array $delta, array $more = []): string
    {
        return 'data: ' . json_encode(['model' => 'm', 'choices' => [['index' => 0, 'delta' => $delta]]] + $more) . "\n\n";
    }

    public function testTextArrivesInPartsAndIsRebuilt(): void
    {
        $seen = [];
        $r = $this->ask($this->part(['role' => 'assistant']) . $this->part(['content' => 'Hola, ']) . $this->part(['content' => 'ñandú'], ['usage' => ['total_tokens' => 9]]) . "data: [DONE]\n\n", $seen);

        $this->assertTrue($r->successful);
        $this->assertSame(['Hola, ', 'Hola, ñandú'], $seen);
        $this->assertSame('Hola, ñandú', $r->body['choices'][0]['message']['content']);
        $this->assertSame(9, $r->body['usage']['total_tokens']);
        Http::assertSent(fn ($q) => $q['stream'] === true && !isset($q['on_text']));
    }

    public function testToolCallsAreRebuilt(): void
    {
        $seen = [];
        $r = $this->ask(
            $this->part(['tool_calls' => [['index' => 0, 'id' => 'a', 'type' => 'function', 'function' => ['name' => 'buscar', 'arguments' => '{"q":']]]])
            . $this->part(['tool_calls' => [['index' => 0, 'function' => ['arguments' => '"x"}']]]])
            . $this->part(['tool_calls' => [['index' => 1, 'id' => 'b', 'function' => ['name' => 'menu']]]]) . 'data: [DONE]' . "\n", $seen);
        $calls = $r->body['choices'][0]['message']['tool_calls'];

        $this->assertSame([], $seen);
        $this->assertSame(['a', 'buscar', '{"q":"x"}'], [$calls[0]['id'], $calls[0]['function']['name'], $calls[0]['function']['arguments']]);
        $this->assertSame(['b', '{}'], [$calls[1]['id'], $calls[1]['function']['arguments']]);
    }

    public function testACutStreamIsAnError(): void
    {
        $seen = [];
        $this->assertFalse($this->ask($this->part(['content' => 'Hol']), $seen)->successful);
    }

    public function testAProviderThatIgnoresStreamStillWorks(): void
    {
        $seen = [];
        $r = $this->ask(json_encode(['choices' => [['message' => ['content' => 'ok']]]]), $seen, 'application/json');
        $this->assertSame('ok', $r->body['choices'][0]['message']['content']);
    }
}
