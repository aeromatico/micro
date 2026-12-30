<?php namespace Aero\Viral\Classes;

use Aero\Viral\Models\Opportunity;
use Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use October\Rain\Exception\ApplicationException;
use October\Rain\Exception\ValidationException;

/** Recepción de oportunidades publicadas por marcas (sin cuenta). Quedan pendientes hasta que el equipo las apruebe. */
class OpportunityService
{
    /** Modelos de tarifa permitidos por camino. */
    public const MODELS = ['shorts' => ['per_second'], 'long' => ['per_minute', 'per_project'], 'edit' => ['per_project', 'per_minute'], 'live' => ['per_hour', 'commission_fixed', 'commission_percent']];

    public function submit(array $input, ?string $ip = null): Opportunity
    {
        $key = 'viral-opp:' . ($ip ?: 'x');
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw new ApplicationException('Demasiados intentos. Prueba de nuevo en unos minutos.');
        }
        RateLimiter::hit($key, 600);

        if (!empty($input['website'])) { // honeypot
            throw new ApplicationException('No pudimos procesar tu solicitud.');
        }

        $d = $this->validate($input);
        $opp = Opportunity::create($d + ['ip' => $ip, 'fee_percent' => Opportunity::FEE_PERCENT]);
        Event::fire('aero.viral.opportunityReceived', [$opp]);

        return $opp;
    }

    protected function validate(array $in): array
    {
        $track = (string) ($in['track'] ?? '');
        $models = self::MODELS[$track] ?? [];
        $phone = Catalog::normalizePhone($in['phone'] ?? null);
        $in['phone'] = $phone;
        foreach (['title', 'description', 'city', 'contact_name', 'company', 'email'] as $f) {
            $in[$f] = isset($in[$f]) ? trim((string) $in[$f]) : null;
        }

        $v = Validator::make($in, [
            'track' => 'required|in:shorts,long,live,edit',
            'title' => 'required|max:140',
            'description' => 'nullable|max:1000',
            'department' => 'required|in:' . implode(',', array_keys(Catalog::DEPARTMENTS)),
            'city' => 'nullable|max:96',
            'rate_model' => ['required', 'in:' . implode(',', $models ?: ['-'])],
            'rate_amount' => 'required|numeric|gt:0|max:' . Catalog::MAX_RATE,
            'slots' => 'required|integer|between:1,500',
            'contact_name' => 'required|max:120',
            'company' => 'nullable|max:140',
            'phone' => 'required',
            'email' => 'required|email|max:160',
        ], [
            'required' => 'Este dato es obligatorio.',
            'phone.required' => 'Escribe un celular boliviano de 8 dígitos (empieza en 6 o 7).',
            'department.in' => 'Elige un departamento.',
            'rate_model.in' => 'Elige cómo se paga.',
            'email' => 'Revisa tu correo.',
            'between' => 'Escribe un número entre :min y :max.',
            'gt' => 'Escribe un monto mayor a 0.',
        ]);
        $v->after(function ($v) use ($in, $track) {
            $amount = (float) ($in['rate_amount'] ?? 0);
            if ($track === 'shorts' && ($in['rate_model'] ?? '') === 'per_second' && $amount < Catalog::SHORTS_FIXED) {
                $v->errors()->add('rate_amount', 'El mínimo en Shorts es Bs ' . Catalog::SHORTS_FIXED . ' por segundo.');
            }
            if (($in['rate_model'] ?? '') === 'commission_percent' && $amount > 100) {
                $v->errors()->add('rate_amount', 'Escribe un porcentaje entre 1 y 100.');
            }
        });
        if ($v->fails()) {
            throw new ValidationException($v);
        }

        return [
            'track' => $track, 'title' => $in['title'], 'description' => $in['description'] ?: null,
            'department' => $in['department'], 'city' => $in['city'] ?: null,
            'rate_model' => $in['rate_model'], 'rate_amount' => round((float) $in['rate_amount'], 2), 'slots' => (int) $in['slots'],
            'contact_name' => $in['contact_name'], 'company' => $in['company'] ?: null, 'phone' => $phone, 'email' => $in['email'],
        ];
    }

    /** Resumen que ve la marca al enviar. */
    public static function summary(Opportunity $o): array
    {
        return ['uuid' => $o->uuid, 'title' => $o->title, 'status' => $o->status, 'rate' => $o->rate_label, 'brand_amount' => $o->brand_amount];
    }
}
