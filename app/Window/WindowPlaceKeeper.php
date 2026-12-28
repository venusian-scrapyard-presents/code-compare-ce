<?php

namespace App\Window;

use App\Sessions\AppSettings;
use App\Sessions\WindowFrame;
use Surface\Contracts\Toolkits\Mail\Windows\WindowMoved;
use Surface\Contracts\Toolkits\Mail\Windows\WindowResized;
use Surface\Toolkits\Navigation\Navigator;
use Voyager\Contracts\Core\FrameworkCore;
use Voyager\Contracts\IOPools\LoopResources\Timer;

/**
 * Opens the main window where it was left, at the size it had. The toolkit moves it to a display that is
 * there when the one it was on is gone.
 */
class WindowPlaceKeeper
{
    /** Where the window is, while that is not stored yet. */
    private ?WindowFrame $frame = null;

    private ?Timer $due = null;

    /**
     * @param  float  $rest  How long the window has to rest before its place is stored, in seconds.
     */
    public function __construct(
        private readonly FrameworkCore $app,
        private readonly float $rest = 0.5,
    ) {}

    /**
     * Connect it. The window takes its place from the config as it opens, so this comes before that.
     */
    public function connect(): void
    {
        if (! is_null($frame = $this->app->make(AppSettings::class)->windowFrame())) {
            foreach (['x' => $frame->x, 'y' => $frame->y, 'width' => $frame->width, 'height' => $frame->height] as $part => $points) {
                $this->app['config']->set("ui-toolkits.window.{$part}", $points);
            }
        }

        $this->app['signals']->listen(WindowMoved::class, fn (WindowMoved $moved) => $this->changed($moved->window));
        $this->app['signals']->listen(WindowResized::class, fn (WindowResized $resized) => $this->changed($resized->window, $resized->width, $resized->height));
        $this->app->get('event-loop')->onStop($this->store(...));
    }

    /**
     * Take in that a window was moved or given another size. One that fills a display of its own has no place,
     * and opens as it was before that.
     */
    private function changed(string $window, ?int $width = null, ?int $height = null): void
    {
        $navigator = $this->app->make(Navigator::class);
        $place = $window === 'main' && $navigator->attached('main') ? $navigator->kit('main')->window()->place() : null;

        if (is_null($place)) {
            return;
        }

        $before = $this->frame ?? $this->app->make(AppSettings::class)->windowFrame();
        $config = $this->app['config'];
        $this->frame = new WindowFrame(
            $place->x,
            $place->y,
            $width ?? $before?->width ?? (int) $config->get('ui-toolkits.window.width'),
            $height ?? $before?->height ?? (int) $config->get('ui-toolkits.window.height'),
        );
        $this->due?->cancel();
        $this->due = $this->app->get('event-loop')->at($this->rest, $this->store(...));
    }

    private function store(): void
    {
        if (! is_null($this->frame)) {
            $this->app->make(AppSettings::class)->rememberWindowFrame($this->frame);
            $this->frame = null;
        }
    }
}
