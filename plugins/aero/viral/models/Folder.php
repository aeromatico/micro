<?php namespace Aero\Viral\Models;

use Model;

class Folder extends Model
{
    public $table = 'aero_viral_folders';

    public $hasMany = ['assets' => [Asset::class, 'order' => 'id']];
}
