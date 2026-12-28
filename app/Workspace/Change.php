<?php

namespace App\Workspace;

/**
 * What happened to a tab.
 */
enum Change
{
    /** The tab is new, and is the active one. */
    case OPENED;

    /** The tab is gone. Another is active if it was. */
    case CLOSED;

    /** The tab is now the active one. */
    case ACTIVATED;

    /** The tab shows something else. */
    case REPLACED;

    /** The tabs are in another order. The tab is the active one, wherever it is now. */
    case REORDERED;

    /** What the tab shows is the same, and something about it has changed. */
    case UPDATED;
}
