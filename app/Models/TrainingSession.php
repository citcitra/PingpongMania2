<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TrainingSession extends Model
{
    protected $table = 'training_sessions';

    protected $fillable = [
        'user_id',
        'mode',
        'speed',
        'interval_seconds',
        'rental_duration_minutes',
        'direction',
        'sequence',
        'status',
        'machine_status',
        'started_at',
        'machine_started_at',
        'rental_expires_at',
        'ended_at',
        'duration_seconds',
        'score',
    ];

    protected $dates = [
        'started_at',
        'machine_started_at',
        'rental_expires_at',
        'ended_at',
        'created_at',
        'updated_at',
    ];

    public function user()
    {
        return $this->belongsTo('App\User');
    }
}