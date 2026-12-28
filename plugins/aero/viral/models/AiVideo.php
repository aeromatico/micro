<?php namespace Aero\Viral\Models;

use Model;

class AiVideo extends Model
{
    public const RUNNING = ['voice', 'storyboard', 'render'];

    public $table = 'aero_viral_ai_videos';

    public $fillable = ['preset_id', 'requested_by', 'title', 'config'];

    protected $jsonable = ['config'];

    /** Marca el video como fallido y devuelve lo cobrado. */
    public function fail(string $message): void
    {
        $this->status = 'failed';
        $this->error_message = mb_substr($message, 0, 400);
        $this->save();
        \Aero\Viral\Classes\Video\VideoBilling::refund($this);
    }

    public function beforeCreate(): void
    {
        $this->uuid = $this->uuid ?: (string) \Str::uuid();
    }
}
