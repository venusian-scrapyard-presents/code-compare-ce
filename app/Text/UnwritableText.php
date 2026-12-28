<?php

namespace App\Text;

use RuntimeException;

/**
 * A document holds characters that would be lost if it were written in its encoding.
 */
class UnwritableText extends RuntimeException
{
    /**
     * @param  list<UnwritableCharacter>  $characters
     */
    public function __construct(
        public readonly Encoding $encoding,
        public readonly array $characters,
    ) {
        $list = implode(' ', array_column($characters, 'character'));

        parent::__construct("{$encoding->value} cannot hold these characters: {$list}");
    }
}
