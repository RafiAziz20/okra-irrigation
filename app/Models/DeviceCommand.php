<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DeviceCommand extends Model
{
    protected $table = 'device_commands';

    protected $fillable = [
        'device_id',
        'cmd',
        'payload_json',
        'status',
        'requested_by_ip',
        'note',
        'sent_at',
        'failed_at',
    ];

    protected $casts = [
        'payload_json' => 'array',
        'sent_at' => 'datetime',
        'failed_at' => 'datetime',
    ];
}
