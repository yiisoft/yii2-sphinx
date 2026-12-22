<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\sphinx\data\fixture;

use yii\sphinx\ActiveFixture;
use yiiunit\extensions\sphinx\data\ar\RtIndex;

class RtIndexFixture extends ActiveFixture
{
    public $modelClass = 'yiiunit\extensions\sphinx\data\ar\RtIndex';

    /**
     * {@inheritdoc}
     */
    #[\Override]
    public function init(): void
    {
        $this->dataFile = __DIR__ . '/../fixtures/' . RtIndex::indexName() . '.php';
        parent::init();
    }
}
