<?php

namespace Tests\Fixtures;

use ArrayObject;
use Closure;
use Mockery;
use Surface\Contracts\Drawing\DrawingSurface;
use Surface\Contracts\Drawing\SurfaceBacking;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Drawing\SurfaceHost;
use Surface\Contracts\Painting\PaintingFrameResult;
use Surface\Contracts\Toolkits\Dialogs\NativeDialog;
use Surface\Contracts\Toolkits\Dialogs\OpenRequest;
use Surface\Contracts\Toolkits\Mail\Menus\ContextMenuClosed;
use Surface\Contracts\Toolkits\Mail\Windows\DialogAnswered;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;
use Surface\Drawing\CommandBuffer;
use Surface\Drawing\CommandDump;
use Surface\Painting\Painting;
use Surface\Painting\Routing\RoutedPainter;
use Surface\Toolkits\Dialogs\Dialog;
use Surface\Toolkits\Kit;
use Surface\Toolkits\Menus\Menu;
use Surface\Toolkits\UI\TKColumn;
use Surface\Toolkits\Views\Component;
use Surface\Toolkits\Views\Elements\Element;
use Surface\Toolkits\Views\Mount;
use Voyager\Contracts\Core\FrameworkCore;
use Voyager\Contracts\IOPools\Promise;

/**
 * What a view has around it in a window, with no window: it keeps the menus and the file panels a view opens,
 * for the test to answer, and what is drawn on its canvases.
 */
class StandInWindow
{
    /** The context menu that was opened last, and the path of what it was opened on. */
    public ?Menu $menu = null;

    public ?string $menuOn = null;

    /** What the last file panel was asked for. */
    public ?OpenRequest $request = null;

    /** How often the view asked to be rendered again. */
    public int $renders = 0;

    /** Whether the painters are busy with a frame. */
    public bool $isPainting = false;

    public readonly Kit $kit;

    /** @var array<string, string> The last frame of each painter, one command on a line. */
    private array $frames = [];

    /** @var array<string, int> How many frames each painter was handed. */
    private array $counts = [];

    /** @var array<string, Closure|null> Who hears of each painter's frames. */
    private array $heard = [];

    private ?Closure $answer = null;

    /** @var list<string> */
    private array $paths = [];

    public function __construct()
    {
        $this->kit = Mockery::mock(Kit::class);
        $this->kit->shouldReceive('content')->andReturnUsing(fn () => $this->content());
        $this->kit->shouldReceive('contextMenu')->andReturnUsing(function (TKPrimitive $on, Menu $menu, float $x, float $y, ?Closure $answered = null): void {
            [$this->menu, $this->menuOn, $this->answer] = [$menu, $on->path(), $answered];
        });
        $this->kit->shouldReceive('openFile')->andReturnUsing(function (OpenRequest $request, Closure $answered): void {
            [$this->request, $this->answer] = [$request, $answered];
        });
    }

    /**
     * Put a view in it.
     *
     * @param  list<string>  $inside  Paths of what the components in the view have, which render by themselves.
     */
    public function hold(Component $view, array $inside = []): void
    {
        $view->mountedIn(new Mount($this->kit, refresh: function (): void {
            $this->renders++;
        }));
        $this->paths = [...self::pathsIn($view->render(), ''), ...$inside];
    }

    /**
     * Put a view in a dialog over it, where the view can answer.
     *
     * @return ArrayObject<int, DialogAnswered> What the view answered, once it has.
     */
    public function holdInDialog(Component $view, FrameworkCore $app): ArrayObject
    {
        $answers = new ArrayObject;
        $this->kit->shouldReceive('name')->andReturn('main');
        $this->kit->shouldReceive('forgetDialog', 'post');
        $content = Mockery::mock(TKColumn::class);
        $content->shouldReceive('isRemoved')->andReturn(true);
        $native = Mockery::mock(NativeDialog::class);
        $native->shouldReceive('close');
        $dialog = new Dialog($this->kit, $content, $native, $app, fn (DialogAnswered $answer) => $answers->append($answer));
        $view->mountedIn(new Mount($this->kit, refresh: function (): void {
            $this->renders++;
        }, dialog: $dialog));
        $view->mounted();

        return $answers;
    }

    /**
     * Give a surface a canvas of a size in points, and a painter that keeps what it is handed.
     */
    public function putOnCanvas(DrawingSurface $surface, string $painter, int $width, int $height): void
    {
        $host = Mockery::mock(SurfaceHost::class);
        $surface->claim($host);
        $surface->attach($host, new SurfaceGeometry($width, $height), new SurfaceBacking);

        $stands = Mockery::mock(RoutedPainter::class);
        $stands->shouldReceive('surface')->andReturn($surface);
        $stands->shouldReceive('inFlight')->andReturnUsing(fn () => $this->isPainting);
        $stands->shouldReceive('release')->andReturnSelf();
        $stands->shouldReceive('onPainted')->andReturnUsing(function (?Closure $painted) use ($painter, $stands): RoutedPainter {
            $this->heard[$painter] = $painted;

            return $stands;
        });
        $stands->shouldReceive('submit')->andReturnUsing(function (CommandBuffer $commands) use ($painter): mixed {
            $commands->play($dump = new CommandDump);
            $this->frames[$painter] = (string) $dump;
            $this->counts[$painter] = $this->submitted($painter) + 1;

            return Mockery::mock(Promise::class);
        });
        Closure::bind(fn () => self::$instance->painters[$painter] = $stands, null, Painting::class)();
    }

    /**
     * What a painter drew last, or nothing.
     */
    public function frame(string $painter): string
    {
        return $this->frames[$painter] ?? '';
    }

    public function submitted(string $painter): int
    {
        return $this->counts[$painter] ?? 0;
    }

    /**
     * Say what became of a painter's last frame.
     */
    public function painted(string $painter, PaintingFrameResult $frame): void
    {
        ($this->heard[$painter])($frame);
    }

    /**
     * The ids in the menu that is open, those that can be chosen only when told to.
     *
     * @return list<string>
     */
    public function menuIds(bool $enabled = false): array
    {
        $items = array_merge(...array_map(fn (object $item) => $item instanceof Menu ? $item->items : [$item], $this->menu->items));
        $items = array_filter($items, fn (object $item) => isset($item->id) && (! $enabled || $item->enabled));

        return array_values(array_column($items, 'id'));
    }

    /**
     * Choose an item of the menu that is open, or none.
     */
    public function choose(?string $id): void
    {
        $this->answer(new ContextMenuClosed('main', (string) $this->menuOn, 'stand-in', $id));
    }

    public function answer(object $answer): void
    {
        [$answered, $this->answer] = [$this->answer, null];
        $answered($answer);
    }

    private function content(): TKPrimitiveGroup
    {
        $content = Mockery::mock(TKPrimitiveGroup::class);
        $content->shouldReceive('path')->andReturn('root');
        $content->shouldReceive('children')->andReturn(array_map(function (string $path): TKPrimitive {
            $primitive = Mockery::mock(TKPrimitive::class);
            $primitive->shouldReceive('path')->andReturn("root.{$path}");

            return $primitive;
        }, $this->paths));

        return $content;
    }

    /**
     * The paths of the named elements in what a view renders. One without a name is a question mark in them.
     *
     * @return list<string>
     */
    private static function pathsIn(Element $element, string $before): array
    {
        $path = $before.($element->named() ?? '?');
        $paths = is_null($element->named()) ? [] : [$path];

        foreach (array_filter($element->children()) as $child) {
            $paths = [...$paths, ...self::pathsIn($child, "{$path}.")];
        }

        return $paths;
    }
}
