<?php namespace Aero\Viral\Models;

use Model;

class AiVideo extends Model
{
    public const RUNNING = ['voice', 'storyboard', 'render'];

    public $table = 'aero_viral_ai_videos';

    public $fillable = ['preset_id', 'requested_by', 'title', 'config'];

    protected $jsonable = ['config'];

    public function beforeCreate(): void
    {
        $this->uuid = $this->uuid ?: (string) \Str::uuid();
    }
}
