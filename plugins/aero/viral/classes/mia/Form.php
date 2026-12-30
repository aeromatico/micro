<?php namespace Aero\Viral\Classes\Mia;

/**
 * El formulario que la persona tiene delante, leído por la página en cada mensaje (assets/js/mia.js).
 * Llega del navegador: se recorta aquí y solo sirve de contexto. El pedido lo valida siempre cada generador.
 */
class Form
{
    protected const MAX_FIELDS = 60;

    /** @return array<string, array{label:string,type:string,value:string,options:string[],max:int,required:bool,by:string}> */
    public static function clean($fields): array
    {
        $text = static fn ($v, int $max) => is_scalar($v) ? mb_substr(trim((string) $v), 0, $max) : '';
        $out = [];
        foreach (array_slice(is_array($fields) ? $fields : [], 0, self::MAX_FIELDS) as $field) {
            $key = is_array($field) ? $text($field['key'] ?? '', 60) : '';
            if (!preg_match('/^[\w\-\[\]]+$/', $key)) {
                continue;
            }
            $out[$key] = [
                'label'    => $text($field['label'] ?? '', 120) ?: $key,
                'type'     => in_array($field['type'] ?? null, ['texto', 'opciones', 'casilla', 'número', 'color'], true) ? $field['type'] : 'texto',
                'value'    => $text($field['value'] ?? '', 2500),
                'options'  => array_values(array_filter(array_map(static fn ($o) => $text($o, 80), array_slice((array) ($field['options'] ?? []), 0, 80)), static fn ($o) => $o !== '')),
                'max'      => max(0, min(5000, (int) ($field['max'] ?? 0))),
                'required' => !empty($field['required']),
                'by'       => in_array($field['by'] ?? null, ['persona', 'mia', 'estilo'], true) ? $field['by'] : 'estilo',
            ];
        }

        return $out;
    }

    public static function describe(array $fields): string
    {
        if (!$fields) {
            return "(No hay un formulario abierto.)\n";
        }
        $by = ['persona' => 'lo escribió la persona', 'mia' => 'lo propusiste tú y se aplicó', 'estilo' => 'viene con el estilo'];
        $out = '';
        foreach ($fields as $key => $f) {
            $out .= "- `{$key}` «{$f['label']}», {$f['type']}" . ($f['required'] ? ', obligatorio' : '') . ($f['max'] ? ", máximo {$f['max']} caracteres" : '')
                . ': ' . ($f['value'] === '' ? 'vacío' : "«{$f['value']}» ({$by[$f['by']]})")
                . ($f['options'] ? '. Opciones: ' . implode(' | ', $f['options']) : '') . "\n";
        }

        return $out;
    }

    /** Lo que propone Mia, solo si cabe en el formulario recibido. */
    public static function accept($proposed, array $fields): array
    {
        $out = [];
        foreach (is_array($proposed) ? $proposed : [] as $key => $value) {
            $field = $fields[$key] ?? null;
            if (!$field || !is_scalar($value)) {
                continue;
            }
            $value = is_bool($value) ? ($value ? '1' : '0') : trim((string) $value);
            if ($field['type'] === 'opciones') {
                $value = current(array_filter($field['options'], static fn ($o) => mb_strtolower($o) === mb_strtolower($value))) ?: '';
            } elseif ($field['type'] === 'color' && !preg_match('/^#[0-9a-f]{6}$/i', $value)) {
                $value = '';
            } elseif ($field['type'] === 'número' && !is_numeric($value)) {
                $value = '';
            } elseif ($field['max'] && mb_strlen($value) > $field['max']) {
                // Un nombre cortado no sirve; un texto largo se corta en su última frase completa.
                $value = $field['max'] >= 300 && preg_match('/^.*[.!?»]/su', mb_substr($value, 0, $field['max']), $m) ? $m[0] : '';
            }
            // Lo que ya está igual no se vuelve a proponer.
            if ($value !== '' && $value !== $field['value']) {
                $out[] = ['key' => $key, 'label' => $field['label'], 'value' => $value];
            }
        }

        return $out;
    }
}
