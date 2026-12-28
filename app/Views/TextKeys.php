<?php

namespace App\Views;

use App\Commands\Registry;
use App\Workspace\TextBrowser;
use App\Workspace\TextEditor;
use Closure;
use Surface\Contracts\Input\Key;
use Surface\Contracts\Input\Modifiers;
use Surface\Contracts\Toolkits\UI\TextCommand;
use Surface\Contracts\Toolkits\UI\TextMotion;

/**
 * What the keyboard does in a text comparison: the editing commands the system makes of the keys, each
 * turned into a move of the caret, an edit, or a command of the app.
 */
final class TextKeys
{
    public function __construct(
        private readonly TextBrowser $browser,
        private readonly TextEditor $editor,
        private readonly Registry $commands,
    ) {}

    public function carryOut(TextCommand $command, ?TextMotion $motion): KeyEffect
    {
        return match ($command) {
            TextCommand::MOVE, TextCommand::SELECT, TextCommand::SCROLL => $this->moveCaret($command === TextCommand::SELECT, $motion),
            TextCommand::DELETE => $this->deleteTo($motion),
            TextCommand::NEW_LINE => $this->edit($this->editor->newLine(...)),
            TextCommand::TAB => $this->edit($this->editor->tab(...)),
            TextCommand::BACK_TAB => $this->edit($this->editor->unindent(...)),
            TextCommand::SELECT_ALL => $this->run('text.select-all'),
            TextCommand::CUT => $this->run('text.cut'),
            TextCommand::COPY => $this->run('text.copy'),
            TextCommand::PASTE => $this->run('text.paste'),
            TextCommand::UNDO => $this->run('text.undo'),
            TextCommand::REDO => $this->run('text.redo'),
            default => KeyEffect::NOTHING,
        };
    }

    /**
     * Return with Control or Option. The system makes the same command of several of these, so they are told
     * apart by the key, and the command is passed over.
     */
    public function press(Key $key, Modifiers $modifiers, bool $repeat): void
    {
        if (! in_array($key, [Key::ENTER, Key::NUMPAD_ENTER], true) || $modifiers->meta || $modifiers->control === $modifiers->alt) {
            return;
        }

        if ($modifiers->control) {
            $this->commands->run($modifiers->shift ? 'text.insert-line-before' : 'text.insert-line-after');
        } elseif (! $modifiers->shift && ! $repeat) {
            $this->commands->run('text.full-edit');
        }
    }

    /**
     * Home, End, Page Up and Page Down are scrolling to the system, and move the caret here.
     */
    private function moveCaret(bool $extends, ?TextMotion $motion): KeyEffect
    {
        match ($motion) {
            TextMotion::LEFT, TextMotion::BACKWARD => $this->browser->left($extends),
            TextMotion::RIGHT, TextMotion::FORWARD => $this->browser->right($extends),
            TextMotion::WORD_LEFT, TextMotion::WORD_BACKWARD => $this->browser->left($extends, byWord: true),
            TextMotion::WORD_RIGHT, TextMotion::WORD_FORWARD => $this->browser->right($extends, byWord: true),
            TextMotion::LINE_LEFT, TextMotion::LINE_START, TextMotion::PARAGRAPH_START => $this->browser->lineStart($extends),
            TextMotion::LINE_RIGHT, TextMotion::LINE_END, TextMotion::PARAGRAPH_END => $this->browser->lineEnd($extends),
            TextMotion::UP => $this->browser->move(-1, $extends),
            TextMotion::DOWN => $this->browser->move(1, $extends),
            TextMotion::PAGE_UP => $this->browser->page(-1, $extends),
            TextMotion::PAGE_DOWN => $this->browser->page(1, $extends),
            TextMotion::DOCUMENT_START => $this->browser->documentStart($extends),
            TextMotion::DOCUMENT_END => $this->browser->documentEnd($extends),
            default => null,
        };

        return KeyEffect::MOVED;
    }

    private function deleteTo(?TextMotion $motion): KeyEffect
    {
        match ($motion) {
            TextMotion::BACKWARD, TextMotion::LEFT => $this->editor->deleteBackward(),
            TextMotion::FORWARD, TextMotion::RIGHT => $this->editor->deleteForward(),
            TextMotion::WORD_BACKWARD, TextMotion::WORD_LEFT => $this->editor->deleteToWordStart(),
            TextMotion::WORD_FORWARD, TextMotion::WORD_RIGHT => $this->editor->deleteToWordEnd(),
            TextMotion::LINE_START, TextMotion::LINE_LEFT, TextMotion::PARAGRAPH_START => $this->editor->deleteToLineStart(),
            TextMotion::LINE_END, TextMotion::LINE_RIGHT, TextMotion::PARAGRAPH_END => $this->editor->deleteToLineEnd(),
            default => null,
        };

        return KeyEffect::EDITED;
    }

    /**
     * @param  Closure(): mixed  $act
     */
    private function edit(Closure $act): KeyEffect
    {
        $act();

        return KeyEffect::EDITED;
    }

    private function run(string $id): KeyEffect
    {
        $this->commands->run($id);

        return KeyEffect::NOTHING;
    }
}
