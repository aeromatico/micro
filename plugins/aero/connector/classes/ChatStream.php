<?php namespace Aero\Connector\Classes;

use Psr\Http\Message\StreamInterface;

/**
 * Lee una respuesta de Chat Completions entregada por partes (SSE) y la rearma con la
 * misma forma que tendría sin `stream`, para que nadie más note la diferencia. Mientras
 * llega, avisa con el texto acumulado.
 */
class ChatStream
{
    /** @return array{0: ?array, 1: ?string} cuerpo rearmado (null si quedó a medias) y error */
    public static function read(StreamInterface $stream, callable $onText, float $deadline): array
    {
        $buffer = '';
        $body = [];
        $message = ['role' => 'assistant', 'content' => null];
        $calls = [];
        $finish = null;
        $done = false;

        while (!$done && !$stream->eof()) {
            $chunk = $stream->read(4096);

            // Un proveedor que deja de hablar no puede retener el proceso.
            if (microtime(true) > $deadline || ($chunk === '' && $stream->getMetadata('timed_out'))) {
                return [null, 'La respuesta tardó demasiado.'];
            }

            $buffer .= $chunk;

            while (($end = strpos($buffer, "\n")) !== false) {
                $line = trim(substr($buffer, 0, $end));
                $buffer = substr($buffer, $end + 1);

                if (!str_starts_with($line, 'data:')) {
                    continue;
                }

                $data = trim(substr($line, 5));

                if ($data === '[DONE]') {
                    $done = true;
                    break;
                }

                $part = json_decode($data, true);

                if (!is_array($part)) {
                    continue;
                }

                if (!empty($part['error'])) {
                    return [null, is_array($part['error']) ? (string) ($part['error']['message'] ?? 'Error del proveedor') : (string) $part['error']];
                }

                $body = array_filter(array_diff_key($part, ['choices' => 1]), fn ($v) => $v !== null) + $body;
                $choice = $part['choices'][0] ?? [];
                $finish = $choice['finish_reason'] ?? $finish;
                $before = $message['content'];

                foreach ((array) ($choice['delta'] ?? []) as $key => $value) {
                    if ($key === 'tool_calls') {
                        static::mergeCalls($calls, (array) $value);
                    }
                    elseif ($key !== 'role' && $value !== null) {
                        $message[$key] = is_string($value) ? ($message[$key] ?? '') . $value : $value;
                    }
                }

                if ($message['content'] !== $before && $message['content'] !== '') {
                    $onText($message['content']);
                }
            }
        }

        if (!$done && $finish === null) {
            return [null, 'La respuesta se cortó a la mitad.'];
        }

        if ($calls) {
            ksort($calls);
            $message['tool_calls'] = array_values(array_map(function ($call) {
                $call['function']['arguments'] = ($call['function']['arguments'] ?? '') ?: '{}';

                return $call;
            }, $calls));
        }

        return [['object' => 'chat.completion', 'choices' => [['index' => 0, 'message' => $message, 'finish_reason' => $finish]]] + $body, null];
    }

    protected static function mergeCalls(array &$calls, array $parts): void
    {
        foreach ($parts as $part) {
            $i = (int) ($part['index'] ?? 0);
            $calls[$i] ??= ['type' => 'function', 'function' => ['name' => '', 'arguments' => '']];

            foreach ($part as $key => $value) {
                if ($key === 'function') {
                    $calls[$i]['function']['name'] .= (string) ($value['name'] ?? '');
                    $calls[$i]['function']['arguments'] .= (string) ($value['arguments'] ?? '');
                }
                elseif ($key !== 'index' && $value !== null) {
                    $calls[$i][$key] = $value;
                }
            }
        }
    }
}
