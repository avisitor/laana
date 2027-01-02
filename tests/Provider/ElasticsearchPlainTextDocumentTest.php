<?php

namespace Noiiolelo\Tests\Provider;

use Noiiolelo\Providers\Elasticsearch\ElasticsearchSaveManager;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../db/parsehtml.php';
require_once __DIR__ . '/../../providers/Elasticsearch/ElasticsearchSaveManager.php';

class ElasticsearchPlainTextDocumentTest extends TestCase
{
    public function testPlainTextParserKeepsLineBreaksInDocumentText(): void
    {
        $text = "First line\n\nSecond line\n";
        $sentences = ['First line', 'Second line'];

        $this->assertSame(
            $text,
            ElasticsearchSaveManager::documentTextForSentences(new \SourcesText(), $text, $sentences)
        );
    }

    public function testHtmlParserUsesSpaceJoinedSentences(): void
    {
        $text = "<p>First line</p>\n<p>Second line</p>\n";
        $sentences = ['First line', 'Second line'];

        $this->assertSame(
            'First line Second line',
            ElasticsearchSaveManager::documentTextForSentences(new \TextParse(), $text, $sentences)
        );
    }
}
