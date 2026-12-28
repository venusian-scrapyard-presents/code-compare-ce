#version 450

/* Every shape: its corners from pixels to the target, and where each lies in the paint's own space. */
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

layout(location = 0) in vec2 corner;
layout(location = 1) in vec2 place;
layout(location = 0) out vec2 at;

void main()
{
    at = vec2(dot(paint.across.xyz, vec3(place, 1.0)), dot(paint.down.xyz, vec3(place, 1.0)));
    gl_Position = vec4(corner * paint.viewport.xy + paint.viewport.zw, 0.0, 1.0);
}
