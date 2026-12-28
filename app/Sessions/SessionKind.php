<?php

namespace App\Sessions;

/**
 * What a session compares. The value is how it is stored.
 */
enum SessionKind: string
{
    case FOLDERS = 'folders';
    case TEXT = 'text';

    /**
     * What a comparison of this kind is called before it has anything to compare.
     */
    public function title(): string
    {
        return match ($this) {
            self::FOLDERS => 'Folder Compare',
            self::TEXT => 'Text Compare',
        };
    }

    /**
     * @return class-string<FolderSettings|TextSettings>
     */
    public function settingsClass(): string
    {
        return match ($this) {
            self::FOLDERS => FolderSettings::class,
            self::TEXT => TextSettings::class,
        };
    }
}
