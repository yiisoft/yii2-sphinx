<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yii\sphinx;

/**
 * Sphinx does not report the MySQL transaction status flag used by PDO.
 * Track transactions started through PDO and send explicit SphinxQL commands.
 * @internal
 */
final class Pdo extends \PDO
{
    private bool $active = false;

    #[\Override]
    public function beginTransaction(): bool
    {
        if ($this->active) {
            throw new \PDOException('There is already an active transaction');
        }
        return $this->active = parent::beginTransaction();
    }

    #[\Override]
    public function inTransaction(): bool
    {
        return $this->active;
    }

    #[\Override]
    public function commit(): bool
    {
        return $this->finish('COMMIT');
    }

    #[\Override]
    public function rollBack(): bool
    {
        return $this->finish('ROLLBACK');
    }

    private function finish(string $sql): bool
    {
        if (!$this->active) {
            throw new \PDOException('There is no active transaction');
        }
        $success = $this->exec($sql) !== false;
        if ($success) {
            $this->active = false;
        }
        return $success;
    }
}
