<?php

namespace Noiiolelo\Tests\Provider;

use HawaiianSearch\ElasticsearchClient;
use OpenSearch\Exception\NotFoundHttpException;
use PHPUnit\Framework\TestCase;

class OpenSearchSourceCounterTest extends TestCase
{
    public function testGetNextSourceIdBootstrapsMissingCounterFromOpenSearch404(): void
    {
        $inner = new class {
            public int $counter = 0;
            public bool $exists = false;

            public function get(array $params): array
            {
                if (!$this->exists) {
                    throw new NotFoundHttpException('{"_index":"test-source-metadata","_id":"_sourceid_counter","found":false}');
                }
                return [
                    '_source' => ['counter' => $this->counter],
                    '_seq_no' => 0,
                    '_primary_term' => 1,
                ];
            }

            public function index(array $params): array
            {
                $this->exists = true;
                $this->counter = (int)($params['body']['counter'] ?? $this->counter);
                return [];
            }

            public function search(array $params): object
            {
                return new class {
                    public function asArray(): array
                    {
                        return ['aggregations' => ['max_sourceid' => ['value' => 41]]];
                    }
                };
            }

            public function indices(): object
            {
                return new class {
                    public function refresh(array $params): array
                    {
                        return [];
                    }
                };
            }
        };

        $client = new class($inner) extends ElasticsearchClient {
            public function __construct($inner)
            {
                $this->client = $inner;
                $this->indexName = 'test';
                $this->sourceMetadataIndexName = 'test_source_metadata';
                $this->verbose = false;
                $this->quiet = true;
                $this->splitIndices = true;
            }

            public function getSourceMetadataName($indexName = null)
            {
                return 'test-source-metadata';
            }

            public function indexExists(string $indexName): bool
            {
                return true;
            }
        };

        $this->assertSame('42', $client->getNextSourceId());
        $this->assertTrue($inner->exists);
        $this->assertSame(42, $inner->counter);
    }
}
