<?php

namespace Tests\Fixtures;

use App\Workspace\Question;
use App\Workspace\Questions;
use Closure;
use RuntimeException;

/**
 * A user whose answers a test gives beforehand, or one after another while a question is open.
 */
class AnsweredQuestions implements Questions
{
    /** @var list<string> The message of every question, and `path` with the name for a save panel. */
    public array $asked = [];

    /** @var list<Question|null> Every question, null for a save panel. */
    public array $questions = [];

    /** @var list<string|null> What is answered, in order: the text of a button, or a path. Without one the question stays open. */
    public array $answers = [];

    private ?Closure $open = null;

    public function ask(Question $question, Closure $answered): void
    {
        $this->open($question->message, $question, fn (?string $answer) => $answered(self::place($question, (string) $answer)));
    }

    public function askPath(string $name, ?string $folder, Closure $answered): void
    {
        $this->open("path {$name}", null, $answered);
    }

    public function isAsking(): bool
    {
        return ! is_null($this->open);
    }

    /**
     * Answer the open question.
     */
    public function answer(?string $answer): void
    {
        $open = $this->open ?? throw new RuntimeException('Nothing was asked.');
        $this->open = null;
        $open($answer);
    }

    private function open(string $asked, ?Question $question, Closure $answered): void
    {
        if ($this->isAsking()) {
            throw new RuntimeException("Asked [{$asked}] while another question was open.");
        }

        $this->asked[] = $asked;
        $this->questions[] = $question;
        $this->open = $answered;

        if ($this->answers !== []) {
            $this->answer(array_shift($this->answers));
        }
    }

    private static function place(Question $question, string $answer): int
    {
        $place = array_search($answer, $question->answers, true);

        return $place === false ? throw new RuntimeException("[{$question->message}] has no answer [{$answer}].") : $place;
    }
}
