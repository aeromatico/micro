<?php namespace Aero\Sites\Models;

use Model;

/**
 * Una versión de la portada del sitio (archivos estáticos). Como mucho una
 * publicada por tenant; sin ninguna publicada se muestra la portada del editor.
 */
class Release extends Model
{
    public const SOURCES = ['ai' => 'Generada con IA', 'upload' => 'Subida por ti'];

    /**
     * Sufijo de los archivos en disco: el proyecto entero es la raíz web y nginx
     * serviría `storage/` tal cual desde cualquier dominio (también el del panel).
     * Así una ruta directa solo descarga bytes; la página sale solo por /_sitio.
     */
    public const SUFFIX = '.rel';

    public $table = 'aero_sites_releases';

    protected $jsonable = ['report'];

    protected $dates = ['published_at'];

    public $fillable = ['tenant_id', 'source', 'status', 'key', 'label', 'report', 'files_count', 'size_bytes', 'created_by', 'published_at'];

    public $belongsTo = [
        'tenant' => [Tenant::class],
    ];

    public function directory(): string
    {
        return storage_path('app/sites_releases/' . (int) $this->tenant_id . '/' . (int) $this->id);
    }

    /** Ruta en disco de un archivo del sitio. */
    public function file(string $relative): string
    {
        return $this->directory() . '/' . $relative . self::SUFFIX;
    }

    public static function publishedFor(int $tenantId): ?self
    {
        return static::where('tenant_id', $tenantId)->where('status', 'published')->first();
    }

    public function previewUrl(): string
    {
        return 'https://' . $this->tenant->primary_domain . '/?vista=' . $this->id . '&k=' . $this->key;
    }

    /** Publica esta versión y deja las demás del tenant como borrador. */
    public function publish(): void
    {
        \DB::transaction(function () {
            static::where('tenant_id', $this->tenant_id)->where('id', '!=', $this->id)
                ->where('status', 'published')->update(['status' => 'draft']);

            $this->update(['status' => 'published', 'published_at' => now()]);
        });
    }

    public function unpublish(): void
    {
        $this->update(['status' => 'draft']);
    }

    public function afterDelete(): void
    {
        if (is_dir($this->directory())) {
            \File::deleteDirectory($this->directory());
        }
    }
}
