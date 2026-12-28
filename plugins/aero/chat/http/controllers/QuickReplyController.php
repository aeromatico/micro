<?php namespace Aero\Chat\Http\Controllers;

use Aero\Crm\Models\QuickReply;
use Aero\Hello\Models\Account;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class QuickReplyController extends Controller
{
    use \Aero\Chat\Classes\ValidatesJson;

    /** Tipos cuyo contenido vive en `config`: aquí no llevan texto que editar. */
    protected const WITHOUT_BODY = ['location', 'contact', 'poll'];

    /** GET quick-replies?account_id= — respuestas activas del tenant, filtradas por la cuenta de la conversación, para el menú "/" y los atajos. */
    public function index(Request $request)
    {
        if (!class_exists(QuickReply::class)) {
            return response()->json(['data' => []]);
        }

        $account = ($aid = (int) $request->query('account_id')) && class_exists(\Aero\Hello\Models\Account::class)
            ? \Aero\Hello\Models\Account::forTenant($this->tenantId($request))->find($aid)
            : null;

        $rows = QuickReply::inScope($this->tenantId($request))->active()
            ->forAccount((int) $request->query('account_id') ?: null)
            ->orderByDesc('uses_count')->orderBy('sort_order')->orderBy('shortcut')
            ->get(['id', 'shortcut', 'title', 'area', 'kind', 'config', 'body', 'sort_order', 'uses_count']);

        return response()->json(['data' => $rows->map(function ($r) use ($account) {
            $out = $r->resolve($account);

            return [
            'id'         => $r->id,
            'shortcut'   => $r->shortcut,
            'title'      => $r->title,
            'area'       => $r->area,
            'area_label' => $r->area_label,
            'body'       => $out['body'],
            'structured' => $out['payload'] !== null,
            'kind'       => $out['type'] ?? 'text',
            'sort_order' => (int) $r->sort_order,
            'uses_count' => (int) $r->uses_count,
            ];
        })->all()]);
    }

    /** POST quick-replies/{id}/use — suma un uso (atómico). */
    public function use(Request $request, int $id)
    {
        $reply = QuickReply::inScope($this->tenantId($request))->find($id);
        if (!$reply) {
            return response()->json(['error' => 'not_found', 'message' => 'Respuesta no encontrada.'], 404);
        }

        $reply->newQuery()->whereKey($reply->id)->increment('uses_count');

        return response()->json(['data' => ['id' => $reply->id, 'uses_count' => (int) $reply->fresh()->uses_count]]);
    }

    /** GET quick-replies/manage?account_id= — las de una línea para editarlas: texto original y también las pausadas. */
    public function manage(Request $request)
    {
        [$account, $error] = $this->line($request);

        return $error ?: response()->json(['data' => QuickReply::inScope($this->tenantId($request))
            ->forAccount($account->id)->with($this->ownLines($request))
            ->orderByDesc('is_active')->orderByDesc('uses_count')->orderBy('sort_order')->orderBy('shortcut')->get()
            ->map(fn ($r) => $this->row($r))->all()]);
    }

    /** POST quick-replies/save/{id?} {account_id, shortcut, title?, body, scope: line|all|keep, is_active?} */
    public function save(Request $request, $id = null)
    {
        [$account, $error] = $this->line($request);
        if ($error) {
            return $error;
        }

        $data = $this->check($request, [
            'shortcut'  => 'required|string|max:40',
            'title'     => 'nullable|string|max:255',
            'body'      => 'nullable|string|max:4096',
            'scope'     => 'required|in:line,all,keep',
            'is_active' => 'nullable|boolean',
        ]);

        // Solo se edita lo que se ve desde esta línea.
        $reply = $id ? $this->reply($request, $account, (int) $id) : new QuickReply(['tenant_id' => $this->tenantId($request)]);
        if (!$reply) {
            return $this->fail('not_found', 'Esa respuesta ya no existe.', 404);
        }

        $reply->shortcut = $data['shortcut'];
        $reply->title = trim((string) ($data['title'] ?? '')) ?: $reply->shortcut;
        $reply->is_active = (bool) ($data['is_active'] ?? true);
        if (!in_array($reply->kind, self::WITHOUT_BODY, true)) {
            $reply->body = trim((string) ($data['body'] ?? ''));
            if ($reply->body === '') {
                return $this->fail('validation_failed', 'Escribe el mensaje de la respuesta.', 422);
            }
        }

        try {
            \DB::transaction(function () use ($reply, $data, $account, $id) {
                $reply->save();
                if ($data['scope'] === 'all') {
                    $reply->accounts()->detach();
                } elseif ($data['scope'] === 'line' || !$id) {
                    $reply->accounts()->sync([$account->id]);
                }
            });
        } catch (\October\Rain\Exception\ValidationException $e) {
            return $this->fail('validation_failed', $e->getMessage(), 422);
        }

        return response()->json(['data' => $this->row($reply->fresh($this->ownLines($request)))]);
    }

    /** POST quick-replies/{id}/delete {account_id} */
    public function delete(Request $request, $id)
    {
        [$account, $error] = $this->line($request);
        if ($error) {
            return $error;
        }

        $reply = $this->reply($request, $account, (int) $id);
        if (!$reply) {
            return $this->fail('not_found', 'Esa respuesta ya no existe.', 404);
        }

        \DB::transaction(function () use ($reply) {
            $reply->accounts()->detach();
            $reply->delete();
        });

        return response()->json(['data' => ['id' => (int) $id]]);
    }

    /** [línea, null] o [null, respuesta de error]: exige el mismo permiso que la pantalla del panel. */
    protected function line(Request $request): array
    {
        if (!class_exists(QuickReply::class) || !class_exists(Account::class)) {
            return [null, $this->fail('unavailable', 'Las respuestas rápidas no están disponibles.', 404)];
        }
        if (!$request->attributes->get('chat_user')->hasAccess('aero.crm.manage_quick_replies')) {
            return [null, $this->fail('forbidden', 'No tienes permiso para gestionar las respuestas rápidas.', 403)];
        }

        $data = $this->check($request, ['account_id' => 'required|integer']);
        $account = Account::forTenant($this->tenantId($request))->find($data['account_id']);

        return $account ? [$account, null] : [null, $this->fail('not_found', 'No encontramos esa línea.', 404)];
    }

    protected function reply(Request $request, $account, int $id): ?QuickReply
    {
        return QuickReply::inScope($this->tenantId($request))->forAccount($account->id)->find($id);
    }

    /** Solo cuenta las líneas del propio negocio. */
    protected function ownLines(Request $request): array
    {
        return ['accounts' => fn ($q) => $q->forTenant($this->tenantId($request))];
    }

    protected function row(QuickReply $r): array
    {
        return [
            'id'         => $r->id,
            'shortcut'   => $r->shortcut,
            'title'      => $r->title,
            'body'       => (string) $r->body,
            'has_body'   => !in_array($r->kind, self::WITHOUT_BODY, true),
            'kind'       => $r->kind,
            'kind_label' => $r->kind === 'text' ? '' : trim(preg_replace('/\s*\(.*\)$/', '', QuickReply::kindOptions()[$r->kind] ?? '')),
            'is_active'  => (bool) $r->is_active,
            'lines'      => $r->accounts->count(),   // 0 = todas
        ];
    }

    protected function fail(string $code, string $message, int $status)
    {
        return response()->json(['error' => $code, 'message' => $message], $status);
    }

    protected function tenantId(Request $request): int
    {
        return (int) $request->attributes->get('tenant_id');
    }
}
