<?php

namespace App\Commands;

use App\Workspace\TabKind;
use App\Workspace\Workspace;
use Closure;

/**
 * One thing the user can do. A key, a menu item and a button for it are all made from this.
 */
readonly class Command
{
    /**
     * @param  string  $id  Such as `tabs.close`.
     * @param  Group|null  $group  The menu it is in, or null when it is only in a context menu.
     * @param  Closure(Workspace): mixed  $run  Finds what it acts on in the workspace.
     * @param  string|null  $shortcut  Such as `Primary+Shift+]`, where `Primary` is Command on a Mac.
     * @param  TabKind|null  $tab  The kind of tab it belongs to, or null for any.
     * @param  (Closure(Workspace): bool)|null  $enabled  Asked only while such a tab is active. Null
     *                                                    when it can always run there.
     * @param  (Closure(Workspace): bool)|null  $checked  Whether what it sets is on now, asked only while
     *                                                    such a tab is active. Null when it sets nothing.
     * @param  bool  $beginsSection  Whether a line is drawn above it in its menu.
     * @param  bool  $onAnyTab  Whether it can be run on a tab that is not the active one. Its closures are
     *                          then given that tab after the workspace, and must not look for the active one.
     * @param  string|null  $replaces  The id of an item in the bar of config/ui-toolkits.php that this one
     *                                 takes the place of there, such as `standard.undo`. It needs no group.
     * @param  (Closure(Workspace): string)|null  $caption  The title as it is now, asked only while such a
     *                                                      tab is active. Null when it is always the same.
     */
    public function __construct(
        public string $id,
        public string $title,
        public ?Group $group,
        public Closure $run,
        public ?string $shortcut = null,
        public ?TabKind $tab = null,
        public ?Closure $enabled = null,
        public ?Closure $checked = null,
        public bool $beginsSection = false,
        public bool $onAnyTab = false,
        public ?string $replaces = null,
        public ?Closure $caption = null,
    ) {}

    /**
     * The shortcut on the system the app runs on: its own on a Mac, and elsewhere the one config/shortcuts.php has
     * for it, if it has one.
     */
    public function keys(?bool $isMac = null): ?string
    {
        return $isMac ?? PHP_OS_FAMILY === 'Darwin' ? $this->shortcut : config('shortcuts')[$this->id] ?? $this->shortcut;
    }
}
