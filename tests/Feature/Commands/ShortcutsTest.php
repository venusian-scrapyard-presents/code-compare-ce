<?php

use App\Commands\Command;
use App\Commands\Registry;
use Surface\Toolkits\Menus\Shortcut;
use Tests\Fixtures\StoredApp;

/** The keys of a shortcut where Primary is Control, in one order. */
function keysOffAMac(string $spec): string
{
    $shortcut = Shortcut::of($spec);

    return implode('+', [...array_keys(array_filter(['Ctrl' => $shortcut->primary || $shortcut->ctrl, 'Alt' => $shortcut->alt, 'Shift' => $shortcut->shift])), $shortcut->key->value]);
}

it('has a shortcut of its own off a Mac for each command whose keys another thing has there', function () {
    $app = StoredApp::boot();

    try {
        $commands = $app->make(Registry::class);
        $elsewhere = config('shortcuts');

        // Each stands for a command that is there.
        expect(array_filter(array_keys($elsewhere), fn (string $id) => ! $commands->has($id)))->toBe([])
            ->and($commands->get('text.copy-to-right')->keys(true))->toBe('Primary+Alt+Right')
            ->and($commands->get('text.copy-to-right')->keys(false))->toBe('Alt+Right')
            ->and($commands->get('text.save')->keys(false))->toBe('Primary+S');

        $having = array_filter($commands->all(), fn (Command $command) => ! is_null($command->keys(false)));

        // The desktop's own, and what a text answers to by itself.
        $taken = [
            'Ctrl+Alt+Up', 'Ctrl+Alt+Down', 'Ctrl+Alt+Left', 'Ctrl+Alt+Right', 'Alt+F4', 'Alt+Tab', 'Alt+Space',
            'Ctrl+Left', 'Ctrl+Right', 'Ctrl+Shift+Left', 'Ctrl+Shift+Right', 'Ctrl+Up', 'Ctrl+Down', 'Ctrl+Home', 'Ctrl+End',
            'Ctrl+Shift+Home', 'Ctrl+Shift+End',
        ];

        foreach ($having as $command) {
            expect(keysOffAMac($command->keys(false)))->not->toBeIn($taken, $command->id);

            foreach ($having as $other) {
                $meet = $command !== $other && (is_null($command->tab) || is_null($other->tab) || $command->tab === $other->tab);

                expect($meet && keysOffAMac($command->keys(false)) === keysOffAMac($other->keys(false)))->toBeFalse("{$command->id} and {$other->id} have the same keys");
            }
        }
    } finally {
        StoredApp::end($this);
    }
});
