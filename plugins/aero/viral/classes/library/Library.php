<?php namespace Aero\Viral\Classes\Library;

use Aero\Viral\Classes\Account;
use Aero\Viral\Classes\ViralAi;
use Aero\Viral\Models\Asset;
use Aero\Viral\Models\Folder;
use ApplicationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Biblioteca de recursos: carpetas por cuenta, privadas (storage/app/viral-assets),
 * que se adjuntan a cualquier pedido (video, logo, anuncio).
 */
class Library
{
    /** Máximo por archivo, en MB, según lo que es. */
    public const LIMITS = ['image' => 8, 'audio' => 20, 'video' => 200, 'font' => 5];
    public const CHUNK = 5 * 1024 * 1024;
    public const MAX_FILES = 60;
    public const MAX_FOLDERS = 40;
    /** Espacio por cuenta, en MB. */
    public const QUOTA = 500;
    public const MASTER_QUOTA = 3000;

    public const MAX_NOTE = 300;

    /** Para qué sirve un archivo: clave => [nombre, tipo, cómo se le explica a la IA]. */
    public const ROLES = [
        'logo'       => ['Logo', 'image', 'logo de la marca'],
        'product'    => ['Producto', 'image', 'foto del producto'],
        'photo'      => ['Foto o ilustración', 'image', 'imagen para usar'],
        'screenshot' => ['Captura', 'image', 'captura de pantalla'],
        'background' => ['Fondo', 'image', 'imagen de fondo'],
        'reference'  => ['Referencia o boceto', 'image', 'referencia'],
        'music'      => ['Audio de fondo', 'audio', 'música de fondo'],
        'presenter'  => ['Presentador (A-roll)', 'video', 'presentador a cámara'],
        'broll'      => ['Apoyo (B-roll)', 'video', 'video de apoyo'],
        'font'       => ['Tipografía', 'font', 'tipografía'],
    ];

    public static function folders(Account $account): array
    {
        return Folder::where('account', $account->key())->withCount('assets')->orderBy('name')->get()
            ->map(fn ($f) => ['id' => $f->id, 'name' => $f->name, 'count' => $f->assets_count])->all();
    }

    public static function folder(Account $account, $id): Folder
    {
        return Folder::where('account', $account->key())->where('id', (int) $id)->first()
            ?? throw new ApplicationException('Esa carpeta no existe.');
    }

    public static function createFolder(Account $account, string $name): Folder
    {
        $name = trim(preg_replace('/\s+/u', ' ', mb_substr($name, 0, 60)));
        if ($name === '') {
            throw new ApplicationException('Ponle un nombre a la carpeta.');
        }
        $mine = Folder::where('account', $account->key());
        if ((clone $mine)->where('name', $name)->exists()) {
            throw new ApplicationException('Ya tienes una carpeta con ese nombre.');
        }
        if ($mine->count() >= self::MAX_FOLDERS) {
            throw new ApplicationException('Llegaste al máximo de carpetas. Borra alguna.');
        }
        $folder = new Folder;
        $folder->account = $account->key();
        $folder->name = $name;
        $folder->save();

        return $folder;
    }

    public static function deleteFolder(Account $account, $id): void
    {
        $folder = self::folder($account, $id);
        Asset::where('folder_id', $folder->id)->delete();
        File::deleteDirectory(storage_path('app/viral-assets/' . $folder->id));
        $folder->delete();
    }

    public static function assets(Account $account, $folderId): array
    {
        return Asset::where('folder_id', self::folder($account, $folderId)->id)->orderBy('id')->get()
            ->map(fn ($a) => self::present($a))->all();
    }

    public static function asset(Account $account, string $uuid): Asset
    {
        return Asset::where('uuid', $uuid)->whereHas('folder', fn ($q) => $q->where('account', $account->key()))->first()
            ?? throw new ApplicationException('Ese archivo no existe.');
    }

    public static function present(Asset $a): array
    {
        return [
            'id' => $a->uuid, 'name' => $a->name, 'kind' => $a->kind, 'role' => $a->role, 'description' => (string) $a->description, 'seen' => (string) $a->seen,
            'size' => (int) $a->size, 'width' => $a->width, 'height' => $a->height, 'url' => '/viral/asset/' . $a->uuid,
        ];
    }

