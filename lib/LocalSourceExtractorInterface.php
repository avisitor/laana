<?php
namespace Noiiolelo;

interface LocalSourceExtractorInterface
{
    public function extract(string $path): string;
}
