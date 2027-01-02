<?php

namespace Noiiolelo\Tests\Source;

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../db/parsehtml.php';

class LocalSentenceSplittingTest extends TestCase
{
    public function testSplitPlainTextSplitsBetweenClosingAndOpeningDialogueQuotes(): void
    {
        $processor = new \TextProcessor();
        $lines = $processor->splitLines(
            'Noho mai nei maua a haupu ae la no ko maua aloha ia oe; a hele mai la no maua.” “E nee mai ha olua e ai kakou.'
        );

        $this->assertCount(2, $lines);
        $this->assertSame('Noho mai nei maua a haupu ae la no ko maua aloha ia oe; a hele mai la no maua.”', $lines[0]);
        $this->assertSame('“E nee mai ha olua e ai kakou.', $lines[1]);
    }

    public function testSplitPlainTextKeepsOpeningQuoteWithFollowingSentence(): void
    {
        $processor = new \TextProcessor();
        $lines = $processor->splitLines(
            'Ua ae aku la na makua. “Heaha la auanei hoi,” wahi a ka makuahine.'
        );

        $this->assertCount(2, $lines);
        $this->assertSame('Ua ae aku la na makua.', $lines[0]);
        $this->assertSame('“Heaha la auanei hoi,” wahi a ka makuahine.', $lines[1]);
    }

    public function testSplitPlainTextDoesNotFragmentOnCommas(): void
    {
        $processor = new \TextProcessor();
        $lines = $processor->splitLines(
            'Aohe maka kanaka e ike iaia; aohe ke kiei, a aole ka halo i kona ui; koe wale no kona mau luaui.'
        );

        $this->assertSame(
            ['Aohe maka kanaka e ike iaia; aohe ke kiei, a aole ka halo i kona ui; koe wale no kona mau luaui.'],
            $lines
        );
    }

    public function testSplitLinesSeparatesSemicolonIntroducedDialogue(): void
    {
        $processor = new \TextProcessor();
        $lines = $processor->splitLines(
            'Wahi a Aniani i olelo aku ai i ua wahi kanaka nei; “aia oe a hoi mai i kakahiaka, upii kaua.'
        );

        $this->assertCount(2, $lines);
        $this->assertSame('Wahi a Aniani i olelo aku ai i ua wahi kanaka nei;', $lines[0]);
        $this->assertSame('“aia oe a hoi mai i kakahiaka, upii kaua.', $lines[1]);
    }

    public function testSplitLinesDoesNotTreatHawaiianAeAsAbbreviation(): void
    {
        $processor = new \TextProcessor();
        $lines = $processor->splitLines(
            'Pane aku la hoi kona luaui makuahine; “ʻAe. O maua keia i hele mai la e ike ia oe.'
        );

        $this->assertCount(3, $lines);
        $this->assertSame('Pane aku la hoi kona luaui makuahine;', $lines[0]);
        $this->assertSame('“ʻAe.', $lines[1]);
        $this->assertSame('O maua keia i hele mai la e ike ia oe.', $lines[2]);
    }

    public function testCleanSentenceStripsIsolatedLeadingAndTrailingDoubleQuotes(): void
    {
        $processor = new \TextProcessor();

        $this->assertSame('E nee mai ha olua e ai kakou.', $processor->cleanSentence('“E nee mai ha olua e ai kakou.'));
        $this->assertSame('Noho mai nei ... no maua.', $processor->cleanSentence('Noho mai nei ... no maua.”'));
        $this->assertSame('ʻAe.', $processor->cleanSentence('“ʻAe.'));
        $this->assertSame('He said so.', $processor->cleanSentence('"He said so."'));
    }

    public function testSourcesTextExtractSentencesStripsBoundaryQuotes(): void
    {
        $parser = new \SourcesText();
        $sentences = $parser->extractSentencesFromHTML(
            'Pane aku la hoi kona luaui makuahine; “ʻAe. O maua keia i hele mai la. '
            . 'Noho mai nei maua.” “E nee mai ha olua e ai kakou.'
        );

        $this->assertSame([
            'Pane aku la hoi kona luaui makuahine;',
            'ʻAe.',
            'O maua keia i hele mai la.',
            'Noho mai nei maua.',
            'E nee mai ha olua e ai kakou.',
        ], $sentences);
    }

    public function testSourcesTextExtractSentencesSplitsDialogueAndParagraphs(): void
    {
        $parser = new \SourcesText();
        $text = "Ua ae aku la na makua i keia leo. “Heaha la auanei hoi,” wahi a ka makuahine.\n"
            . "Noho mai nei maua a haupu ae la no ko maua aloha ia oe; a hele mai la no maua.” “E nee mai ha olua e ai kakou.\n"
            . "Eia au ke ai nei.";

        $sentences = $parser->extractSentencesFromHTML($text);

        $this->assertCount(5, $sentences);
        $this->assertStringStartsWith('Ua ae aku la na makua', $sentences[0]);
        $this->assertStringStartsWith('Heaha la auanei hoi', $sentences[1]);
        $this->assertStringEndsWith('no maua.', $sentences[2]);
        $this->assertStringStartsWith('E nee mai ha olua', $sentences[3]);
        $this->assertSame('Eia au ke ai nei.', $sentences[4]);
    }
}
