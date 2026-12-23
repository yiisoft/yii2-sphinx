<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\sphinx;

use PHPUnit\Framework\Attributes\DataProvider;
use Yii;
use yii\base\InvalidCallException;
use yii\base\InvalidConfigException;
use yii\db\Expression;
use yii\sphinx\ActiveDataProvider;
use yii\sphinx\ActiveFixture;
use yii\sphinx\ActiveRecord;
use yii\sphinx\MatchExpression;
use yii\sphinx\Query;
use yiiunit\extensions\sphinx\data\ar\ActiveRecordDb;
use yiiunit\extensions\sphinx\data\ar\ArticleIndex;
use yiiunit\extensions\sphinx\data\ar\RtIndex;

class SearchIntegrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertNotNull(Yii::$app);
        Yii::$app->set('sphinx', $this->getConnection());
        ArticleIndex::$db = $this->getConnection();
    }

    public function testDefaultConnectionAndCopiedQuery(): void
    {
        $this->assertSame($this->getConnection(), ActiveRecord::getDb());
        $match = (new MatchExpression())->orFilterMatch(['or', 'dogs', ['title' => '']]);
        $query = (new Query())->from(ArticleIndex::indexName())->select(['article' => 'id'])
            ->match($match)->where(['author_id' => 2])->addOptions(['ranker' => new Expression('none')]);
        $copy = Query::create($query);
        $query->where(['author_id' => 1]);
        $this->assertEquals([['article' => 2]], $copy->all());
        $this->assertSame([], $query->all());
    }

    public function testLazyFacets(): void
    {
        $query = (new Query(['facets' => null]))->from(ArticleIndex::indexName())->addFacets(['author_id'])->addFacets(['id' => ['limit' => 2]]);
        $provider = new ActiveDataProvider(['query' => $query]);
        $this->assertCount(10, $provider->getFacet('author_id'));
        $this->assertCount(2, $provider->getFacet('id'));
        $this->expectException(InvalidCallException::class);
        $provider->getFacet('missing');
    }

    public function testLazyFilteredMeta(): void
    {
        $query = (new Query())->from(ArticleIndex::indexName())->where(['id' => [1, 2]])
            ->showMeta(new Expression(':field', [':field' => 'total']));
        $provider = new ActiveDataProvider(['query' => $query, 'pagination' => ['pageSize' => 2]]);
        $this->assertEquals(['total' => 2], $provider->getMeta());
        $this->assertSame(2, $provider->getTotalCount());
        $this->assertCount(2, $provider->getModels());
    }

    public function testGroupingAndSorting(): void
    {
        $query = (new Query())->from(ArticleIndex::indexName())->select(['author_id AS author', 'COUNT(*) AS n'])
            ->groupBy('author_id')->addWithin([new Expression('id DESC')])
            ->having(['>', 'n', 1])->orderBy([new Expression('author ASC')])->offset(1);
        $rows = $query->all();
        $this->assertNotEmpty($rows);
        $this->assertGreaterThan(1, $rows[0]['n']);
        $this->assertGreaterThan(1, $rows[0]['author']);
    }

    public function testGroupedCount(): void
    {
        $query = (new Query())->from(ArticleIndex::indexName())->select('author_id')->groupBy('author_id');
        $this->assertEquals(count($query->all()), $query->count());
    }

    public function testSnippetUsesSourceAndCachesResult(): void
    {
        ActiveRecordDb::$db = $this->getDbConnection();
        $article = ArticleIndex::findOne(2);
        $this->assertInstanceOf(ArticleIndex::class, $article);
        $snippet = $article->getSnippet('dogs', ['limit' => new Expression('100')]);
        $this->assertStringContainsString('<b>dogs</b>', $snippet);
        $this->assertSame($snippet, $article->getSnippet());
    }

    public function testMissingSnippetSource(): void
    {
        $this->expectException(\yii\base\NotSupportedException::class);
        (new RtIndex())->getSnippet('dogs');
    }

    public function testArrayCannotSupplyModelSnippet(): void
    {
        $this->expectException(InvalidCallException::class);
        ArticleIndex::find()->match('dogs')->snippetByModel()->asArray()->all();
    }

    public function testSnippetsRequireMatch(): void
    {
        $this->expectException(InvalidCallException::class);
        (new Query())->from(ArticleIndex::indexName())->limit(1)->snippetCallback(static fn () => ['dogs'])->all();
    }

    public function testFixtureWithoutDataResetsRuntimeIndex(): void
    {
        $db = $this->getConnection();
        $db->createCommand()->replace(RtIndex::indexName(), ['id' => 17, 'category' => [new Expression(':tag', [':tag' => 3]), 5]])->execute();
        $this->assertEquals([3, 5], RtIndex::findOne(17)?->category);
        $fixture = new ActiveFixture(['indexName' => RtIndex::indexName()]);
        $fixture->load();
        $this->assertNull(RtIndex::findOne(17));
        $this->assertCount(0, $fixture);
    }

    /** @return array<string,array{?string,string}> */
    public static function invalidFixtures(): array
    {
        return [
            'no source' => [null, 'must be set'],
            'unknown index' => ['unknown_index', 'does not exist'],
            'plain index' => [ArticleIndex::indexName(), 'not a runtime index'],
        ];
    }

    #[DataProvider('invalidFixtures')]
    public function testInvalidFixture(?string $name, string $message): void
    {
        $this->expectException(InvalidConfigException::class);
        $this->expectExceptionMessage($message);
        (new ActiveFixture(['indexName' => $name]))->getIndexSchema();
    }

    public function testUnknownModelIndex(): void
    {
        $this->expectException(InvalidConfigException::class);
        $this->expectExceptionMessage('active_record');
        ActiveRecord::getIndexSchema();
    }

    public function testWrongRecordConnection(): void
    {
        $this->assertNotNull(Yii::$app);
        Yii::$app->set('sphinx', new \yii\db\Connection());
        $this->expectException(InvalidConfigException::class);
        ActiveRecord::getDb();
    }

    public function testWrongQueryConnection(): void
    {
        $this->assertNotNull(Yii::$app);
        Yii::$app->set('sphinx', new \yii\db\Connection());
        $this->expectException(InvalidConfigException::class);
        (new Query())->from('articles')->all();
    }

    public function testProviderRejectsSqlModels(): void
    {
        $this->expectException(InvalidConfigException::class);
        (new ActiveDataProvider(['query' => new \yii\db\Query()]))->getModels();
    }

    public function testProviderRejectsSqlCount(): void
    {
        $this->expectException(InvalidConfigException::class);
        (new ActiveDataProvider(['query' => new \yii\db\Query()]))->getTotalCount();
    }

    /** @return array<string,array{string,array<string>}> */
    public static function joins(): array
    {
        return [
            'generic' => ['join', ['INNER JOIN', 'tags']],
            'inner' => ['innerJoin', ['tags']],
            'left' => ['leftJoin', ['tags']],
            'right' => ['rightJoin', ['tags']],
        ];
    }

    /** @param array<string> $arguments */
    #[DataProvider('joins')]
    public function testUnsupportedJoin(string $method, array $arguments): void
    {
        $this->expectException(\yii\base\NotSupportedException::class);
        $this->expectExceptionMessage($method);
        (new Query())->$method(...$arguments);
    }

    public function testConfiguredJoinIsNotSilentlyDiscarded(): void
    {
        $query = new Query(['join' => [['INNER JOIN', 'tags']]]);
        $this->expectException(\yii\base\NotSupportedException::class);
        $query->from(ArticleIndex::indexName())->all();
    }

    public function testHavingCountAndPagination(): void
    {
        $query = (new Query())->from(ArticleIndex::indexName())->select(['author_id', 'COUNT(*) AS n'])
            ->groupBy('author_id')->having(['>', 'n', 100])->limit(1)->offset(1);
        $this->assertSame(2, $query->count());
        $this->assertCount(1, $query->all());
        $provider = new ActiveDataProvider(['query' => $query->showMeta(true), 'pagination' => ['pageSize' => 1]]);
        $this->assertCount(1, $provider->getModels());
        $this->assertSame(2, $provider->getTotalCount());
        $this->assertSame(0, $query->having(['>', 'n', 101])->count());
    }

    public function testScalarAggregatePreservesPagination(): void
    {
        $query = (new Query())->from(ArticleIndex::indexName())->select('id')
            ->where(['id' => [1, 2]])->orderBy('id')->limit(1)->offset(1);
        $this->assertEquals(3, $query->sum('author_id'));
        $this->assertEquals([2], $query->column());
    }

    public function testDistinctCountRequiresUnsupportedSubquery(): void
    {
        $query = (new Query())->from(ArticleIndex::indexName())->select('author_id')->distinct();
        $this->expectException(\yii\base\NotSupportedException::class);
        $query->count();
    }

    public function testUnionCountCannotIgnoreSecondQuery(): void
    {
        $query = (new Query())->from(ArticleIndex::indexName())->select('id');
        $this->expectException(\yii\base\NotSupportedException::class);
        $query->union((new Query())->from('yii2_test_item_index')->select('id'))->count();
    }

    public function testFailedGroupedAggregateLeavesQueryReusable(): void
    {
        $query = (new Query())->from(ArticleIndex::indexName())->select('author_id')->groupBy('author_id')->limit(2);
        try {
            $query->sum('author_id');
            $this->fail('A grouped scalar aggregate should fail explicitly.');
        } catch (\yii\base\NotSupportedException $e) {
            $this->assertStringContainsString('grouped subquery', $e->getMessage());
        }
        $this->assertCount(2, $query->all());
    }
}
