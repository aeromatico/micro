<?php namespace Aero\Help\Controllers;

use Aero\Help\Classes\Engine;
use Aero\Help\Classes\Escalation;
use Aero\Workspaces\Classes\AgentChat;
use Aero\Workspaces\Classes\MiaDesk;
use Backend\Classes\Controller;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Solo expone los handlers AJAX del panel de ayuda; sin menú ni vistas.
 */
class Panel extends Controller
{
    public $requiredPermissions = ['aero.help.use', 'aero.help.superadmin'];

    public function onStart(): array
    {
        return $this->guard('onStart', function () {
            $this->throttle('start', 30);

            return Engine::start((string) post('url'), (string) post('area'));
        });
    }

    public function onSend(): array
    {
        return $this->guard('onSend', function () {
            $this->throttle('send', 240);

            $engine = Engine::find((int) post('session'));
            if (!$engine) {
                throw new \ApplicationException('La conversación expiró. Abre la ayuda de nuevo.');
            }

            $action = post('action') === 'text' ? 'text' : 'choose';

            return $engine->respond($action, mb_substr((string) post('value'), 0, 500));
        });
    }

    public function onEscalate(): array
    {
        return $this->guard('onEscalate', function () {
            $engine = Engine::find((int) post('session'));
            if (!$engine) {
                throw new \ApplicationException('La conversación expiró. Abre la ayuda de nuevo.');
            }

            $result = Escalation::run($engine->session(), (string) post('via'), mb_substr((string) post('note'), 0, 1000));

            return ['ok' => true] + $result;
        });
    }

    /** Reporte o ticket rápido desde la barra superior del panel. */
    public function onQuick(): array
    {
        return $this->guard('onQuick', function () {
            $this->throttle('quick', 20);

            $session = ((int) post('session')) ? Engine::find((int) post('session'))?->session() : null;
            $via = post('via') === 'ticket' ? 'ticket' : 'report';
            $result = Escalation::quick($via, (string) post('message'), [
                'url'      => mb_substr((string) post('url'), 0, 1000),
                'area'     => mb_substr((string) post('area'), 0, 150),
                'type'     => post('kind') === 'help' ? 'help' : 'bug',
                'priority' => (string) post('priority'),
            ], $session);

            return ['ok' => true] + $result;
        });
    }

    /**
     * El chat con Mia y su equipo (Aero.Workspaces, dependencia blanda): la misma conversación
     * que en la app. `available: false` = esta persona sigue con la ayuda guiada sin IA.
     */
    public function onMia(): array
    {
        return $this->desk('onMia', function ($boss, $tenantId) {
            if (post('pulse')) {
                return AgentChat::pulse($tenantId, (string) post('agent') ?: $boss->slug, MiaDesk::sessionArg(post('session')));
            }

            if (post('first')) {
                \Aero\Workspaces\Classes\PanelMap::capture($tenantId, (int) $this->user->id);
            }

            $extra = post('first') ? ['channels' => array_column(Escalation::available(), 'via')] : [];

            return $extra + MiaDesk::open($tenantId, $this->user, $boss, (string) post('agent'), MiaDesk::sessionArg(post('session')), MiaDesk::screen((string) post('url')));
        });
    }

    public function onMiaSend(): array
    {
        return $this->desk('onMiaSend', fn ($boss, $tenantId) => MiaDesk::send(
            $tenantId, $this->user, $boss, (string) post('agent'), (string) post('message'), MiaDesk::sessionArg(post('session')), MiaDesk::screen((string) post('url'))
        ));
    }

    public function onMiaTeam(): array
    {
        return $this->desk('onMiaTeam', fn ($boss, $tenantId) => MiaDesk::market($tenantId, $boss));
    }

    public function onMiaHire(): array
    {
        return $this->desk('onMiaHire', function ($boss, $tenantId) {
            \Aero\Workspaces\Classes\Hiring::hire($tenantId, (string) post('agent'), (int) $this->user->id);

            return MiaDesk::market($tenantId, $boss);
        });
    }

    public function onMiaDismiss(): array
    {
        return $this->desk('onMiaDismiss', function ($boss, $tenantId) {
            \Aero\Workspaces\Classes\Hiring::dismiss($tenantId, (string) post('agent'));

            return MiaDesk::market($tenantId, $boss);
        });
    }

    /** El negocio sale del panel (nunca de lo que mande el navegador). */
    protected function desk(string $handler, callable $action): array
    {
        return $this->guard($handler, function () use ($action) {
            $boss = class_exists(MiaDesk::class) ? MiaDesk::boss($this->user) : null;
            $tenantId = $boss ? \Aero\Workspaces\Classes\CurrentTenant::id() : null;

            if (!$tenantId) {
                return ['available' => false];
            }

            try {
                return ['available' => true] + $action($boss, $tenantId);
            } catch (\DomainException $e) {
                throw new \ApplicationException($e->getMessage());
            }
        });
    }

    public function index(): \Illuminate\Http\Response
    {
        return response('', 204);
    }

    /**
     * Un fallo inesperado se registra con su causa y la persona recibe un mensaje
     * claro, en vez de un 500 mudo que el panel solo puede mostrar como error genérico.
     */
    protected function guard(string $handler, callable $run): array
    {
        try {
            return $run();
        } catch (\ApplicationException|\ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            \Log::error("Aero.Help {$handler}: " . get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine(), [
                'user' => $this->user?->id,
                'host' => request()->getHost(),
            ]);

            throw new \ApplicationException('No pudimos atender esto ahora mismo. Inténtalo de nuevo en un momento.');
        }
    }

    protected function throttle(string $name, int $perHour): void
    {
        $key = "help-{$name}:" . $this->user->id;
        if (RateLimiter::tooManyAttempts($key, $perHour)) {
            throw new \ApplicationException('Demasiadas solicitudes seguidas. Espera unos minutos.');
        }
        RateLimiter::hit($key, 3600);
    }
}
