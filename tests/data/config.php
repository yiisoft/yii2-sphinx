<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

/**
 * This is the configuration file for the Yii2 unit tests.
 * You can override configuration values by creating a `config.local.php` file
 * and manipulate the `$config` variable.
 */

$config = [
    'sphinx' => [
        'dsn' => 'mysql:host=' . (getenv('SEARCH_ENGINE') ?: 'sphinx') . ';port=19306;',
        'username' => 'root',
        'password' => 'root',
    ],
    'db' => [
        'dsn' => 'mysql:host=mysql;dbname=yiitest',
        'username' => 'yiitest',
        'password' => 'yiitest',
        'fixture' => __DIR__ . '/source.sql',
    ],
];

if (is_file(__DIR__ . '/config.local.php')) {
    include(__DIR__ . '/config.local.php');
}

return $config;
