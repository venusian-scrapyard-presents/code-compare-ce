<?php

namespace App\Runner\Sketches;

use Surface\Fonts\Text;
use Surface\Input\Input;
use Surface\Images\Images;
use Surface\Media\Media;
use Surface\Muxing\Muxing;
use Surface\Painting\Painting;
use Surface\Core\Shells\ToolkitShell;
use Surface\Core\Bootstrap\LoadFonts;
use Surface\Core\Bootstrap\LoadSignals;
use Surface\Core\Bootstrap\ConnectInputDevices;
use Surface\Core\Bootstrap\LoadEventLoopBreaker;
use Surface\Core\Bootstrap\LoadNavigationService;
use Surface\Core\Bootstrap\ConnectWindowingBridge;
use Surface\Core\Bootstrap\ConnectPaintingShaders;
use Surface\Core\Bootstrap\ConnectPaintingLibraries;
use Surface\Painting\Shading\ShaderCompiling;
use Surface\Toolkits\Navigation\Navigator;
use Voyager\Contracts\Sketches\SketchLoopResult;
use Voyager\Contracts\NutsAndBolts\ApplicationShell;

/**
 * A sketch that shows one Sharp view in a toolkit window, and ends when the window closes. It brings up
 * what the windowed application's kernel does, with the same bootstrappers in the same order, and shows
 * the view the sketch names in place of the starting route.
 */
abstract class ToolkitSketch extends Sketch
{
    private ?ToolkitShell $shell = null;

    /**
     * The view the window shows, by its Sharp name.
     */
    abstract protected function view(): string;

    /**
     * @return array<string, mixed> what the view is given
     */
    protected function props(): array
    {
        return [];
    }

    protected function title(): string
    {
        return class_basename(static::class);
    }

    /**
     * @return array{int, int} the window's width and height in points
     */
    protected function size(): array
    {
        return [720, 560];
    }

    public function boot(): void
    {
        [$width, $height] = $this->size();
        config([
            'ui-toolkits.window.title' => $this->title(),
            'ui-toolkits.window.width' => $width,
            'ui-toolkits.window.height' => $height,
        ]);

        $shell = app(ApplicationShell::class);
        $this->shell = $shell instanceof ToolkitShell ? $shell : null;

        foreach ([
            LoadEventLoopBreaker::class,
            LoadSignals::class,
            ConnectWindowingBridge::class,
            LoadNavigationService::class,
            LoadFonts::class,
            ConnectPaintingLibraries::class,
            ConnectPaintingShaders::class,
            ConnectInputDevices::class,
        ] as $bootstrapper) {
            app($bootstrapper)->bootstrap(app());
        }

        $this->shell?->open();
        app(Navigator::class)->render($this->view(), $this->props(), window: 'main');
    }

    /**
     * The loop hands a sketch its mail in place of the signals an application gets it as, so each piece
     * is passed on to them: that is how the view hears what a person did, and how the window closing ends
     * the sketch.
     */
    public function loop(array $mail = []): SketchLoopResult
    {
        foreach ($mail as $piece) {
            app('signals')->dispatch($piece);
        }

        return SketchLoopResult::CONTINUE;
    }

    /**
     * Lets everything go in the order the kernel does: input first, while the window is up, and the fonts
     * after all that draws with them.
     */
    public function shutdown(): void
    {
        Input::close();
        Painting::close();
        ShaderCompiling::close();
        Media::close();
        Muxing::close();
        Images::close();
        $this->shell?->close();
        Text::close();
    }
}
