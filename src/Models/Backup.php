<?php

namespace Gokulsingh\IncrementalBackup\Models;

use Illuminate\Database\Eloquent\Model;

class Backup extends Model
{
    protected $table = 'backups';
    protected $fillable = ['type', 'path', 'metadata'];
    protected $casts = [
        'metadata' => 'array',
    ];
}
