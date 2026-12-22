<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\sphinx\data\ar;

/**
 * Test regular DB ActiveRecord class
 */
class ActiveRecordDb extends \yii\db\ActiveRecord
{
    public static \yii\db\Connection $db;

    #[\Override]
    public static function getDb()
    {
        return self::$db;
    }
}