    public static function update(Account $account, string $uuid, array $input): Asset
    {
        $asset = self::asset($account, $uuid);
        if (array_key_exists('role', $input)) {
            $role = (string) $input['role'];
            if ($role !== '' && (self::ROLES[$role][1] ?? null) !== $asset->kind) {
                throw new ApplicationException('Ese uso no corresponde a este tipo de archivo.');
            }
            $asset->role = $role ?: null;
        }
        if (array_key_exists('description', $input)) {
            $asset->description = trim(mb_substr((string) $input['description'], 0, self::MAX_NOTE)) ?: null;
        }
        $asset->save();

        return $asset;
    }

    public static function remove(Account $account, string $uuid): void
    {
        $asset = self::asset($account, $uuid);
        File::delete($asset->path());
        $asset->delete();
    }

    /** Subida por partes (así entran videos más grandes que el límite del servidor). Devuelve el archivo al llegar la última. */
    public static function chunk(Account $account, $folderId, array $input, ?UploadedFile $part): ?Asset
    {
        $folder = self::folder($account, $folderId);
        $id = (string) ($input['upload_id'] ?? '');
        $index = (int) ($input['index'] ?? -1);
        $total = (int) ($input['total'] ?? 0);
        $size = (int) ($input['size'] ?? 0);
        if (!preg_match('/^[a-z0-9]{16}$/', $id) || $total < 1 || $total > 41 || $index < 0 || $index >= $total
            || !$part || !$part->isValid() || $part->getSize() > self::CHUNK) {
            throw new ApplicationException('No se pudo subir el archivo. Vuelve a intentarlo.');
        }
        $dir = storage_path('app/viral-assets/tmp');
        File::ensureDirectoryExists($dir);
        $temp = $dir . '/' . sha1($account->key() . $id) . '.part';
        if ($index === 0) {
            foreach (File::glob($dir . '/*.part') as $old) {
                filemtime($old) < time() - 86400 && File::delete($old);
            }
            self::room($account, $folder, $size);
            File::delete($temp);
        }
        clearstatcache();
        if ((is_file($temp) ? filesize($temp) : 0) !== $index * self::CHUNK) {
            throw new ApplicationException('La subida se cortó. Vuelve a intentarlo.');
        }
        File::append($temp, File::get($part->getRealPath()));
        clearstatcache();
        if (filesize($temp) > self::LIMITS['video'] * 1048576) {
            File::delete($temp);
            throw new ApplicationException('El archivo es demasiado grande.');
        }
        if ($index < $total - 1) {
            return null;
        }

        try {
            $asset = self::import($account, $folder, $temp, (string) ($input['name'] ?? 'archivo'));
            self::see($asset);

            return $asset;
        } finally {
            File::delete($temp);
        }
    }

    /**
     * Mira la imagen recién subida: qué se ve y, si no se sabe, para qué sirve. La persona lo ve marcado y puede cambiarlo.
     * Es una ayuda: si la IA falla, el archivo queda igual que siempre.
     */
    public static function see(Asset $asset): void
    {
        if ($asset->kind !== 'image') {
            return;
        }
        try {
            $uri = self::preview(File::get($asset->path()), 640) ?? throw new \RuntimeException('no se pudo leer');
            $answer = ViralAi::ask('normal', [['role' => 'user', 'content' => [
                ['type' => 'text', 'text' => 'Una persona subió esta imagen para usarla en su publicidad. Responde SOLO JSON: {"uso":"logo|product|photo|screenshot","ve":"…"}. '
                    . 'uso: logo (marca o nombre dibujado, sin escena), product (un producto a la venta), screenshot (captura de pantalla), photo (persona, ilustración, lugar o cualquier otra). '
                    . 've: qué se ve, en español, máximo 15 palabras, sin opinar ni identificar a personas reales.'],
                ['type' => 'image_url', 'image_url' => ['url' => $uri]],
            ]]], 200, 12);
            $json = preg_match('/\{.*\}/s', $answer, $m) ? (array) json_decode($m[0], true) : [];
            $asset->seen = is_string($json['ve'] ?? null) ? (trim(mb_substr(strip_tags($json['ve']), 0, 200)) ?: null) : null;
            $role = in_array($json['uso'] ?? null, ['logo', 'product', 'photo', 'screenshot'], true) ? $json['uso'] : null;
            // Un solo logo por carpeta: el segundo podría ser de otra marca.
            if ($role === 'logo' && Asset::where('folder_id', $asset->folder_id)->where('id', '!=', $asset->id)->where('role', 'logo')->exists()) {
                $role = 'photo';
            }
            $asset->role = $asset->role ?: $role;
            $asset->save();
        } catch (\Throwable $e) {
            \Log::warning('Viral: no se pudo mirar el recurso ' . $asset->uuid . ': ' . $e->getMessage());
        }
    }

