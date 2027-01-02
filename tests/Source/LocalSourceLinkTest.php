<?php

namespace Noiiolelo\Tests\Source;

use Noiiolelo\LocalSourceLink;
use PHPUnit\Framework\TestCase;

class LocalSourceLinkTest extends TestCase
{
    private string $tmpDir;
    private array $previousEnv = [];

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir() . '/noiiolelo_local_link_' . uniqid('', true);
        mkdir($this->tmpDir);
        file_put_contents($this->tmpDir . '/Puke Hainakolo.txt', "Line one\nLine two\n");

        $hadEnv = array_key_exists('SOURCES_DIR', $_ENV);
        $oldEnv = $_ENV['SOURCES_DIR'] ?? null;
        $oldGetenv = getenv('SOURCES_DIR');
        $_ENV['SOURCES_DIR'] = $this->tmpDir;
        putenv('SOURCES_DIR=' . $this->tmpDir);

        $this->previousEnv = [$hadEnv, $oldEnv, $oldGetenv];
    }

    protected function tearDown(): void
    {
        [$hadEnv, $oldEnv, $oldGetenv] = $this->previousEnv;
        if ($hadEnv) {
            $_ENV['SOURCES_DIR'] = $oldEnv;
        } else {
            unset($_ENV['SOURCES_DIR']);
        }
        if ($oldGetenv === false) {
            putenv('SOURCES_DIR');
        } else {
            putenv('SOURCES_DIR=' . $oldGetenv);
        }

        foreach (scandir($this->tmpDir) as $entry) {
            if ($entry !== '.' && $entry !== '..') {
                unlink($this->tmpDir . '/' . $entry);
            }
        }
        rmdir($this->tmpDir);
    }

    public function testHrefMapsLocalSourcesPathToWebEndpoint(): void
    {
        $path = realpath($this->tmpDir . '/Puke Hainakolo.txt');

        $this->assertSame(
            'ops/localtext.php?file=Puke%20Hainakolo.txt',
            LocalSourceLink::href($path)
        );
    }

    public function testHrefLeavesWebUrlsAndExternalPathsUnchanged(): void
    {
        $this->assertSame('https://example.com/a.txt', LocalSourceLink::href('https://example.com/a.txt'));
        $this->assertSame('/tmp/outside.txt', LocalSourceLink::href('/tmp/outside.txt'));
    }

    public function testResolveFileAcceptsValidFileAndRejectsTraversal(): void
    {
        $this->assertSame(
            realpath($this->tmpDir . '/Puke Hainakolo.txt'),
            LocalSourceLink::resolveFile('Puke Hainakolo.txt')
        );
        $this->assertNull(LocalSourceLink::resolveFile('../outside.txt'));
        $this->assertNull(LocalSourceLink::resolveFile('notes.md'));
        $this->assertNull(LocalSourceLink::resolveFile('missing.txt'));
    }

    public function testHrefMapsPdfAndTxtFilesToWebEndpoint(): void
    {
        file_put_contents($this->tmpDir . '/Notes.pdf', "%PDF-1.4\n");

        $this->assertSame(
            'ops/localtext.php?file=Puke%20Hainakolo.txt',
            LocalSourceLink::href(realpath($this->tmpDir . '/Puke Hainakolo.txt'))
        );
        $this->assertSame(
            'ops/localtext.php?file=Notes.pdf',
            LocalSourceLink::href(realpath($this->tmpDir . '/Notes.pdf'))
        );
    }

    public function testHrefEncodesFilenameWithSpaces(): void
    {
        $path = $this->tmpDir . '/Puke (Hainakolo) & Notes.pdf';
        file_put_contents($path, "%PDF-1.4\n");

        $this->assertSame(
            'ops/localtext.php?file=Puke%20%28Hainakolo%29%20%26%20Notes.pdf',
            LocalSourceLink::href(realpath($path))
        );
    }

    public function testResolveFileRejectsUnsupportedExtension(): void
    {
        file_put_contents($this->tmpDir . '/Notes.pdf', "%PDF-1.4\n");
        file_put_contents($this->tmpDir . '/notes.md', "notes\n");

        $this->assertNull(LocalSourceLink::resolveFile('notes.md'));
        $this->assertSame(
            realpath($this->tmpDir . '/Notes.pdf'),
            LocalSourceLink::resolveFile('Notes.pdf')
        );
        $this->assertNull(LocalSourceLink::resolveFile('../outside.pdf'));
    }

    public function testHiddenFilesAreNotMappedOrServed(): void
    {
        $hiddenTxt = $this->tmpDir . '/.hidden.txt';
        $hiddenPdf = $this->tmpDir . '/.hidden.pdf';
        file_put_contents($hiddenTxt, "Hidden\n");
        file_put_contents($hiddenPdf, "%PDF-1.4\n");

        $this->assertNull(LocalSourceLink::resolveFile('.hidden.txt'));
        $this->assertNull(LocalSourceLink::resolveFile('.hidden.pdf'));
        $this->assertSame(realpath($hiddenTxt), LocalSourceLink::href(realpath($hiddenTxt)));
    }
}
