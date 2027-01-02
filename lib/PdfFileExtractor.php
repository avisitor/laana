<?php
namespace Noiiolelo;

class PdfFileExtractor implements LocalSourceExtractorInterface
{
    private string $binary;

    public function __construct(string $binary = 'pdftotext')
    {
        $this->binary = $binary;
    }

    public function extract(string $path): string
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new \RuntimeException("Unable to read PDF source file: $path");
        }

        $command = escapeshellarg($this->binary) . ' -layout -enc UTF-8 ' . escapeshellarg($path) . ' -';
        $process = @proc_open($command, [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ], $pipes);
        if (!is_resource($process)) {
            throw new \RuntimeException('Failed to start pdftotext; ensure poppler-utils is installed');
        }

        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $status = proc_close($process);

        if ($status === 127) {
            throw new \RuntimeException('pdftotext is required to extract PDF text; install poppler-utils');
        }
        if ($status !== 0) {
            throw new \RuntimeException("pdftotext failed for $path (exit $status): " . trim((string)$stderr));
        }
        // pdftotext emits a form-feed page break even for an empty page, and
        // PHP's default trim() character mask does not include \f.
        if (trim((string)$stdout, " \n\r\t\v\0\f") === '') {
            throw new \RuntimeException("PDF source has no extractable text (scanned PDF?): $path");
        }
        return (string)$stdout;
    }
}
