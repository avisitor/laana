<?php

namespace Noiiolelo\Tests\Source;

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../db/parsehtml.php';

/**
 * Static plain-text sources discovered from the sources/ directory.
 */
class StaticTextSourcesTest extends TestCase
{
    private string $tmpDir;

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir() . '/noiiolelo_sources_test_' . uniqid('', true);
        mkdir($this->tmpDir);
    }

    protected function tearDown(): void
    {
        if (!is_dir($this->tmpDir)) {
            return;
        }
        foreach (scandir($this->tmpDir) as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $this->tmpDir . '/' . $entry;
            if (is_dir($path)) {
                rmdir($path);
            } else {
                unlink($path);
            }
        }
        rmdir($this->tmpDir);
    }

    public function testDocumentListDiscoversTxtFilesAndIgnoresOtherEntries(): void
    {
        $pukePath = $this->tmpDir . '/Puke Hainakolo.txt';
        $anotherPath = $this->tmpDir . '/Another Book.TXT';
        file_put_contents($pukePath, "Puke text\n");
        file_put_contents($anotherPath, "Another text\n");
        file_put_contents($this->tmpDir . '/notes.md', "Not a source\n");
        file_put_contents($this->tmpDir . '/.hidden.txt', "Hidden\n");
        mkdir($this->tmpDir . '/nested.txt');

        $parser = new \SourcesText(['sourcesDir' => $this->tmpDir]);
        $docs = $parser->getDocumentList();

        $this->assertCount(2, $docs);
        $this->assertSame('Another Book', $docs[0]['sourcename']);
        $this->assertSame('Puke Hainakolo', $docs[1]['sourcename']);

        foreach ($docs as $doc) {
            $this->assertSame('local', $doc['groupname']);
            $this->assertSame($doc['sourcename'], $doc['title']);
            $this->assertSame($doc['link'], $doc['url']);
            $this->assertFileExists($doc['link']);
            $this->assertArrayHasKey('authors', $doc);
        }
        $this->assertSame(realpath($pukePath), $docs[1]['link']);
        $this->assertSame(realpath($anotherPath), $docs[0]['link']);
    }

    public function testSourcesDirCanBeConfiguredViaEnv(): void
    {
        $path = $this->tmpDir . '/Env Book.txt';
        file_put_contents($path, "Text\n");

        $hadEnv = array_key_exists('SOURCES_DIR', $_ENV);
        $oldEnv = $_ENV['SOURCES_DIR'] ?? null;
        $oldGetenv = getenv('SOURCES_DIR');
        $_ENV['SOURCES_DIR'] = $this->tmpDir;
        putenv('SOURCES_DIR=' . $this->tmpDir);

        try {
            $parser = new \SourcesText();
            $docs = $parser->getDocumentList();

            $this->assertCount(1, $docs);
            $this->assertSame('Env Book', $docs[0]['sourcename']);
            $this->assertSame(realpath($path), $docs[0]['link']);
        } finally {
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
        }
    }

    public function testCleanTextStripsBomAndNormalizesCrlf(): void
    {
        $parser = new \SourcesText();
        $input = "\xEF\xBB\xBFLine one\r\nLine two\rLine three\n";

        $this->assertSame("Line one\nLine two\nLine three\n", $parser->cleanText($input));
    }

    public function testCleanTextReplacesSicAnnotationsWithCorrections(): void
    {
        $parser = new \SourcesText();
        $input = 'I ko makoa (sic makou) panee; E (sic e) hana. '
            . 'He aha ka “palao (sic palaoa) lawalu?”';

        $this->assertSame(
            'I ko makou panee; e hana. He aha ka “palaoa lawalu?”',
            $parser->cleanText($input)
        );
    }

    public function testCleanTextPreservesLeadingPunctuationAndNestedParentheses(): void
    {
        $parser = new \SourcesText();

        $this->assertSame(
            'keia (Kaholoholokai), ua hele',
            $parser->cleanText('keia (Kaholohelokai (sic Kaholoholokai)), ua hele')
        );
        $this->assertSame(
            'a Heke (w), i hele',
            $parser->cleanText('a Heke w (sic (w)), i hele')
        );
    }

    public function testCleanTextKeepsOriginalWordWhenCorrectionIsUncertain(): void
    {
        $parser = new \SourcesText();

        $this->assertSame(
            '“Owai ko olua inoa” i ninau mai ai',
            $parser->cleanText('“Owai ko olua inoa (sic ?)” i ninau mai ai')
        );
        $this->assertSame(
            'i ka hula. A hea kaua',
            $parser->cleanText('i ka hula. (sic ?) A hea kaua')
        );
    }

    public function testGetContentsReadsAndCleansStaticFile(): void
    {
        $path = $this->tmpDir . '/sample.txt';
        file_put_contents($path, "\xEF\xBB\xBFI ko makoa (sic makou) panee\r\nLine two\r\n");

        $parser = new \SourcesText();

        $this->assertSame("I ko makou panee\nLine two\n", $parser->getContents($path));
    }

    public function testGetContentsThrowsForMissingFile(): void
    {
        $parser = new \SourcesText();

        $this->expectException(\RuntimeException::class);
        $parser->getContents($this->tmpDir . '/missing.txt');
    }

    public function testInitializeUsesFilenameAsTitleAndSourcename(): void
    {
        $path = $this->tmpDir . '/Puke Hainakolo.txt';
        file_put_contents($path, "Text\n");

        $parser = new \SourcesText();
        $parser->initialize($path);

        $this->assertSame('Puke Hainakolo', $parser->metadata['title']);
        $this->assertSame('Puke Hainakolo', $parser->metadata['sourcename']);
    }

    public function testParserIsRegisteredInParserMap(): void
    {
        require_once __DIR__ . '/../../scripts/parsers.php';

        $this->assertArrayHasKey('local', $GLOBALS['parsermap']);
        $this->assertArrayHasKey('sources', $GLOBALS['parsermap']);
        $this->assertArrayHasKey('localtext', $GLOBALS['parsermap']);
        $this->assertInstanceOf(\SourcesText::class, $GLOBALS['parsermap']['local']);
        $this->assertInstanceOf(\SourcesText::class, $GLOBALS['parsermap']['sources']);
        $this->assertInstanceOf(\SourcesText::class, $GLOBALS['parsermap']['localtext']);
        $this->assertSame('local', $GLOBALS['parsermap']['local']->groupname);
        $this->assertSame('local', $GLOBALS['parsermap']['sources']->groupname);
        $this->assertSame('local', $GLOBALS['parsermap']['localtext']->groupname);
    }

    public function testDocumentListDiscoversTxtAndPdfAndIgnoresOtherEntries(): void
    {
        $samplePdf = __DIR__ . '/../fixtures/localtext-sample.pdf';
        file_put_contents($this->tmpDir . '/A.txt', "Text\n");
        copy($samplePdf, $this->tmpDir . '/B.PDF');
        file_put_contents($this->tmpDir . '/notes.md', "Not a source\n");
        file_put_contents($this->tmpDir . '/.hidden.txt', "Hidden\n");
        mkdir($this->tmpDir . '/folder.txt');

        $parser = new \SourcesText(['sourcesDir' => $this->tmpDir]);
        $docs = $parser->getDocumentList();

        $this->assertCount(2, $docs);
        $this->assertSame('A', $docs[0]['sourcename']);
        $this->assertSame('B', $docs[1]['sourcename']);
        $this->assertSame('local', $docs[0]['groupname']);
        $this->assertSame(realpath($this->tmpDir . '/A.txt'), $docs[0]['link']);
        $this->assertSame(realpath($this->tmpDir . '/B.PDF'), $docs[1]['link']);
    }

    public function testGetContentsExtractsTextFromPdf(): void
    {
        $path = $this->tmpDir . '/Puke Hainakolo.pdf';
        copy(__DIR__ . '/../fixtures/localtext-sample.pdf', $path);

        $parser = new \SourcesText();
        $this->assertSame(
            'He aha ka inoa o keia puke',
            trim($parser->getContents($path))
        );
    }

    public function testCleanTextNormalizesFormFeedsAndAppliesSicCorrections(): void
    {
        $parser = new \SourcesText();

        $this->assertSame(
            "A line\nI ko makou panee\n",
            $parser->cleanText("A (sic ?) line\fI ko makoa (sic makou) panee\r\n")
        );
    }

    public function testDocumentListFailsLoudlyOnSameStemDifferentExtensions(): void
    {
        file_put_contents($this->tmpDir . '/Puke Hainakolo.txt', "Text\n");
        copy(__DIR__ . '/../fixtures/localtext-sample.pdf', $this->tmpDir . '/Puke Hainakolo.pdf');

        $parser = new \SourcesText(['sourcesDir' => $this->tmpDir]);
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Puke Hainakolo');
        $parser->getDocumentList();
    }

    public function testExtractSentencesSkipsTocEntriesAndTrimsAtHeadings(): void
    {
        $text = "Ka Moolelo Walohia\n"
            . "ʻŌlelo Hoʻākāka na Hooulumahiehie .......... 1\n"
            . "Pākuʻina 1: He Moʻokūʻauhau .......... 462\n"
            . "Papa Kuhikuhi\n"
            . "\n"
            . "                          ʻŌlelo Hoʻākāka na Hooulumahiehie\n"
            . "I ko makou panee ana aku imua o ka poe heluhelu.\n"
            . "Pākuʻina 1: He Moʻokūʻauhau\n"
            . "Wahi a kā Hooulumahiehie haʻi ʻana i kēia moʻolelo.\n";

        $parser = new \SourcesText();
        $joined = implode("\n", $parser->extractSentencesFromHTML($text));

        $this->assertStringContainsString('I ko makou panee ana aku imua o ka poe heluhelu.', $joined);
        $this->assertStringNotContainsString('Ka Moolelo Walohia', $joined);
        $this->assertStringNotContainsString('..........', $joined);
        $this->assertStringNotContainsString('Papa Kuhikuhi', $joined);
        $this->assertStringNotContainsString('ʻŌlelo Hoʻākāka na Hooulumahiehie', $joined);
        $this->assertStringNotContainsString('Pākuʻina 1: He Moʻokūʻauhau', $joined);
        $this->assertStringNotContainsString('Wahi a kā Hooulumahiehie', $joined);
    }

    public function testExtractSentencesPassesThroughWhenMarkersAbsent(): void
    {
        $parser = new \SourcesText();
        $joined = implode("\n", $parser->extractSentencesFromHTML(
            "Ka Naʻi Aupuni, Buke III, Helu 1, 1 Ianuari 1907\n\nAloha oukou a nui loa."
        ));

        $this->assertStringContainsString('Ka Naʻi Aupuni, Buke III, Helu 1, 1 Ianuari 1907', $joined);
        $this->assertStringContainsString('Aloha oukou a nui loa.', $joined);
    }

    public function testExtractSentencesKeepsTextWhenEndMarkerPrecedesStart(): void
    {
        $parser = new \SourcesText();
        $joined = implode("\n", $parser->extractSentencesFromHTML(
            "Pākuʻina 1: He Moʻokūʻauhau\nI ko makou panee ana aku imua o ka poe heluhelu.\nʻŌlelo Hoʻākāka na Hooulumahiehie\n"
        ));

        $this->assertStringContainsString('I ko makou panee ana aku imua o ka poe heluhelu.', $joined);
    }

    public function testContainsEndMarkerUsesWholeLineMatch(): void
    {
        $parser = new \SourcesText();

        $this->assertFalse($parser->containsEndMarker('He palapala no Pākuʻina 1: He Moʻokūʻauhau ma ka aoao 462.'));
        $this->assertTrue($parser->containsEndMarker('   Pākuʻina 1: He Moʻokūʻauhau   '));
    }

    public function testGetContentsDoesNotTrimStoredText(): void
    {
        $path = $this->tmpDir . '/full-document.txt';
        file_put_contents($path,
            "Preamble\nʻŌlelo Hoʻākāka na Hooulumahiehie\nBody line.\nPākuʻina 1: He Moʻokūʻauhau\nAppendix line.\n"
        );

        $parser = new \SourcesText();
        $contents = $parser->getContents($path);

        $this->assertStringContainsString('Preamble', $contents);
        $this->assertStringContainsString('ʻŌlelo Hoʻākāka na Hooulumahiehie', $contents);
        $this->assertStringContainsString('Body line.', $contents);
        $this->assertStringContainsString('Pākuʻina 1: He Moʻokūʻauhau', $contents);
        $this->assertStringContainsString('Appendix line.', $contents);
    }

    public function testTrimByMarkersKeepsBodyWhenEndMarkerMissing(): void
    {
        $parser = new \SourcesText();
        $joined = implode("\n", $parser->extractSentencesFromHTML(
            "Preamble line\nʻŌlelo Hoʻākāka na Hooulumahiehie\nBody sentence here.\n"
        ));

        $this->assertStringNotContainsString('Preamble line', $joined);
        $this->assertStringContainsString('Body sentence here.', $joined);
    }

    public function testTrimByMarkersLogsSourceAndMissingMarker(): void
    {
        $parser = new class extends \SourcesText {
            public array $logs = [];
            public function log($obj, $prefix = "") {
                $this->logs[] = (string)$obj;
            }
        };
        $parser->initialize('/tmp/My Book.pdf');
        $trimmed = $parser->trimByMarkers(
            "Preamble\nʻŌlelo Hoʻākāka na Hooulumahiehie\nBody sentence here.\n"
        );

        $funcName = (new \ReflectionProperty(\HtmlParse::class, 'funcName'))->getValue($parser);
        $this->assertSame('trimByMarkers', $funcName);
        $this->assertStringNotContainsString('Preamble', $trimmed);
        $this->assertStringContainsString('Body sentence here.', $trimmed);
        $logText = implode("\n", $parser->logs);
        $this->assertStringContainsString('My Book', $logText);
        $this->assertStringContainsString('Pākuʻina 1: He Moʻokūʻauhau', $logText);
    }

    public function testDocumentListUsesKnownPublicationDate(): void
    {
        file_put_contents($this->tmpDir . '/Puke Hainakolo.txt', "Text\n");
        file_put_contents($this->tmpDir . '/Other Book.txt', "Text\n");

        $docs = (new \SourcesText(['sourcesDir' => $this->tmpDir]))->getDocumentList();
        $byName = array_column($docs, null, 'sourcename');

        $this->assertSame('1907-01-01', $byName['Puke Hainakolo']['date']);
        $this->assertSame('', $byName['Other Book']['date']);
    }

    public function testInitializeUsesKnownPublicationDate(): void
    {
        $parser = new \SourcesText();
        $parser->initialize('/tmp/Puke Hainakolo.pdf');
        $this->assertSame('1907-01-01', $parser->metadata['date']);

        $parser->initialize('/tmp/Other Book.pdf');
        $this->assertSame('1970-01-01', $parser->metadata['date']);
    }

    public function testTrimByMarkersLogsInvalidUtf8(): void
    {
        $parser = new class extends \SourcesText {
            public array $logs = [];
            public function log($obj, $prefix = "") {
                $this->logs[] = (string)$obj;
            }
        };
        $parser->initialize('/tmp/Invalid UTF8.pdf');
        $invalid = "Preamble\n\xFF\nBody\n";

        $this->assertSame($invalid, $parser->trimByMarkers($invalid));
        $logText = implode("\n", $parser->logs);
        $this->assertStringContainsString('Invalid UTF-8', $logText);
        $this->assertStringContainsString('Invalid UTF8', $logText);
    }
}
