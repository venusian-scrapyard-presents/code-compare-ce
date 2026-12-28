<?php

namespace App\Drawing;

use Surface\Contracts\Painting\Shading\Shader;
use Surface\Contracts\Painting\Shading\ShaderRole;
use Surface\Contracts\Painting\Shading\ShaderSet;
use Surface\Contracts\Painting\Shading\ShaderSource;
use Surface\Contracts\Painting\Shading\ShaderStage;

/**
 * What a graphics card runs to draw the compare views, for a painter that has no shaders of its own, as Vulkan's.
 * There is one for each way a drawing is filled, written in GLSL in resources/shaders, and all of them place
 * their corners alike. The app ships them compiled, by bin/shaders, so nothing is compiled as it starts.
 */
final class Shaders
{
    /** The set by the name config/painting.php has it by. */
    public static function set(): ShaderSet
    {
        $corners = self::compiled('paint.vert', ShaderStage::VERTEX);

        return new ShaderSet('codecompare', ...array_map(
            static fn (ShaderRole $role): Shader => new Shader($role->value, $role, [$corners, self::compiled("{$role->value}.frag", ShaderStage::FRAGMENT)]),
            ShaderRole::cases(),
        ));
    }

    private static function compiled(string $file, ShaderStage $stage): ShaderSource
    {
        return new ShaderSource('spirv', $stage, (string) file_get_contents(base_path("resources/shaders/{$file}.spv")));
    }
}
