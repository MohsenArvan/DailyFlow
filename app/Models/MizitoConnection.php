<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MizitoConnection extends Model
{
    protected $fillable = [
        'user_id', 'session_token', 'source_project_id', 'source_project_name', 'local_project_id', 'last_synced_at',
    ];

    protected $hidden = ['session_token'];

    protected function casts(): array
    {
        return [
            'session_token' => 'encrypted',
            'last_synced_at' => 'datetime',
            'local_project_id' => 'integer',
        ];
    }
}
