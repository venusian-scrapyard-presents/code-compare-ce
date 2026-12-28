#version 450

/* Marks where a shape is. Its color is not kept. */
layout(location = 0) in vec2 at;
layout(location = 0) out vec4 pixel;

void main()
{
    pixel = vec4(0.0);
}
