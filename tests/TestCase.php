<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\sphinx;

use yii\helpers\ArrayHelper;
use yii\sphinx\Connection;

/**
 * Base class for the Sphinx test cases.
 */
abstract class TestCase extends \PHPUnit\Framework\TestCase
{
    /** @var array<string, mixed>|null */
    public static ?array $params = null;

    /**
     * @var array<mixed> Sphinx connection configuration.
     */
    protected array $sphinxConfig = [
        'dsn' => 'mysql:host=127.0.0.1;port=9306;',
        'username' => '',
        'password' => '',
    ];
    /**
     * @var Connection Sphinx connection instance.
     */
    protected ?Connection $sphinx = null;
    /**
     * @var array<mixed> Database connection configuration.
     */
    protected array $dbConfig = [
        'dsn' => 'mysql:host=127.0.0.1;',
        'username' => '',
        'password' => '',
    ];
    /**
     * @var \yii\db\Connection database connection instance.
     */
    protected ?\yii\db\Connection $db = null;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->sphinxConfig = self::getParam('sphinx');
        $this->dbConfig = self::getParam('db');

        $this->assertTrue(extension_loaded('pdo') && extension_loaded('pdo_mysql'), 'pdo and pdo_mysql extension are required.');

        // check whether sphinx is running
        if (preg_match('/host=([\w.]+)/i', $this->sphinxConfig['dsn'], $hm) && preg_match('/port=(\d+)/i', $this->sphinxConfig['dsn'], $pm)) {
            $this->assertNotFalse(
                @stream_socket_client($hm[1] . ':' . $pm[1], $errorNumber, $errorDescription, 0.5),
                'No Sphinx searchd running at ' . $hm[1] . ':' . $pm[1] . ' : ' . $errorNumber . ' - ' . $errorDescription
            );
        }
        $this->mockApplication();
    }

    #[\Override]
    protected function tearDown(): void
    {
        $this->sphinx?->close();
        $this->db?->close();
        $this->destroyApplication();
        parent::tearDown();
    }

    /**
     * Returns a test configuration param from /data/config.php
     * @param  string $name params name
     * @param  mixed $default default value to use when param is not set.
     * @return mixed  the value of the configuration param
     */
    public static function getParam(string $name, mixed $default = null): mixed
    {
        static::$params ??= require __DIR__ . '/data/config.php';

        return static::$params[$name] ?? $default;
    }

    /**
     * Populates Yii::$app with a new application
     * The application will be destroyed on tearDown() automatically.
     * @param array<mixed> $config The application configuration, if needed
     * @param string $appClass name of the application class to create
     */
    protected function mockApplication(array $config = [], string $appClass = '\yii\console\Application'): void
    {
        new $appClass(ArrayHelper::merge([
            'id' => 'testapp',
            'basePath' => __DIR__,
            'vendorPath' => $this->getVendorPath(),
        ], $config));
    }

    protected function getVendorPath(): string
    {
        $vendor = dirname(dirname(__DIR__)) . '/vendor';
        if (!is_dir($vendor)) {
            $vendor = dirname(dirname(dirname(dirname(__DIR__))));
        }
        return $vendor;
    }

    /**
     * Destroys application in Yii::$app by setting it to null.
     */
    protected function destroyApplication(): void
    {
        \Yii::$app = null;
    }

    /**
     * @param bool $reset whether to clean up the test database
     * @param bool $open whether to open test database
     * @return \yii\sphinx\Connection
     */
    public function getConnection(bool $reset = false, bool $open = true): Connection
    {
        if (!$reset && $this->sphinx) {
            return $this->sphinx;
        }
        $db = new Connection();
        $db->dsn = $this->sphinxConfig['dsn'];
        if (isset($this->sphinxConfig['username'])) {
            $db->username = $this->sphinxConfig['username'];
            $db->password = $this->sphinxConfig['password'];
        }
        if (isset($this->sphinxConfig['attributes'])) {
            $db->attributes = $this->sphinxConfig['attributes'];
        }
        if ($open) {
            $db->open();
        }
        $this->sphinx = $db;

        return $db;
    }

    /**
     * Truncates the runtime index.
     * @param string $indexName index name.
     */
    protected function truncateIndex(string $indexName): void
    {
        if ($this->sphinx) {
            $this->sphinx->createCommand('TRUNCATE RTINDEX ' . $indexName)->execute();
        }
    }

    /**
     * @param bool $reset whether to clean up the test database
     * @param bool $open whether to open and populate test database
     * @return \yii\db\Connection
     */
    public function getDbConnection(bool $reset = true, bool $open = true): \yii\db\Connection
    {
        if (!$reset && $this->db) {
            return $this->db;
        }
        $db = new \yii\db\Connection();
        $db->dsn = $this->dbConfig['dsn'];
        if (isset($this->dbConfig['username'])) {
            $db->username = $this->dbConfig['username'];
            $db->password = $this->dbConfig['password'];
        }
        if (isset($this->dbConfig['attributes'])) {
            $db->attributes = $this->dbConfig['attributes'];
        }
        if ($open) {
            $db->open();
            if (!empty($this->dbConfig['fixture'])) {
                $fixture = file_get_contents($this->dbConfig['fixture']);
                $this->assertIsString($fixture);
                $this->assertNotNull($db->pdo);
                $lines = explode(';', $fixture);
                foreach ($lines as $line) {
                    if (trim($line) !== '') {
                        $db->pdo->exec($line);
                    }
                }
            }
        }
        $this->db = $db;

        return $db;
    }
}
