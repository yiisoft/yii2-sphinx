<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\sphinx;

use yii\base\ModelEvent;
use yii\db\StaleObjectException;
use yiiunit\extensions\sphinx\data\ar\RtIndex;

class VersionedDocument extends RtIndex
{
    public function transactions()
    {
        return [self::SCENARIO_DEFAULT => self::OP_INSERT];
    }

    public function optimisticLock()
    {
        return 'type_id';
    }

    public function rules()
    {
        return [['title', 'required']];
    }
}

class TransactionalDocument extends RtIndex
{
    public function transactions()
    {
        return [self::SCENARIO_DEFAULT => self::OP_ALL];
    }
}

class TransactionalRecordTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        RtIndex::$db = $this->getConnection();
        $this->truncateIndex(RtIndex::indexName());
    }

    protected function tearDown(): void
    {
        $this->truncateIndex(RtIndex::indexName());
        parent::tearDown();
    }

    private function document(): VersionedDocument
    {
        return new VersionedDocument(['id' => 17, 'title' => 'Original', 'type_id' => 1, 'category' => [1]]);
    }

    public function testCommitAndVersionConflict(): void
    {
        $record = $this->document();
        $this->assertFalse($record->equals($this->document()));
        $this->assertTrue($record->insert());
        $copy = VersionedDocument::findOne(17);
        $this->assertInstanceOf(VersionedDocument::class, $copy);
        $this->assertTrue($record->equals($copy));
        $this->assertSame(0, $record->update());
        $record->category = [2];
        $this->assertSame(1, $record->update());
        $this->assertEquals(2, $record->type_id);
        $copy->category = [3];
        try {
            $copy->update();
            $this->fail('A stale update must fail.');
        } catch (StaleObjectException) {
            $this->assertNull(RtIndex::$db->getTransaction());
        }
        try {
            $copy->delete();
            $this->fail('A stale delete must fail.');
        } catch (StaleObjectException) {
            $this->assertNull(RtIndex::$db->getTransaction());
        }
        $saved = VersionedDocument::findOne(17);
        $this->assertInstanceOf(VersionedDocument::class, $saved);
        $this->assertEquals([2], $saved->category);
        $this->assertSame(1, $record->delete());
        $this->assertNull(RtIndex::findOne(17));
    }

    public function testAttributeUpdateRejectedBeforeWrite(): void
    {
        $record = new TransactionalDocument(['id' => 17, 'title' => 'Original', 'type_id' => 1]);
        $this->assertTrue($record->insert());
        $record->type_id = 2;
        try {
            $record->update();
            $this->fail('UPDATE cannot be rolled back.');
        } catch (\yii\base\NotSupportedException $e) {
            $this->assertStringContainsString('UPDATE', $e->getMessage());
        }
        $this->assertNull(RtIndex::$db->getTransaction());
        $this->assertEquals(1, RtIndex::findOne(17)?->type_id);
    }

    public function testTransactionalReplacement(): void
    {
        $record = new TransactionalDocument(['id' => 17, 'title' => 'Original']);
        $this->assertTrue($record->insert());
        $record->title = 'Committed';
        $this->assertGreaterThan(0, $record->update());
        $record->on(RtIndex::EVENT_AFTER_UPDATE, static function (): void {
            throw new \RuntimeException('Replacement failed');
        });
        $record->title = 'Rolled back';
        try {
            $record->update();
            $this->fail('The exception should propagate.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Replacement failed', $e->getMessage());
        }
        $this->assertSame('Committed', RtIndex::findOne(17)?->title);
    }

    public function testLockedDeleteInOuterTransactionDoesNotQueueWrite(): void
    {
        $record = $this->document();
        $this->assertTrue($record->insert());
        $transaction = RtIndex::$db->beginTransaction();
        try {
            $record->delete();
            $this->fail('The version cannot be checked until commit.');
        } catch (\yii\base\NotSupportedException $e) {
            $this->assertStringContainsString('DELETE', $e->getMessage());
        } finally {
            $transaction->commit();
        }
        $this->assertNotNull(RtIndex::findOne(17));
    }

    public function testValidationPreventsWrites(): void
    {
        $record = $this->document();
        $record->title = '';
        $this->assertFalse($record->insert());
        $query = RtIndex::find()->where(['id' => 17]);
        $this->assertFalse($query->exists());
        $record->title = 'Original';
        $this->assertTrue($record->insert());
        $this->assertTrue($query->exists());
        $this->assertNull($query->limit);
        $this->assertFalse($query->limit(0)->exists());
        $record->title = '';
        $this->assertFalse($record->update());
        $this->assertSame('Original', RtIndex::findOne(17)?->title);
    }

    public function testCancelledWritesRollBack(): void
    {
        $record = new TransactionalDocument(['id' => 17, 'title' => 'Original']);
        $cancel = static function (ModelEvent $event): void {
            $event->isValid = false;
        };
        $record->on(RtIndex::EVENT_BEFORE_INSERT, $cancel);
        $this->assertFalse($record->insert());
        $this->assertNull(RtIndex::$db->getTransaction());
        $record->off(RtIndex::EVENT_BEFORE_INSERT, $cancel);
        $this->assertTrue($record->insert());
        $record->on(RtIndex::EVENT_BEFORE_UPDATE, $cancel);
        $record->title = 'Changed';
        $this->assertFalse($record->update());
        $this->assertNull(RtIndex::$db->getTransaction());
        $record->on(RtIndex::EVENT_BEFORE_DELETE, $cancel);
        $this->assertFalse($record->delete());
        $this->assertNull(RtIndex::$db->getTransaction());
        $this->assertSame('Original', RtIndex::findOne(17)?->title);
    }

    public function testAfterInsertExceptionRollsBackWrite(): void
    {
        $record = $this->document();
        $record->on(RtIndex::EVENT_AFTER_INSERT, static function (): void {
            throw new \RuntimeException('Indexing failed');
        });
        try {
            $record->insert();
            $this->fail('The exception should propagate.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Indexing failed', $e->getMessage());
        }
        $this->assertNull(RtIndex::$db->getTransaction());
        $this->assertNull(RtIndex::findOne(17));
    }

    public function testFailedDeleteRollsBack(): void
    {
        $record = new TransactionalDocument(['id' => 17, 'title' => 'Original']);
        $this->assertTrue($record->insert());
        $record->on(RtIndex::EVENT_AFTER_DELETE, static function (): void {
            throw new \RuntimeException('Delete failed');
        });
        try {
            $record->delete();
            $this->fail('The exception should propagate.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Delete failed', $e->getMessage());
        }
        $this->assertNull(RtIndex::$db->getTransaction());
        $this->assertNotNull(RtIndex::findOne(17));
    }

    public function testPrimaryKeyOnlyInsert(): void
    {
        $record = $this->document();
        $this->assertTrue($record->insert(false, []));
        $this->assertSame('', RtIndex::findOne(17)?->title);
    }

    public function testInsertWithoutAffectedRowsKeepsRecordNew(): void
    {
        $command = $this->createStub(\yii\sphinx\Command::class);
        $command->method('insert')->willReturnSelf();
        $command->method('execute')->willReturn(0);
        $connection = $this->createStub(\yii\sphinx\Connection::class);
        $connection->method('getIndexSchema')->willReturn($this->getConnection()->getIndexSchema(RtIndex::indexName()));
        $connection->method('createCommand')->willReturn($command);
        RtIndex::$db = $connection;
        try {
            $record = new RtIndex(['id' => 17]);
            $record->on(RtIndex::EVENT_AFTER_INSERT, function (): void {
                $this->fail('A failed insert must not trigger afterInsert.');
            });
            $this->assertFalse($record->insert(false));
            $this->assertTrue($record->isNewRecord);
        } finally {
            RtIndex::$db = $this->getConnection();
        }
    }

    public function testNestedPdoTransactionDoesNotLoseOuterWrite(): void
    {
        $db = $this->getConnection();
        $pdo = $db->getMasterPdo();
        $this->assertInstanceOf(\yii\sphinx\Pdo::class, $pdo);
        $transaction = $db->beginTransaction();
        try {
            $db->createCommand()->insert(RtIndex::indexName(), ['id' => 17])->execute();
            $pdo->beginTransaction();
            $this->fail('Nested BEGIN should be rejected.');
        } catch (\PDOException $e) {
            $this->assertTrue($pdo->inTransaction());
        } finally {
            $transaction->rollBack();
        }
        $this->assertFalse($pdo->inTransaction());
        $this->assertNull(RtIndex::findOne(17));
        $this->expectException(\PDOException::class);
        $pdo->commit();
    }
}
