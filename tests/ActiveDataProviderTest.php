<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\sphinx;

use PHPUnit\Framework\Attributes\Depends;
use PHPUnit\Framework\Attributes\Group;
use yii\sphinx\ActiveDataProvider;
use yii\sphinx\Query;
use Yii;
use yii\web\Request;
use yiiunit\extensions\sphinx\data\ar\ActiveRecord;
use yiiunit\extensions\sphinx\data\ar\ArticleIndex;

#[Group('sphinx')]
class ActiveDataProviderTest extends TestCase
{
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        ActiveRecord::$db = $this->getConnection();
    }

    // Tests :

    public function testLowerBoundFromMetaRequiresExactCount(): void
    {
        $provider = new ActiveDataProvider([
            'query' => (new Query())->from('yii2_test_article_index')->where(['author_id' => 1])->showMeta(true),
            'db' => $this->getConnection(),
        ]);
        $provider->setMeta(['total_found' => '1', 'total_relation' => 'gte']);
        $this->assertSame(101, $provider->getTotalCount());
    }

    public function testQuery(): void
    {
        $query = new Query();
        $query->from('yii2_test_article_index');

        $provider = new ActiveDataProvider([
            'query' => $query,
            'db' => $this->getConnection(),
        ]);
        $models = $provider->getModels();
        $this->assertEquals(20, count($models));

        $provider = new ActiveDataProvider([
            'query' => $query,
            'db' => $this->getConnection(),
            'pagination' => [
                'pageSize' => 1,
            ]
        ]);
        $models = $provider->getModels();
        $this->assertEquals(1, count($models));
    }

    public function testActiveQuery(): void
    {
        $provider = new ActiveDataProvider([
            'query' => ArticleIndex::find()->orderBy('id ASC'),
        ]);
        $models = $provider->getModels();
        $this->assertEquals(20, count($models));
        $this->assertInstanceOf(ArticleIndex::class, $models[0]);
        $this->assertInstanceOf(ArticleIndex::class, $models[1]);
        $this->assertEquals([1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20], $provider->getKeys());

        $provider = new ActiveDataProvider([
            'query' => ArticleIndex::find(),
            'pagination' => [
                'pageSize' => 1,
            ]
        ]);
        $models = $provider->getModels();
        $this->assertEquals(1, count($models));
    }

    #[Depends('testQuery')]
    public function testFacetQuery(): void
    {
        $query = new Query();
        $query->from('yii2_test_article_index');
        $query->facets([
            'author_id'
        ]);

        $provider = new ActiveDataProvider([
            'query' => $query,
            'db' => $this->getConnection(),
        ]);
        $models = $provider->getModels();
        $this->assertEquals(20, count($models));
        $this->assertEquals(10, count($provider->getFacet('author_id')));
    }

    #[Depends('testQuery')]
    public function testTotalCountFromMeta(): void
    {
        $query = (new Query())
            ->from('yii2_test_article_index')
            ->showMeta(true);

        $provider = new ActiveDataProvider([
            'query' => $query,
            'db' => $this->getConnection(),
            'pagination' => [
                'pageSize' => 1,
            ]
        ]);
        $models = $provider->getModels();
        $this->assertEquals(1, count($models));
        $this->assertEquals(1002, $provider->getTotalCount());
    }

    /**
     *
     * @see https://github.com/yiisoft/yii2-sphinx/issues/11
     */
    #[Depends('testTotalCountFromMeta')]
    public function testAutoAdjustPagination(): void
    {
        $request = new Request();
        $request->setQueryParams(['page' => 2]);
        $this->assertNotNull(Yii::$app);
        Yii::$app->set('request', $request);

        $query = (new Query())
            ->from('yii2_test_article_index')
            ->orderBy(['id' => SORT_ASC])
            ->showMeta(true);

        $provider = new ActiveDataProvider([
            'query' => $query,
            'db' => $this->getConnection(),
            'pagination' => [
                'pageSize' => 1,
            ]
        ]);
        $models = $provider->getModels();
        $this->assertEquals(2, $models[0]['id']);
    }

    /**
     *
     * @see https://github.com/yiisoft/yii2-sphinx/issues/12
     */
    #[Depends('testAutoAdjustPagination')]
    public function testAutoAdjustMaxMatches(): void
    {
        $request = new Request();
        $request->setQueryParams(['page' => 99999]);
        $this->assertNotNull(Yii::$app);
        Yii::$app->set('request', $request);

        $query = (new Query())
            ->from('yii2_test_article_index')
            ->orderBy(['id' => SORT_ASC]);

        $provider = new ActiveDataProvider([
            'query' => $query,
            'db' => $this->getConnection(),
            'pagination' => [
                'pageSize' => 100,
                'validatePage' => false,
            ]
        ]);
        $models = $provider->getModels();
        $this->assertEmpty($models); // no exception
    }

    public function testMatch(): void
    {
        $query = (new Query())
            ->from('yii2_test_article_index')
            ->match('Repeated');

        $provider = new ActiveDataProvider([
            'query' => $query,
            'db' => $this->getConnection(),
        ]);

        $this->assertEquals(1002, $provider->getTotalCount());

        $query->match('Excepturi');
        $provider = new ActiveDataProvider([
            'query' => $query,
            'db' => $this->getConnection(),
        ]);

        $this->assertEquals(29, $provider->getTotalCount());
    }
}
