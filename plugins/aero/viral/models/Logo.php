<?php namespace Aero\Viral\Models;

use Model;

class Logo extends Model
{
    public $table = 'aero_viral_logos';

    protected $jsonable = ['config', 'concepts'];
}
