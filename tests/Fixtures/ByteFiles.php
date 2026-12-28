<?php

namespace Tests\Fixtures;

/**
 * Files written byte for byte in a temporary folder that is removed after the test.
 */
class ByteFiles extends FolderFixture
{
    public function write(string $bytes, string $name = 'file.txt'): string
    {
        $path = $this->at($name);

        file_put_contents($path, $bytes);

        return $path;
    }
}
