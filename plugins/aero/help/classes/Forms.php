<?php namespace Aero\Help\Classes;

/**
 * Lee un formulario del panel tal como está hoy (sus `fields.yaml`), para explicar
 * campos con precisión: nombre, si es obligatorio, qué significa y qué opciones tiene.
 *
 * Nunca toca datos: las opciones que salen de una consulta no se listan (podrían ser
 * de otro negocio), solo las escritas en el formulario o en una lista fija del modelo.
 */
class Forms
{
    protected const SKIP = ['section', 'partial', 'hint', 'ruler', 'hidden'];

    /**
     * @param string $class controlador
     * @return array{title: string, fields: array}|null null si esa pantalla no tiene formulario
     */
    public static function describe(string $class, $user = null): ?array
    {
        $dir = dirname((new \ReflectionClass($class))->getFileName()) . '/' . strtolower(class_basename($class));
        $config = is_file("{$dir}/config_form.yaml") ? (array) \Yaml::parseFile("{$dir}/config_form.yaml") : [];
        $path = isset($config['form']) && is_string($config['form']) ? \File::symbolizePath($config['form']) : null;

        if (!$path || !is_file($path)) {
            return null;
        }

        $form = (array) \Yaml::parseFile($path);
        $model = static::model($config['modelClass'] ?? null);
        $rules = $model ? (array) ($model->rules ?? []) : [];
        $fields = [];

        foreach ([$form['fields'] ?? [], $form['tabs']['fields'] ?? [], $form['secondaryTabs']['fields'] ?? []] as $group) {
            foreach ((array) $group as $name => $field) {
                $field = (array) $field;
                $label = static::text($field['label'] ?? '');

                if ($label === '' || in_array($field['type'] ?? '', static::SKIP, true) || !empty($field['hidden']) || !static::allowed($field, $user)) {
                    continue;
                }

                $rule = $rules[$name] ?? '';
                $rule = is_array($rule) ? implode('|', array_filter($rule, 'is_string')) : (string) $rule;

                $fields[] = array_filter([
                    'label'    => $label,
                    'tab'      => static::text($field['tab'] ?? ''),
                    'required' => !empty($field['required']) || preg_match('/(^|\|)required($|\|)/', $rule) === 1,
                    'help'     => mb_substr(static::text($field['comment'] ?? $field['commentAbove'] ?? ''), 0, 1000),
                    'example'  => static::text($field['placeholder'] ?? ''),
                    'options'  => static::options((string) $name, $field, $model),
                ]);
            }
        }

        return ['title' => static::text($config['name'] ?? class_basename($class)), 'fields' => $fields];
    }

    /** ¿Puede esta persona abrir ese controlador? */
    public static function canOpen(string $class, $user): bool
    {
        $needs = (array) ((new \ReflectionClass($class))->getDefaultProperties()['requiredPermissions'] ?? []);

        return !$needs || ($user && $user->hasAnyAccess($needs));
    }

    protected static function allowed(array $field, $user): bool
    {
        $needs = array_filter((array) ($field['permissions'] ?? []));

        return !$needs || ($user && $user->hasAnyAccess($needs));
    }

    protected static function model($class)
    {
        try {
            return is_string($class) && class_exists($class) ? new $class : null;
        }
        catch (\Throwable) {
            return null;
        }
    }

    protected static function options(string $name, array $field, $model): array
    {
        $options = $field['options'] ?? null;

        if (is_array($options)) {
            return static::labels($options);
        }

        if (!$model || !in_array($field['type'] ?? '', ['dropdown', 'radio', 'balloon-selector', 'checkboxlist'], true)) {
            return [];
        }

        $method = is_string($options) && !str_contains($options, '::') ? $options : 'get' . \Str::studly($name) . 'Options';

        try {
            return method_exists($model, $method) && static::isFixedList($model, $method) ? static::labels((array) $model->{$method}()) : [];
        }
        catch (\Throwable) {
            return [];
        }
    }

    /** Solo métodos que devuelven una lista escrita en el código: sin consultas ni llamadas a nada más. */
    protected static function isFixedList($model, string $method): bool
    {
        $ref = new \ReflectionMethod($model, $method);
        $lines = file($ref->getFileName());
        $body = implode('', array_slice($lines, $ref->getStartLine(), $ref->getEndLine() - $ref->getStartLine()));

        return !preg_match('/->|::\s*\w+\s*\(|\bnew\b|\b(?!array\b|return\b|if\b|trans\b)[a-z_]\w*\s*\(/i', $body);
    }

    protected static function labels(array $options): array
    {
        return array_slice(array_values(array_filter(array_map(fn ($o) => static::text(is_array($o) ? ($o[0] ?? '') : $o), $options), fn ($o) => $o !== '')), 0, 20);
    }

    protected static function text($value): string
    {
        return is_scalar($value) ? trim(preg_replace('/\s+/u', ' ', strip_tags((string) trans((string) $value)))) : '';
    }
}
