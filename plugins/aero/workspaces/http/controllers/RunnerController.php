<?php namespace Aero\Workspaces\Http\Controllers;

use Aero\Workspaces\Classes\Runs;
use Aero\Workspaces\Models\Run;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/** API del ejecutor de agentes. Solo con el secreto compartido; sin él no existe. */
class RunnerController extends Controller
{
    protected function authorizeRunner(Request $request): void
    {
        $token = (string) config('aero.workspaces::runner_token');

        abort_unless($token !== '' && hash_equals($token, (string) $request->bearerToken()), 404);
    }

    public function claim(Request $request)
    {
        $this->authorizeRunner($request);

        $providers = array_filter(explode(',', (string) $request->query('providers', 'anthropic')));

        // Latido mientras trabaja: sigue «disponible» sin tomar otro trabajo.
        if ($request->boolean('busy')) {
            Runs::seen($providers);
            return response()->noContent();
        }

        $run = Runs::claim($providers);
        if (!$run) {
            return response()->noContent();
        }

        try {
            $area = Runs::area($run->area);
            $files = isset($area['files']) ? ($area['files'])($run) : [];

            return response()->json([
                'id'     => $run->id,
                'area'   => $run->area,
                'tenant' => class_exists(\Aero\Sites\Models\Tenant::class) ? \Aero\Sites\Models\Tenant::where('id', $run->tenant_id)->value('handle') : null,
                'model'  => $run->model,
                'skill'  => $area['skill'],
                'prompt' => ($area['prompt'])($run),
                'files'  => (object) array_map('base64_encode', $files),
            ]);
        }
        catch (\Throwable $e) {
            Runs::fail($run, $e->getMessage());
            throw $e;
        }
    }

    public function result(Request $request, int $id)
    {
        $this->authorizeRunner($request);
        $run = Run::where('status', 'running')->findOrFail($id);
        $usage = (array) json_decode((string) $request->input('usage'), true);
        $zip = $request->file('sitio');

        $run = $zip && $zip->isValid()
            ? Runs::complete($run, $zip->getRealPath(), $usage)
            : Runs::fail($run, (string) ($request->input('error') ?: 'El agente no entregó el resultado.'), $usage);

        return response()->json(['status' => $run->status, 'error' => $run->error]);
    }
}
