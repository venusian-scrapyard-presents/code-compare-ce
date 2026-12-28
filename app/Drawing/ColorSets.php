<?php

namespace App\Drawing;

use Surface\Contracts\Windowing\Appearance;

/**
 * The colours of config/colors.php for a light window and for a dark one, with the toolkit's own in their
 * place.
 */
readonly class ColorSets
{
    /** @var array<string, string> */
    private array $light;

    /** @var array<string, string> */
    private array $dark;

    /**
     * Both are laid out alike: the light colours by name, and under `dark` those of a dark window. A dark one
     * that is left out is as in the light set.
     *
     * @param  array<string, mixed>  $colors  The app's.
     * @param  array<string, mixed>  $toolkit  The toolkit's own for any of them.
     */
    public function __construct(array $colors, array $toolkit = [])
    {
        $dark = [...($colors['dark'] ?? []), ...($toolkit['dark'] ?? [])];
        unset($colors['dark'], $toolkit['dark']);

        $this->light = [...$colors, ...$toolkit];
        $this->dark = [...$this->light, ...$dark];
    }

    /**
     * The set for what a window is drawn as. The light one is also for a system nobody has asked yet.
     *
     * @return array<string, string>
     */
    public function for(Appearance $shown): array
    {
        return $shown === Appearance::DARK ? $this->dark : $this->light;
    }
}
