<?php

namespace App\Drawing;

use Closure;
use InvalidArgumentException;
use Surface\NutsAndBolts\Color;
use WeakMap;

/**
 * The app's colours by name, as the numbers drawing commands take. Painters ask it for each colour as they
 * draw, so one that is handed other colours is all they need to draw in them.
 */
class Palette
{
    /** @var array<string, int> */
    private array $read = [];

    /** @var WeakMap<object, Closure> What to call when the colours change, for as long as who asked is there. */
    private WeakMap $watching;

    /**
     * @param  array<string, string>  $colors  Each as `#RRGGBB` or `#RRGGBBAA`.
     */
    public function __construct(private array $colors)
    {
        $this->watching = new WeakMap;
    }

    /**
     * The one palette of the app. It has the colours in force: those of config/colors.php for what the window
     * is drawn as, with the toolkit's own in their place.
     */
    public static function configured(): self
    {
        return app(self::class);
    }

    /**
     * Have other colours from now on, and say so to whoever draws with them.
     *
     * @param  array<string, string>  $colors
     */
    public function take(array $colors): void
    {
        if ($colors === $this->colors) {
            return;
        }

        [$this->colors, $this->read] = [$colors, []];

        foreach ($this->watching as $who => $changed) {
            $changed($who);
        }
    }

    /**
     * Hear when the colours have changed.
     *
     * @template T of object
     *
     * @param  T  $who  Is not kept: when it goes, nothing is called any more.
     * @param  Closure(T): void  $changed  Given $who, which it must not hold itself.
     */
    public function onChange(object $who, Closure $changed): void
    {
        $this->watching[$who] = $changed;
    }

    /**
     * A colour with its opacity in the highest byte, then red, green and blue.
     */
    public function color(string $name): int
    {
        return $this->read[$name] ??= $this->read($name);
    }

    private function read(string $name): int
    {
        $color = Color::hex($this->colors[$name] ?? throw new InvalidArgumentException("There is no colour [{$name}]."));

        return $color->a << 24 | $color->r << 16 | $color->g << 8 | $color->b;
    }
}
