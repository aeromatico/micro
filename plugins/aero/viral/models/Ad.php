<?php namespace Aero\Viral\Models;

use Model;

class Ad extends Model
{
    public $table = 'aero_viral_ads';

    protected $jsonable = ['config', 'concepts'];
}
