#version 450

/* A gradient from a circle, points.zw and params.y, to one around it, points.xy and params.x. Each point has the
   color of the largest circle between the two that passes through it, and none where no circle does. */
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

layout(location = 0) in vec2 at;
layout(location = 0) out vec4 pixel;

/* The color a gradient has at a distance along it, which goes on past its ends as params.w says. */
vec4 colorAt(float distance)
{
    const int last = int(paint.counts.x) - 1;

    if (last < 0) {
        return vec4(0.0);
    }

    // 0 keeps the end's color, 1 begins again, 2 comes back.
    const float on = paint.params.w > 1.5
        ? 1.0 - abs(mod(distance, 2.0) - 1.0)
        : (paint.params.w > 0.5 ? fract(distance) : clamp(distance, 0.0, 1.0));

    vec4 color = paint.stopColors[0];

    for (int stop = 1; stop <= last; stop++) {
        const float before = paint.stopOffsets[(stop - 1) >> 2][(stop - 1) & 3];
        const float after = paint.stopOffsets[stop >> 2][stop & 3];

        color = mix(color, paint.stopColors[stop], after > before ? clamp((on - before) / (after - before), 0.0, 1.0) : step(after, on));
    }

    return color;
}

void main()
{
    const vec2 way = paint.points.xy - paint.points.zw;
    const vec2 outward = at - paint.points.zw;
    const float first = paint.params.y;
    const float growth = paint.params.x - first;

    // The circle at t has its center at t of the way and the radius first + t * growth: a t^2 - 2 b t + c = 0.
    const float a = dot(way, way) - growth * growth;
    const float b = dot(outward, way) + first * growth;
    const float c = dot(outward, outward) - first * first;
    float t = -1.0;
    bool passes = false;

    if (abs(a) < 1e-6) {
        passes = abs(b) > 1e-6;
        t = passes ? c / (2.0 * b) : 0.0;
    } else {
        const float under = b * b - a * c;

        if (under >= 0.0) {
            const float root = sqrt(under);
            const float one = (b + root) / a;
            const float other = (b - root) / a;

            passes = true;
            t = max(one, other);
            t = first + t * growth >= 0.0 ? t : min(one, other);
        }
    }

    pixel = passes && first + t * growth >= 0.0 ? colorAt(t) * paint.params.z : vec4(0.0);
}
