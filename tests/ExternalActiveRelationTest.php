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
use yiiunit\extensions\sphinx\data\ar\ActiveRecord;
use yiiunit\extensions\sphinx\data\ar\ActiveRecordDb;
use yiiunit\extensions\sphinx\data\ar\ArticleIndex;
use yiiunit\extensions\sphinx\data\ar\ArticleDb;
use yiiunit\extensions\sphinx\data\ar\TagDb;

#[Group('sphinx')]
class ExternalActiveRelationTest extends TestCase
{
    /**
     * {@inheritdoc}
     */
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        ActiveRecord::$db = $this->getConnection();
        ActiveRecordDb::$db = $this->getDbConnection();
    }

    // Tests :

    public function testFindLazy(): void
    {
        $article = ArticleIndex::findOne(['id' => 2]);
        $this->assertNotNull($article);

        // has one :
        $this->assertFalse($article->isRelationPopulated('source'));
        $source = $article->source;
        $this->assertTrue($article->isRelationPopulated('source'));
        $this->assertEquals(1, count($article->relatedRecords));

        // has many :
        $this->assertFalse($article->isRelationPopulated('tags'));
        $tags = $article->tags;
        $this->assertTrue($article->isRelationPopulated('tags'));
        $this->assertEquals(count($article->tag), count($tags));
        foreach ($tags as $tag) {
            $this->assertTrue(in_array($tag->id, $article->tag));
        }
    }

    public function testFindEager(): void
    {
        // has one :
        $articles = ArticleIndex::find()->with('source')->all();
        $this->assertContainsOnlyInstancesOf(ArticleIndex::class, $articles);
        $this->assertEquals(20, count($articles));
        $this->assertTrue($articles[0]->isRelationPopulated('source'));
        $this->assertTrue($articles[1]->isRelationPopulated('source'));
        $this->assertSame(ArticleDb::class, $articles[0]->source::class);
        $this->assertSame(ArticleDb::class, $articles[1]->source::class);

        // has many :
        $articles = ArticleIndex::find()->with('tags')->limit(2)->all();
        $this->assertContainsOnlyInstancesOf(ArticleIndex::class, $articles);
        $this->assertEquals(2, count($articles));
        $this->assertTrue($articles[0]->isRelationPopulated('tags'));
        $this->assertTrue($articles[1]->isRelationPopulated('tags'));
        foreach ($articles as $article) {
            $this->assertTrue($article->isRelationPopulated('tags'));
            $tags = $article->tags;
            $this->assertEquals(count($article->tag), count($tags));
            //var_dump($tags);
            $this->assertSame(TagDb::class, $tags[0]::class);
            foreach ($tags as $tag) {
                $this->assertTrue(in_array($tag->id, $article->tag));
            }
        }
    }

    #[Depends('testFindEager')]
    public function testFindWithSnippets(): void
    {
        $articles = ArticleIndex::find()
            ->match('about')
            ->with('source')
            ->snippetByModel()
            ->all();
        $this->assertEquals(2, count($articles));
    }
}
