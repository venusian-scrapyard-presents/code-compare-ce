<?php

namespace App\Window;

use App\Workspace\Question;
use App\Workspace\Questions;
use Closure;
use Surface\Contracts\Toolkits\Dialogs\Alert;
use Surface\Contracts\Toolkits\Dialogs\AlertStyle;
use Surface\Contracts\Toolkits\Dialogs\SaveRequest;
use Surface\Contracts\Toolkits\Mail\Windows\AlertAnswered;
use Surface\Contracts\Toolkits\Mail\Windows\SaveAnswered;
use Surface\Toolkits\Navigation\Navigator;
use Voyager\Contracts\IOPools\Loop as LoopInterface;

/**
 * Asks with the toolkit's alerts and its save panel, on the app's window. The answer is given on the
 * loop's next turn, when the panel is out of the way of another one.
 */
class WindowQuestions implements Questions
{
    private bool $isOpen = false;

    public function __construct(
        private readonly Navigator $navigator,
        private readonly LoopInterface $loop,
    ) {}

    public function ask(Question $question, Closure $answered): void
    {
        $cancel = array_search('Cancel', $question->answers, true);

        if (! $this->navigator->attached('main')) {
            $answered($cancel === false ? 0 : $cancel);

            return;
        }

        $loses = is_null($question->loses) ? false : array_search($question->loses, $question->answers, true);
        $this->isOpen = true;
        $this->navigator->kit('main')->alert(
            new Alert(
                $question->message, $question->detail, $question->answers, 0, $cancel === false ? -1 : $cancel, AlertStyle::WARNING,
                $loses === false ? -1 : $loses,
            ),
            fn (AlertAnswered $answer) => $this->give($answered, $answer->button),
        );
    }

    public function askPath(string $name, ?string $folder, Closure $answered): void
    {
        if (! $this->navigator->attached('main')) {
            $answered(null);

            return;
        }

        $this->isOpen = true;
        $this->navigator->kit('main')->saveFile(
            new SaveRequest($name, folder: $folder),
            fn (SaveAnswered $answer) => $this->give($answered, $answer->path),
        );
    }

    public function isAsking(): bool
    {
        return $this->isOpen;
    }

    private function give(Closure $answered, int|string|null $answer): void
    {
        $this->loop->at(0.0, function () use ($answered, $answer): void {
            $this->isOpen = false;
            $answered($answer);
        });
    }
}