    /** Vista reducida para que la IA la mire. Lo transparente va sobre gris: así se ve un logo blanco o uno negro. */
    public static function preview(string $bytes, int $max = 768): ?string
    {
        $info = @getimagesizefromstring($bytes);
        $src = $info && $info[0] * $info[1] <= 30000000 ? @imagecreatefromstring($bytes) : false;
        if (!$src) {
            return null;
        }
        $scale = min(1, $max / max($info[0], $info[1]));
        $w = max(1, (int) ($info[0] * $scale));
        $h = max(1, (int) ($info[1] * $scale));
        $out = imagecreatetruecolor($w, $h);
        imagefill($out, 0, 0, imagecolorallocate($out, 128, 128, 128));
        imagecopyresampled($out, $src, 0, 0, 0, 0, $w, $h, $info[0], $info[1]);
        ob_start();
        imagejpeg($out, null, 82);

        return 'data:image/jpeg;base64,' . base64_encode(ob_get_clean());
    }

    protected static function room(Account $account, Folder $folder, int $size): void
    {
        if (Asset::where('folder_id', $folder->id)->count() >= self::MAX_FILES) {
            throw new ApplicationException('La carpeta ya tiene ' . self::MAX_FILES . ' archivos.');
        }
        $used = Asset::whereHas('folder', fn ($q) => $q->where('account', $account->key()))->sum('size');
        $quota = $account->isMaster() ? self::MASTER_QUOTA : self::QUOTA;
        if ($used + $size > $quota * 1048576) {
            throw new ApplicationException('Te quedaste sin espacio (' . $quota . ' MB). Borra archivos que ya no uses.');
        }
    }

    /** Guarda un archivo local en la carpeta. El tipo se decide por el contenido, no por el nombre. */
    public static function import(Account $account, Folder $folder, string $source, string $name, ?string $role = null, string $description = ''): Asset
    {
        $size = (int) filesize($source);
        self::room($account, $folder, $size);
        $given = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        [$kind, $ext, $mime] = self::detect($source, $given);
        if ($size < 1 || $size > self::LIMITS[$kind] * 1048576) {
            throw new ApplicationException("{$name}: pasa de " . self::LIMITS[$kind] . ' MB.');
        }
        $width = $height = null;
        if ($kind === 'image') {
            [$width, $height] = @getimagesize($source) ?: [0, 0];
            if (!$width || $width > 6000 || $height > 6000) {
                throw new ApplicationException("{$name}: la imagen no puede pasar de 6000 píxeles por lado.");
            }
        }
        $title = trim(mb_substr(preg_replace('/[\x00-\x1f\/\\\\]+/u', ' ', $name), 0, 160)) ?: 'archivo';
        $role = $role && (self::ROLES[$role][1] ?? null) === $kind ? $role : self::guess($kind, $title);

        $asset = new Asset;
        $asset->folder_id = $folder->id;
        $asset->uuid = (string) Str::uuid();
        $asset->name = $title;
        $asset->ext = $ext;
        $asset->mime = $mime;
        $asset->kind = $kind;
        $asset->role = $role;
        $asset->description = trim(mb_substr($description, 0, self::MAX_NOTE)) ?: null;
        $asset->size = $size;
        $asset->width = $width;
        $asset->height = $height;
        File::ensureDirectoryExists(dirname($asset->path()));
        File::copy($source, $asset->path());
        $asset->save();

        return $asset;
    }

