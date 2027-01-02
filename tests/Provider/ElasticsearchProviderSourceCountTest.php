<?php

namespace Noiiolelo\Tests\Provider;

use Noiiolelo\Providers\Elasticsearch\ElasticsearchProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../providers/Elasticsearch/ElasticsearchProvider.php';

class ElasticsearchProviderSourceCountTest extends TestCase
{
    public function testGetSourcesPopulatesSentenceCountFromSentenceIndex(): void
    {
        $fakeClient = new class {
            public function getSourceMetadataName()
            {
                return 'hawaiian_source_metadata';
            }

            public function getAllRecords($index)
            {
                return [
                    ['_source' => ['sourceid' => '64706', 'sourcename' => 'Puke Hainakolo', 'groupname' => 'localtext']],
                    ['_source' => ['sourceid' => '51472', 'sourcename' => 'Kuokoa', 'groupname' => 'nupepa']],
                ];
            }

            public function getSentenceCountsByDocId(): array
            {
                return ['64706' => 11089, '51472' => 148];
            }
        };

        $provider = (new \ReflectionClass(ElasticsearchProvider::class))->newInstanceWithoutConstructor();
        $prop = new \ReflectionProperty(ElasticsearchProvider::class, 'client');
        $prop->setValue($provider, $fakeClient);

        $sources = $provider->getSources();
        $byId = array_column($sources, null, 'sourceid');

        $this->assertSame(11089, $byId['64706']['sentencecount']);
        $this->assertSame(148, $byId['51472']['sentencecount']);
    }
}
