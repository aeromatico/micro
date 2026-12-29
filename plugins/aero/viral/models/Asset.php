<?php namespace Aero\Viral\Models;

use Model;

class Asset extends Model
{
    public $table = 'aero_viral_assets';

    public $belongsTo = ['folder' => [Folder::class]];

    public function path(): string
    {
        return storage_path("app/viral-assets/{$this->folder_id}/{$this->uuid}.{$this->ext}");
    }
}
