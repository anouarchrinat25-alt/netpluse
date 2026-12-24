<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Alert extends Model
{
    protected $fillable = [
        'device_id',
        'severity',
        'message',
    ];

    public function device()
    {
        return $this->belongsTo(Device::class);
    }
}
