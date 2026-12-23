<?php namespace Aero\Workspaces\Models;

use Model;

class Run extends Model
{
    public $table = 'aero_workspaces_runs';

    protected $jsonable = ['brief', 'result'];

    protected $dates = ['claimed_at', 'finished_at'];

    public $fillable = [
        'tenant_id', 'user_id', 'area', 'status', 'brief', 'result', 'error', 'model',
        'input_tokens', 'output_tokens', 'cost_usd', 'credit_tx_id', 'claimed_at', 'finished_at',
    ];
}
