<?php
namespace Noiiolelo;

class LocalSourceRegistry
{
    /** @var array<string,array{extractor:LocalSourceExtractorInterface,mime:string}> */
    private array $formats = [];

    public function __construct()
    {
        $this->register('txt', new TextFileExtractor(), 'text/plain');
        $this->register('pdf', new PdfFileExtractor(), 'application/pdf');
    }

    public function register(string $extension, LocalSourceExtractorInterface $extractor, string $mimeType): void
    {
        $key = strtolower(ltrim(trim($extension), '.'));
        if ($key === '') {
            throw new \InvalidArgumentException('Extension must not be empty');
        }
        $this->formats[$key] = ['extractor' => $extractor, 'mime' => $mimeType];
    }

    /** @return list<string> */
    public function extensions(): array
    {
        $keys = array_keys($this->formats);
        sort($keys);
        return $keys;
    }

    public function supports(string $path): bool
    {
        return $this->mimeType($path) !== null;
    }

    public function extract(string $path): string
    {
        $key = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if (!isset($this->formats[$key])) {
            throw new \RuntimeException("Unsupported local source format: $path");
        }
        return $this->formats[$key]['extractor']->extract($path);
    }

    public function mimeType(string $path): ?string
    {
        $key = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        return $this->formats[$key]['mime'] ?? null;
    }
}