    /** @return array{string,string,string} tipo, extensión, mime */
    protected static function detect(string $file, string $given): array
    {
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($file);
        $head = (string) file_get_contents($file, false, null, 0, 4);
        if (in_array($given, ['ttf', 'otf'], true) && in_array($head, ["\x00\x01\x00\x00", 'OTTO', 'true'], true)) {
            return ['font', $given, 'font/' . $given];
        }
        if ($given === 'm4a' && in_array($mime, ['audio/mp4', 'audio/x-m4a', 'video/mp4'], true)) {
            return ['audio', 'm4a', 'audio/mp4'];
        }
        $types = [
            'image/jpeg' => ['image', 'jpg'], 'image/png' => ['image', 'png'], 'image/webp' => ['image', 'webp'],
            'audio/mpeg' => ['audio', 'mp3'], 'audio/wav' => ['audio', 'wav'], 'audio/x-wav' => ['audio', 'wav'], 'audio/x-m4a' => ['audio', 'm4a'],
            'video/mp4' => ['video', 'mp4'], 'video/quicktime' => ['video', 'mov'], 'video/webm' => ['video', 'webm'],
        ];
        if (!isset($types[$mime])) {
            throw new ApplicationException('Formato no admitido. Sube JPG, PNG, WebP, MP4, MOV, WebM, MP3, WAV, M4A, TTF u OTF.');
        }

        return [...$types[$mime], $mime];
    }

    protected static function guess(string $kind, string $name): ?string
    {
        return match (true) {
            $kind === 'font' => 'font',
            $kind === 'audio' => 'music',
            $kind === 'image' && (bool) preg_match('/logo|isotipo/i', $name) => 'logo',
            default => null,
        };
    }

    // ── lo que cada generador toma de una carpeta ──

    protected static function upload(Asset $a): UploadedFile
    {
        return new UploadedFile($a->path(), $a->name, $a->mime, null, true);
    }

    protected static function files(Account $account, $folderId)
    {
        return Asset::where('folder_id', self::folder($account, $folderId)->id)->orderBy('id')->get()->filter(fn ($a) => is_file($a->path()))->values();
    }

    /** Videos: imágenes y clips como recursos, más logo y audio de fondo. */
    public static function forVideo(Account $account, $folderId): array
    {
        $all = self::files($account, $folderId);
        $logo = $all->firstWhere('role', 'logo');
        $audio = $all->firstWhere('role', 'music') ?? $all->firstWhere('kind', 'audio');
        $resources = $all->filter(fn ($a) => in_array($a->kind, ['image', 'video'], true) && !in_array($a->role, ['logo', 'reference'], true))->values();

        return [
            'resources'    => $resources->map(fn ($a) => self::upload($a))->all(),
            'descriptions' => $resources->map(function ($a) {
                $about = $a->description ?: $a->seen ?: trim(preg_replace('/[^\pL\pN ]+/u', ' ', pathinfo($a->name, PATHINFO_FILENAME)));

                return mb_substr(trim(($a->role ? self::ROLES[$a->role][2] . ': ' : '') . $about), 0, self::MAX_NOTE);
            })->all(),
            'logo'  => $logo ? self::upload($logo) : null,
            'audio' => $audio ? self::upload($audio) : null,
        ];
    }

    /**
     * Anuncios: todas las imágenes de la carpeta (hasta $max), primero lo marcado como protagonista, con la nota de la persona.
     * Lo que no está marcado viaja con uso null: el director lo mira y decide si es logo, foto, etc.
     *
     * @return array<int, array{file:UploadedFile, role:?string, about:string}>
     */
    public static function forAd(Account $account, $folderId, int $max = 5): array
    {
        $order = ['logo', 'product', 'photo', null, 'screenshot', 'background', 'reference'];
        $images = self::files($account, $folderId)->where('kind', 'image');

        // Un solo logo: si hay varios marcados, vale el primero.
        return $images->reject(fn ($a) => $a->role === 'logo' && $a->id !== $images->firstWhere('role', 'logo')->id)
            ->sortBy(fn ($a) => array_search($a->role, $order, true) * 100000 + $a->id)->take($max)
            ->map(fn ($a) => ['file' => self::upload($a), 'role' => $a->role, 'about' => (string) $a->description])->values()->all();
    }

    /** Logos: lo marcado como referencia o logo actual (si no, la primera imagen), con su nota, y la tipografía. */
    public static function forLogo(Account $account, $folderId): array
    {
        $all = self::files($account, $folderId);
        $image = $all->firstWhere('role', 'reference') ?? $all->firstWhere('role', 'logo') ?? $all->firstWhere('kind', 'image');
        $font = $all->firstWhere('kind', 'font');

        return ['image' => $image ? self::upload($image) : null, 'about' => (string) $image?->description, 'font' => $font ? self::upload($font) : null];
    }
}
