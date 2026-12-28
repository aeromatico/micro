<?php namespace Aero\Workspaces\Classes\Llm;

use Aero\Chatbots\Classes\AiToolRegistry;
use Aero\Connector\Classes\ConnectorClient;
use Aero\Connector\Models\Connector;

/** Un Connector de IA (OpenAI-compatible o Anthropic) como cerebro de un agente. */
class ConnectorLlm implements LlmDriver
{
    public const ATTEMPTS = 3;

    protected ?\Closure $onText = null;
    protected bool $direct = false;

    public function __construct(protected Connector $connector, protected ?string $model = null)
    {
    }

    /** Recibe el texto acumulado mientras el modelo escribe (si el conector sabe entregarlo por partes). */
    public function onText(\Closure $listener): void
    {
        $this->onText = $listener;
    }

    /**
     * Responder sin razonar antes: solo para preguntas cuya respuesta ya está en el contexto.
     * Claude Haiku 5 razona por defecto y eso no se ve: era más de la mitad de la espera.
     */
    public function direct(bool $on): void
    {
        $this->direct = $on;
    }

    public function chat(array $messages, array $tools): array
    {
        $payload = ['messages' => $messages, 'model' => $this->model];

        if ($tools) {
            $payload['tools'] = AiToolRegistry::toProviderFormat($this->connector->type, $tools);
            $payload['tool_choice'] = 'auto';
        }

        // Otros modelos rechazan este campo o no se pueden apagar.
        if ($this->direct && str_contains((string) $this->model, 'claude-haiku-5')) {
            $payload['thinking'] = ['type' => 'disabled'];
        }

        $client = app(ConnectorClient::class);
        $response = null;

        for ($attempt = 1; $attempt <= static::ATTEMPTS; $attempt++) {
            // Si por partes falló, los reintentos van por la vía normal.
            $live = $attempt === 1 && $this->onText && $this->connector->type === 'ai_openai_compatible';
            $response = $client->send($this->connector, $payload + ($live ? ['on_text' => $this->onText] : []));

            if ($response->successful) {
                break;
            }

            if ($attempt < static::ATTEMPTS) {
                usleep(700_000);
            }
        }

        if (!$response || !$response->successful) {
            \Log::warning('aero.workspaces: el modelo de IA no respondió', ['connector_id' => $this->connector->id, 'status' => $response?->statusCode, 'error' => $response?->error]);

            throw new \RuntimeException('El modelo de IA no respondió (' . ($response?->error ?: 'HTTP ' . $response?->statusCode) . ').');
        }

        return EngineAccess::reply($this->connector, $response);
    }

    public function toolMessages(array $results): array
    {
        return EngineAccess::toolMessages($this->connector, $results);
    }
}
