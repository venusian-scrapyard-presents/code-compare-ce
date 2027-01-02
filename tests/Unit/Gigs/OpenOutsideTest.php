<?php

use App\Gigs\OpenOutside;

it('has the Mac open files, open them with an application, or show them', function () {
    expect(new OpenOutside(['/a b', '/c'])->commands(isMac: true))->toBe([['/usr/bin/open', '/a b', '/c']])
        ->and(new OpenOutside(['/a'], '/Applications/Editor.app')->commands(isMac: true))->toBe([['/usr/bin/open', '-a', '/Applications/Editor.app', '/a']])
        ->and(new OpenOutside(['/a'], shows: true)->commands(isMac: true))->toBe([['/usr/bin/open', '-R', '/a']]);
});

it('has another desktop do the same, showing each folder once', function () {
    expect(new OpenOutside(['/a', '/b'])->commands(isMac: false))->toBe([['xdg-open', '/a'], ['xdg-open', '/b']])
        ->and(new OpenOutside(['/x/a', '/x/b'], shows: true)->commands(isMac: false))->toBe([['xdg-open', '/x']])
        ->and(new OpenOutside(['/a'], '/usr/bin/editor')->commands(isMac: false))->toBe([['setsid', '-f', '/usr/bin/editor', '/a']]);
});
