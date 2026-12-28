#version 450

/* One color, as much of it as a mask lets through: how a line of text is drawn. */
layout(std140, set = 0, binding = 0) uniform Paint {
    vec4 viewport;          // scale in xy and shift in zw, from pixels to the target
    vec4 across;            // the row that gives a point its x in the paint's own space
    vec4 down;              // and its y
    vec4 color;             // premultiplied
    vec4 points;
    vec4 params;            // two radii, the opacity, and how a gradient goes on past its ends
    uvec4 counts;           // how many stops there are, and whether an image's rows are bottom-up
    vec4 stopColors[16];    // premultiplied, in order
    vec4 stopOffsets[4];    // four to a vector
} paint;

layout(set = 0, binding = 1) uniform sampler2D mask;

layout(location = 0) in vec2 at;
layout(location = 0) out vec4 pixel;

void main()
{
    pixel = paint.color * (texture(mask, at).a * paint.params.z);
}
