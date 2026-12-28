<?php

namespace App\Models;

use Voyager\Database\Instrument\Model;

/**
 * One row of the remembered sessions. App\Sessions\Sessions reads and writes them.
 */
class StoredSession extends Model
{
    protected $table = 'sessions';

    protected $fillable = ['kind', 'left_path', 'right_path', 'name', 'settings', 'opened_at', 'place'];

    protected function casts(): array
    {
        return [
            'settings' => 'json',
            'opened_at' => 'integer',
            'place' => 'integer',
        ];
    }
}
