<?php namespace Aero\Viral\Models;

use Model;

/** Plantilla de Videos IA: marca, voz, música, indicaciones y (opcional) un guion gráfico aprobado. */
class VideoPreset extends Model
{
    public $table = 'aero_viral_video_presets';

    public $fillable = ['name', 'slug', 'config', 'account'];

    protected $jsonable = ['config'];
}
