<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\sphinx\data\ar;

/**
 * @property int $id
 * @property int $author_id
 * @property int[] $tag
 * @property-read ArticleDb $source
 * @property-read ArticleDb $sourceCompositeLink
 * @property-read TagDb[] $tags
 * @property-read string $snippetSource Snippet source string.
 */
class ArticleIndex extends ActiveRecord
{
    public int|string|null $custom_column = null;

    /**
     * {@inheritdoc}
     */
    #[\Override]
    public static function indexName()
    {
        return 'yii2_test_article_index';
    }

    public function getSource(): \yii\db\ActiveQueryInterface
    {
        return $this->hasOne(ArticleDb::class, ['id' => 'id']);
    }

    public function getSourceCompositeLink(): \yii\db\ActiveQueryInterface
    {
        return $this->hasOne(ArticleDb::class, ['id' => 'id', 'author_id' => 'author_id']);
    }

    public function getTags(): \yii\db\ActiveQueryInterface
    {
        return $this->hasMany(TagDb::class, ['id' => 'tag']);
    }

    /**
     * {@inheritdoc}
     */
    #[\Override]
    public function getSnippetSource()
    {
        return $this->source->content;
    }

    /**
     * @return ArticleIndexQuery
     */
    #[\Override]
    public static function find()
    {
        return new ArticleIndexQuery(get_called_class());
    }
}
