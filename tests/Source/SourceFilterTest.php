<?php

namespace Noiiolelo\Tests\Source;

use Noiiolelo\SourceFilter;
use PHPUnit\Framework\TestCase;

class SourceFilterTest extends TestCase
{
    public function testArrayFilterIgnored(): void
    {
        $this->assertSame('', SourceFilter::fromRequest(['filter' => ['a', 'b']]));
    }

    public function testSpecialCharactersPreserved(): void
    {
        $this->assertSame(
            'Puke "Hainakolo" <script> & \'x\'',
            SourceFilter::fromRequest(['filter' => '  Puke "Hainakolo" <script> & \'x\'  '])
        );
    }

    public function testUnicodeFilterPreserved(): void
    {
        $this->assertSame('ʻŌlelo Hoʻākāka', SourceFilter::fromRequest(['filter' => 'ʻŌlelo Hoʻākāka']));
    }

    public function testMissingAndWhitespaceFilterReturnEmpty(): void
    {
        $this->assertSame('', SourceFilter::fromRequest([]));
        $this->assertSame('', SourceFilter::fromRequest(['filter' => '']));
        $this->assertSame('', SourceFilter::fromRequest(['filter' => " \t\n "]));
    }

    public function testFilterIsIndependentOfSearchAndGroup(): void
    {
        $this->assertSame('', SourceFilter::fromRequest(['search' => 'hawaii', 'group' => 'localtext']));
        $this->assertSame('Puke', SourceFilter::fromRequest(['filter' => 'Puke', 'search' => 'hawaii']));
    }
}
