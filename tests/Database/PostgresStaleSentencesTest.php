<?php

namespace Noiiolelo\Tests\Database;

use Noiiolelo\Providers\Postgres\PostgresSourcePipeline;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../providers/Postgres/PostgresSourcePipeline.php';

class PostgresStaleSentencesTest extends TestCase
{
    private function pipelineWithSentences(array $sentenceIds): array
    {
        $pdo = new \PDO('sqlite::memory:');
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $pdo->exec('CREATE TABLE sentences (sentenceid INTEGER PRIMARY KEY, sourceid INTEGER)');
        foreach ($sentenceIds as $id) {
            $pdo->exec('INSERT INTO sentences (sentenceid, sourceid) VALUES (' . (int)$id . ', 65026)');
        }

        $pipeline = (new \ReflectionClass(PostgresSourcePipeline::class))->newInstanceWithoutConstructor();
        $prop = new \ReflectionProperty(PostgresSourcePipeline::class, 'pg');
        $prop->setValue($pipeline, $pdo);
        return [$pipeline, $pdo];
    }

    public function testDeleteStaleSentencesRemovesRowsMissingFromMySql(): void
    {
        [$pipeline, $pdo] = $this->pipelineWithSentences([101, 102, 103]);

        $this->assertSame(1, $pipeline->deleteStaleSentences(65026, [101, 102]));
        $this->assertSame([101, 102], $pdo->query('SELECT sentenceid FROM sentences ORDER BY sentenceid')->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function testDeleteStaleSentencesDoesNothingWhenSetsMatch(): void
    {
        [$pipeline, $pdo] = $this->pipelineWithSentences([101, 102]);

        $this->assertSame(0, $pipeline->deleteStaleSentences(65026, [101, 102]));
        $this->assertSame([101, 102], $pdo->query('SELECT sentenceid FROM sentences ORDER BY sentenceid')->fetchAll(\PDO::FETCH_COLUMN));
    }
}
