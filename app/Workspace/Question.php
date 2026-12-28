<?php

namespace App\Workspace;

/**
 * Something the user has to decide before the app goes on.
 */
readonly class Question
{
    /**
     * @param  string  $message  The question itself.
     * @param  string  $detail  What it is about, and what each answer does.
     * @param  non-empty-list<string>  $answers  The first is what Return gives. One named Cancel is what
     *                                           Escape gives.
     */
    public function __construct(
        public string $message,
        public string $detail,
        public array $answers,
    ) {}
}
