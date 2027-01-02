<?php
namespace Noiiolelo;

class TextFileExtractor implements LocalSourceExtractorInterface
{
    public function extract(string $path): string
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new \RuntimeException("Unable to read source file: $path");
        }
        $contents = @file_get_contents($path);
        if ($contents === false) {
            throw new \RuntimeException("Unable to read source file: $path");
        }
        return $contents;
    }
}
