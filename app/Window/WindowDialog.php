<?php

namespace App\Window;

use Closure;
use Surface\Contracts\Toolkits\Mail\Windows\DialogAnswered;
use Surface\Toolkits\Navigation\Navigator;

/**
 * A dialog of the app's own over its window: one view, shown until it is answered or cancelled. Each question
 * that is asked this way has one of these.
 */
class WindowDialog
{
    private bool $isOpen = false;

    public function __construct(private readonly Navigator $navigator) {}

    /**
     * Show a view as a dialog.
     *
     * @param  array<string, mixed>  $props  What the view is given.
     * @param  Closure(mixed): void  $answered  Given what the view answered, or null when it was cancelled or
     *                                          there is no window to show it over.
     */
    public function present(string $view, array $props, Closure $answered): void
    {
        if (! $this->navigator->attached('main')) {
            $answered(null);

            return;
        }

        $this->isOpen = true;
        $this->navigator->kit('main')->presentDialog(
            $view,
            $props,
            function (DialogAnswered $answer) use ($answered): void {
                $this->isOpen = false;
                $answered($answer->cancelled ? null : $answer->answer);
            },
            $this->navigator,
        );
    }

    public function isOpen(): bool
    {
        return $this->isOpen;
    }
}
