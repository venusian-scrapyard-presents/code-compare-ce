<?php

namespace App\Views;

use App\Commands\Registry;
use App\Workspace\FolderBrowser;
use Surface\Contracts\Toolkits\UI\TextCommand;
use Surface\Contracts\Toolkits\UI\TextMotion;

/**
 * What the keyboard does in a folder comparison: the editing commands the system makes of the keys, each
 * turned into a move of the current row or a command of the app.
 */
final class FolderKeys
{
    public function __construct(
        private readonly FolderBrowser $browser,
        private readonly Registry $commands,
    ) {}

    public function carryOut(TextCommand $command, ?TextMotion $motion): KeyEffect
    {
        if ($command === TextCommand::NEW_LINE) {
            $this->commands->run('folders.open-row');

            return KeyEffect::NOTHING;
        }

        if ($command === TextCommand::CANCEL) {
            $this->browser->leaveComparing();

            return KeyEffect::NOTHING;
        }

        // Home, End, Page Up and Page Down are scrolling to the system, and move the current row here.
        $extends = $command === TextCommand::SELECT;

        match ([$command, $motion]) {
            [TextCommand::MOVE, TextMotion::UP], [TextCommand::SELECT, TextMotion::UP] => $this->browser->move(-1, $extends),
            [TextCommand::MOVE, TextMotion::DOWN], [TextCommand::SELECT, TextMotion::DOWN] => $this->browser->move(1, $extends),
            [TextCommand::SCROLL, TextMotion::PAGE_UP], [TextCommand::MOVE, TextMotion::PAGE_UP], [TextCommand::SELECT, TextMotion::PAGE_UP] => $this->browser->page(-1, $extends),
            [TextCommand::SCROLL, TextMotion::PAGE_DOWN], [TextCommand::MOVE, TextMotion::PAGE_DOWN], [TextCommand::SELECT, TextMotion::PAGE_DOWN] => $this->browser->page(1, $extends),
            [TextCommand::SCROLL, TextMotion::DOCUMENT_START], [TextCommand::SELECT, TextMotion::DOCUMENT_START] => $this->browser->moveTo(0, $extends),
            [TextCommand::SCROLL, TextMotion::DOCUMENT_END], [TextCommand::SELECT, TextMotion::DOCUMENT_END] => $this->browser->moveTo(PHP_INT_MAX, $extends),
            [TextCommand::MOVE, TextMotion::LEFT] => $this->browser->left(),
            [TextCommand::MOVE, TextMotion::RIGHT] => $this->browser->right(),
            [TextCommand::SELECT, TextMotion::LEFT] => $this->commands->run('folders.select-left'),
            [TextCommand::SELECT, TextMotion::RIGHT] => $this->commands->run('folders.select-right'),
            default => null,
        };

        return KeyEffect::MOVED;
    }
}
