<?php

namespace Noiiolelo\Tests\Source;

use Noiiolelo\LocalSourceExtractorInterface;
use Noiiolelo\LocalSourceRegistry;
use Noiiolelo\PdfFileExtractor;
use PHPUnit\Framework\TestCase;

class LocalSourceRegistryTest extends TestCase
{
    private string $tmpDir;
    private string $samplePdf;
    private string $emptyPdf;

    protected function setUp(): void
    {
        $this->samplePdf = __DIR__ . '/../fixtures/localtext-sample.pdf';
        $this->emptyPdf = __DIR__ . '/../fixtures/localtext-empty.pdf';
        $this->tmpDir = sys_get_temp_dir() . '/noiiolelo_registry_test_' . uniqid('', true);
        mkdir($this->tmpDir);
    }

    protected function tearDown(): void
    {
        foreach (scandir($this->tmpDir) as $entry) {
            if ($entry !== '.' && $entry !== '..') {
                unlink($this->tmpDir . '/' . $entry);
            }
        }
        rmdir($this->tmpDir);
    }

    public function testDefaultRegistryRegistersTxtAndPdf(): void
    {
        $registry = new LocalSourceRegistry();

        $this->assertSame(['pdf', 'txt'], $registry->extensions());
        $this->assertSame('application/pdf', $registry->mimeType('a.PDF'));
        $this->assertSame('text/plain', $registry->mimeType('a.txt'));
        $this->assertNull($registry->mimeType('notes.md'));
        $this->assertTrue($registry->supports('a.pdf'));
        $this->assertFalse($registry->supports('notes.md'));
    }

    public function testExtractDispatchesByExtension(): void
    {
        $registry = new LocalSourceRegistry();
        $txtPath = $this->tmpDir . '/sample.txt';
        file_put_contents($txtPath, "First line\n");

        $this->assertSame("First line\n", $registry->extract($txtPath));
        $this->assertStringContainsString(
            'He aha ka inoa o keia puke (sic puke)',
            $registry->extract($this->samplePdf)
        );

        $this->expectException(\RuntimeException::class);
        $registry->extract($this->tmpDir . '/notes.md');
    }

    public function testPdfExtractorHandlesSpacesAndShellMetacharactersInPath(): void
    {
        $path = $this->tmpDir . '/Puke (Hainakolo) & Notes.pdf';
        copy($this->samplePdf, $path);

        $extractor = new PdfFileExtractor();
        $this->assertStringContainsString(
            'He aha ka inoa o keia puke (sic puke)',
            $extractor->extract($path)
        );
    }

    public function testPdfExtractorFailsLoudlyOnEmptyExtraction(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('no extractable text');
        (new PdfFileExtractor())->extract($this->emptyPdf);
    }

    public function testPdfExtractorFailsLoudlyWhenBinaryMissing(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('pdftotext');
        (new PdfFileExtractor('/nonexistent/pdftotext'))->extract($this->samplePdf);
    }

    public function testPdfExtractorFailsLoudlyOnInvalidPdf(): void
    {
        $path = $this->tmpDir . '/corrupt.pdf';
        file_put_contents($path, "not a pdf at all\n");

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('pdftotext failed');
        (new PdfFileExtractor())->extract($path);
    }

    public function testTextExtractorFailsLoudlyOnMissingFile(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Unable to read source file');
        (new LocalSourceRegistry())->extract($this->tmpDir . '/missing.txt');
    }

    public function testRegisterAddsCustomFormat(): void
    {
        $registry = new LocalSourceRegistry();
        $stub = new class implements LocalSourceExtractorInterface {
            public function extract(string $path): string
            {
                return 'converted';
            }
        };
        $registry->register('md', $stub, 'text/markdown');

        $this->assertSame(['md', 'pdf', 'txt'], $registry->extensions());
        $this->assertTrue($registry->supports('notes.MD'));
        $this->assertSame('text/markdown', $registry->mimeType('notes.md'));
        $this->assertSame('converted', $registry->extract($this->tmpDir . '/notes.md'));
    }
}
