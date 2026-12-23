<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\sphinx\data\ar;

/**
 * Test Sphinx ActiveRecord class
 */
class ActiveRecord extends \yii\sphinx\ActiveRecord
{
    public static \yii\sphinx\Connection $db;

    #[\Override]
    public static function getDb()
    {
        return self::$db;
    }
}
