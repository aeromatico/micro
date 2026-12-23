<?php namespace Aero\Sites\Classes\Releases;

use Aero\Sites\Models\Release;
use Aero\Sites\Models\Tenant;
use October\Rain\Exception\ApplicationException;
use ZipArchive;

/** Crea versiones a partir de una carpeta, un .zip o un .html, y las valida. */
class ReleaseStore
{
    public const MAX_PER_TENANT = 20;

    public static function fromDirectory(Tenant $tenant, string $dir, string $source, ?string $label = null, ?int $userId = null): Release
    {
        $files = [];
        $total = 0;

        foreach (\File::allFiles($dir) as $file) {
            $relative = str_replace('\\', '/', $file->getRelativePathname());
            if (!static::accepts($relative) || $file->isLink()) {
                continue;
            }
            $files[$relative] = $file->getPathname();
            $total += $file->getSize();
        }

        static::assertSize(count($files), $total);
        static::assertRoom($tenant);

        $release = Release::create([
            'tenant_id'   => $tenant->id,
            'source'      => $source,
            'status'      => 'draft',
            'key'         => \Str::random(32),
            'label'       => $label,
            'files_count' => count($files),
            'size_bytes'  => $total,
            'created_by'  => $userId,
        ]);

        try {
            foreach ($files as $relative => $path) {
                $target = $release->file($relative);
                \File::makeDirectory(dirname($target), 0755, true, true);
                if (!copy($path, $target)) {
                    throw new ApplicationException('No se pudo guardar ' . $relative . '.');
                }
            }

            $report = ReleaseValidator::inspect($release->directory(), $source, Release::SUFFIX);
            if ($report['errors']) {
                throw new ApplicationException(implode(' ', $report['errors']));
            }
            $release->update(['report' => $report]);
        }
        catch (\Throwable $e) {
            $release->delete();
            throw $e;
        }

        return $release;
    }

    /** Copia en borrador de una versión (para seguir editándola sin tocar la publicada). */
    public static function copy(Release $release, string $label): Release
    {
        static::assertRoom($release->tenant);

        $copy = Release::create([
            'tenant_id' => $release->tenant_id, 'source' => $release->source, 'status' => 'draft', 'key' => \Str::random(32),
            'label' => $label, 'report' => ['copied_from' => $release->id] + (array) $release->report, 'files_count' => $release->files_count, 'size_bytes' => $release->size_bytes,
        ]);
        \File::copyDirectory($release->directory(), $copy->directory());

        return $copy;
    }

    /** Crea una versión desde un .zip (el que entrega el ejecutor de agentes). */
    public static function fromZip(Tenant $tenant, string $zip, string $source, ?string $label = null, ?int $userId = null): Release
    {
        $work = storage_path('app/sites_releases/_tmp/' . \Str::random(20));
        \File::makeDirectory($work, 0755, true, true);

        try {
            return static::fromDirectory($tenant, static::extract($zip, $work), $source, $label, $userId);
        }
        finally {
            \File::deleteDirectory($work);
        }
    }

    /** Sube un .zip (o un solo .html) del cliente. */
    public static function fromUpload(Tenant $tenant, string $path, string $originalName, ?int $userId = null): Release
    {
        $work = storage_path('app/sites_releases/_tmp/' . \Str::random(20));
        \File::makeDirectory($work, 0755, true, true);

        try {
            $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

            if (in_array($extension, ['html', 'htm'], true)) {
                static::assertSize(1, (int) filesize($path));
                copy($path, $work . '/index.html');
                $root = $work;
            }
            elseif ($extension === 'zip') {
                $root = static::extract($path, $work);
            }
            else {
                throw new ApplicationException('Sube un archivo .zip o .html.');
            }

            return static::fromDirectory($tenant, $root, 'upload', mb_substr($originalName, 0, 190), $userId);
        }
        finally {
            \File::deleteDirectory($work);
        }
    }

    /** Extrae entrada por entrada (sin rutas que salgan de la carpeta) y devuelve la raíz del sitio. */
    protected static function extract(string $zipPath, string $work): string
    {
        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true) {
            throw new ApplicationException('El .zip está dañado o no se puede abrir.');
        }

        try {
            $entries = [];
            $total = 0;

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $name = str_replace('\\', '/', (string) $stat['name']);
                if (str_ends_with($name, '/') || !static::accepts($name)) {
                    continue;
                }
                $entries[$i] = $name;
                $total += (int) $stat['size'];
            }

            // Antes de escribir nada: el tamaño declarado corta las bombas de compresión.
            static::assertSize(count($entries), $total);

            foreach ($entries as $i => $name) {
                $target = $work . '/' . $name;
                \File::makeDirectory(dirname($target), 0755, true, true);
                $stream = $zip->getStream($zip->getNameIndex($i));
                if (!$stream) {
                    throw new ApplicationException('No se pudo leer ' . $name . ' del .zip.');
                }
                file_put_contents($target, stream_get_contents($stream, ReleaseValidator::MAX_BYTES + 1));
                fclose($stream);
            }
        }
        finally {
            $zip->close();
        }

        // Un .zip suele traer todo dentro de una carpeta: esa es la raíz.
        $root = $work;
        while (!is_file($root . '/index.html')) {
            $directories = \File::directories($root);
            if (count($directories) !== 1 || \File::files($root)) {
                break;
            }
            $root = $directories[0];
        }

        return $root;
    }

    /** Solo tipos conocidos, sin archivos ocultos, basura de macOS ni rutas hacia arriba. */
    public static function accepts(string $relative): bool
    {
        if ($relative === '' || str_starts_with($relative, '/') || str_contains($relative, "\0")) {
            return false;
        }

        foreach (explode('/', $relative) as $part) {
            if ($part === '' || str_starts_with($part, '.') || $part === '__MACOSX') {
                return false;
            }
        }

        return in_array(strtolower(pathinfo($relative, PATHINFO_EXTENSION)), ReleaseValidator::EXTENSIONS, true);
    }

    protected static function assertSize(int $files, int $bytes): void
    {
        if ($files > ReleaseValidator::MAX_FILES) {
            throw new ApplicationException('Demasiados archivos (máximo ' . ReleaseValidator::MAX_FILES . ').');
        }
        if ($bytes > ReleaseValidator::MAX_BYTES) {
            throw new ApplicationException('El sitio pesa demasiado (máximo ' . (ReleaseValidator::MAX_BYTES >> 20) . ' MB sin comprimir).');
        }
    }

    protected static function assertRoom(Tenant $tenant): void
    {
        if (Release::where('tenant_id', $tenant->id)->count() >= self::MAX_PER_TENANT) {
            throw new ApplicationException('Llegaste a ' . self::MAX_PER_TENANT . ' versiones: borra alguna que ya no uses.');
        }
    }
}
