<?php

namespace App\Models;

use Voyager\Database\Instrument\Model;

/**
 * One value the app remembers, by its key. App\Sessions\AppSettings reads and writes them.
 */
class StoredSetting extends Model
{
    protected $table = 'app_settings';

    protected $fillable = ['key', 'value'];

    protected function casts(): array
    {
        return ['value' => 'json'];
    }
}
