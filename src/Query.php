<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yii\sphinx;

use Yii;
use yii\base\InvalidCallException;
use yii\base\NotSupportedException;
use yii\db\Expression;

/**
 * Query represents a SELECT SQL statement.
 *
 * Query provides a set of methods to facilitate the specification of different clauses
 * in a SELECT statement. These methods can be chained together.
 *
 * By calling [[createCommand()]], we can get a [[Command]] instance which can be further
 * used to perform/execute the Sphinx query.
 *
 * For example,
 *
 * ```php
 * $query = new Query();
 * $query->select('id, group_id')
 *     ->from('idx_item')
 *     ->limit(10);
 * // build and execute the query
 * $command = $query->createCommand();
 * // $command->sql returns the actual SQL
 * $rows = $command->queryAll();
 * ```
 *
 * Since Sphinx does not store the original indexed text, the snippets for the rows in query result
 * should be build separately via another query. You can simplify this workflow using [[snippetCallback]].
 *
 * Warning: even if you do not set any query limit, implicit LIMIT 0,20 is present by default!
 *
 * @property-read Connection $connection Sphinx connection instance.
 * @property-write Connection|null $connection Sphinx connection instance.
 *
 * @author Paul Klimov <klimov.paul@gmail.com>
 * @since 2.0
 */
class Query extends \yii\db\Query
{
    /**
     * @var string|Expression|MatchExpression|null text, which should be searched in fulltext mode.
     * This value will be composed into MATCH operator inside the WHERE clause.
     * Note: this value will be processed by [[Connection::escapeMatchValue()]],
     * if you need to compose complex match condition use [[Expression]],
     * see [[match()]] for details.
     */
    public $match;
    /**
     * @var array<mixed>|null WITHIN GROUP ORDER BY clause. This is a Sphinx specific extension
     * that lets you control how the best row within a group will to be selected.
     * The possible value matches the [[orderBy]] one.
     */
    public $within;
    /**
     * @var array<mixed>|null per-query options in format: optionName => optionValue
     * They will compose OPTION clause. This is a Sphinx specific extension
     * that lets you control a number of per-query options.
     */
    public $options;
    /**
     * @var callable|null PHP callback, which should be used to fetch source data for the snippets.
     * Such callback will receive array of query result rows as an argument and must return the
     * array of snippet source strings in the order, which match one of incoming rows.
     * For example:
     *
     * ```php
     * $query = new Query();
     * $query->from('idx_item')
     *     ->match('pencil')
     *     ->snippetCallback(function ($rows) {
     *         $result = [];
     *         foreach ($rows as $row) {
     *             $result[] = file_get_contents('/path/to/index/files/' . $row['id'] . '.txt');
     *         }
     *         return $result;
     *     })
     *     ->all();
     * ```
     */
    public $snippetCallback;
    /**
     * @var array<mixed> query options for the call snippet.
     */
    public $snippetOptions;
    /**
     * @var array<mixed>|null facet search specifications.
     * For example:
     *
     * ```php
     * [
     *     'group_id',
     *     'brand_id' => [
     *         'order' => ['COUNT(*)' => SORT_ASC],
     *     ],
     *     'price' => [
     *         'select' => 'INTERVAL(price,200,400,600,800) AS price',
     *         'order' => ['FACET()' => SORT_ASC],
     *     ],
     *     'name_in_json' => [
     *         'select' => [new Expression('json_attr.name AS name_in_json')],
     *     ],
     * ]
     * ```
     *
     * You need to use [[search()]] method in order to fetch facet results.
     *
     * Note: if you specify custom select for the facet, ensure facet name has corresponding column inside it.
     */
    public $facets = [];
    /**
     * @var bool|string|Expression whether to automatically perform 'SHOW META' query against main one.
     * You may set this value to be string or [[Expression]] instance, in this case its value will be used
     * as 'LIKE' condition for 'SHOW META' statement.
     * You need to use [[search()]] method in order to fetch 'meta' results.
     */
    public $showMeta;
    /**
     * @var int groups limit: to return (no more than) N top matches for each group.
     * This option will take effect only if [[groupBy]] is set.
     * @since 2.0.6
     */
    public $groupLimit;

    /**
     * @var Connection|null the Sphinx connection used to generate the SQL statements.
     */
    private ?Connection $_connection = null;


    /**
     * @param QueryBuilder|\yii\db\QueryBuilder $builder
     * @return static
     */
    #[\Override]
    public function prepare($builder)
    {
        return $this;
    }

    /**
     * @param Connection|null $connection Sphinx connection instance
     * @return $this the query object itself
     */
    public function setConnection($connection)
    {
        $this->_connection = $connection;

        return $this;
    }

    /**
     * @return Connection Sphinx connection instance
     */
    public function getConnection()
    {
        if ($this->_connection === null) {
            $this->_connection = $this->defaultConnection();
        }

        return $this->_connection;
    }

    /**
     * @return Connection default connection value.
     */
    protected function defaultConnection()
    {
        $db = \Yii::$app?->get('sphinx');
        if (!$db instanceof Connection) {
            throw new \yii\base\InvalidConfigException('A Sphinx connection is required.');
        }
        return $db;
    }

    /**
     * Creates a Sphinx command that can be used to execute this query.
     * @param Connection $db the Sphinx connection used to generate the SQL statement.
     * If this parameter is not given, the `sphinx` application component will be used.
     * @return Command the created Sphinx command instance.
     */
    #[\Override]
    public function createCommand($db = null)
    {
        $this->setConnection($db);
        $db = $this->getConnection();
        list($sql, $params) = $db->getQueryBuilder()->build($this);

        return $db->createCommand($sql, $params);
    }

    /**
     * {@inheritdoc}
     * @param array<mixed> $rows
     * @return array<mixed>
     */
    #[\Override]
    public function populate($rows)
    {
        return parent::populate($this->fillUpSnippets($rows));
    }

    /**
     * {@inheritdoc}
     * @return array<mixed>|false
     */
    #[\Override]
    public function one($db = null)
    {
        $row = parent::one($db);
        if ($row !== false) {
            list($row) = $this->fillUpSnippets([$row]);
        }

        return $row;
    }

    /**
     * Sphinx does not support SELECT EXISTS. Fetch at most one matching row.
     * @param Connection|null $db
     */
    #[\Override]
    public function exists($db = null): bool
    {
        if ($this->emulateExecution || $this->limit === 0) {
            return false;
        }
        return (clone $this)->limit(1)->createCommand($db)->queryOne() !== false;
    }

    /**
     * Executes the query and returns the complete search result including e.g. hits, facets.
     * @param Connection $db the Sphinx connection used to generate the SQL statement.
     * @return array<mixed> the query results.
     */
    public function search($db = null)
    {
        if (!empty($this->emulateExecution)) {
            return [
                'hits' => [],
                'facets' => [],
                'meta' => [],
            ];
        }

        $command = $this->createCommand($db);
        $dataReader = $command->query();
        $rawRows = $dataReader->readAll();

        $facets = [];
        foreach ($this->facets ?? [] as $facetKey => $facetValue) {
            $dataReader->nextResult();
            $rawFacetResults = $dataReader->readAll();

            if (is_numeric($facetKey)) {
                $facet = [
                    'name' => $facetValue,
                    'value' => $facetValue,
                    'count' => 'count(*)',
                ];
            } else {
                $facet = array_merge(
                    [
                        'name' => $facetKey,
                        'value' => $facetKey,
                        'count' => 'count(*)',
                    ],
                    $facetValue
                );
            }

            foreach ($rawFacetResults as $rawFacetResult) {
                $rawFacetResult['value'] = isset($rawFacetResult[strtolower($facet['value'])]) ? $rawFacetResult[strtolower($facet['value'])] : null;
                $rawFacetResult['count'] = $rawFacetResult[$facet['count']];
                $facets[$facet['name']][] = $rawFacetResult;
            }
        }

        $meta = [];
        if (!empty($this->showMeta)) {
            $dataReader->nextResult();
            $rawMetaResults = $dataReader->readAll();
            foreach ($rawMetaResults as $rawMetaResult) {
                $meta[$rawMetaResult['Variable_name']] = $rawMetaResult['Value'];
            }
        }

        // rows should be populated after all data read from cursor, avoiding possible 'unbuffered query' error
        $rows = $this->populate($rawRows);

        return [
            'hits' => $rows,
            'facets' => $facets,
            'meta' => $meta,
        ];
    }

    /**
     * Sets the fulltext query text. This text will be composed into
     * MATCH operator inside the WHERE clause.
     * Note: this value will be processed by [[Connection::escapeMatchValue()]],
     * if you need to compose complex match condition use [[Expression]]:
     *
     * ```php
     * $query = new Query();
     * $query->from('my_index')
     *     ->match(new Expression(':match', ['match' => '@(content) ' . Yii::$app->sphinx->escapeMatchValue($matchValue)]))
     *     ->all();
     * ```
     *
     * @param string|Expression|MatchExpression $query fulltext query text.
     * @return $this the query object itself.
     */
    public function match($query)
    {
        $this->match = $query;
        return $this;
    }

    /**
     * {@inheritdoc}
     * @param string|array<mixed> $table
     * @param string|array<mixed> $on
     * @param array<mixed> $params
     */
    #[\Override]
    public function join($type, $table, $on = '', $params = [])
    {
        throw new NotSupportedException('"' . __METHOD__ . '" is not supported.');
    }

    /**
     * {@inheritdoc}
     * @param string|array<mixed> $table
     * @param string|array<mixed> $on
     * @param array<mixed> $params
     */
    #[\Override]
    public function innerJoin($table, $on = '', $params = [])
    {
        throw new NotSupportedException('"' . __METHOD__ . '" is not supported.');
    }

    /**
     * {@inheritdoc}
     * @param string|array<mixed> $table
     * @param string|array<mixed> $on
     * @param array<mixed> $params
     */
    #[\Override]
    public function leftJoin($table, $on = '', $params = [])
    {
        throw new NotSupportedException('"' . __METHOD__ . '" is not supported.');
    }

    /**
     * {@inheritdoc}
     * @param string|array<mixed> $table
     * @param string|array<mixed> $on
     * @param array<mixed> $params
     */
    #[\Override]
    public function rightJoin($table, $on = '', $params = [])
    {
        throw new NotSupportedException('"' . __METHOD__ . '" is not supported.');
    }

    /**
     * {@inheritdoc}
     * @since 2.0.9
     */
    #[\Override]
    public function getTablesUsedInFrom()
    {
        // feature not supported, returning a stub:
        return [];
    }

    /**
     * Sets the query options.
     * @param array<mixed> $options query options in format: optionName => optionValue
     * @return $this the query object itself
     * @see addOptions()
     */
    public function options($options)
    {
        $this->options = $options;

        return $this;
    }

    /**
     * Adds additional query options.
     * @param array<mixed> $options query options in format: optionName => optionValue
     * @return $this the query object itself
     * @see options()
     */
    public function addOptions($options)
    {
        if (is_array($this->options)) {
            $this->options = array_merge($this->options, $options);
        } else {
            $this->options = $options;
        }

        return $this;
    }

    /**
     * Sets the WITHIN GROUP ORDER BY part of the query.
     * @param string|array<mixed> $columns the columns (and the directions) to find best row within a group.
     * Columns can be specified in either a string (e.g. "id ASC, name DESC") or an array
     * (e.g. `['id' => Query::SORT_ASC, 'name' => Query::SORT_DESC]`).
     * The method will automatically quote the column names unless a column contains some parenthesis
     * (which means the column contains a DB expression).
     * @return $this the query object itself
     * @see addWithin()
     */
    public function within($columns)
    {
        $this->within = $this->normalizeOrderBy($columns);

        return $this;
    }

    /**
     * Adds additional WITHIN GROUP ORDER BY columns to the query.
     * @param string|array<mixed> $columns the columns (and the directions) to find best row within a group.
     * Columns can be specified in either a string (e.g. "id ASC, name DESC") or an array
     * (e.g. `['id' => Query::SORT_ASC, 'name' => Query::SORT_DESC]`).
     * The method will automatically quote the column names unless a column contains some parenthesis
     * (which means the column contains a DB expression).
     * @return $this the query object itself
     * @see within()
     */
    public function addWithin($columns)
    {
        $columns = $this->normalizeOrderBy($columns);
        if ($this->within === null) {
            $this->within = $columns;
        } else {
            $this->within = array_merge($this->within, $columns);
        }

        return $this;
    }

    /**
     * Sets groups limit: to return (no more than) N top matches for each group.
     * This option will take effect only if [[groupBy]] is set.
     * @param int $limit group limit.
     * @return $this the query object itself.
     * @since 2.0.6
     */
    public function groupLimit($limit)
    {
        $this->groupLimit = $limit;
        return $this;
    }

    /**
     * Sets FACET part of the query.
     * @param array<mixed> $facets facet specifications.
     * @return $this the query object itself
     */
    public function facets($facets)
    {
        $this->facets = $facets;
        return $this;
    }

    /**
     * Adds additional FACET part of the query.
     * @param array<mixed> $facets facet specifications.
     * @return $this the query object itself
     */
    public function addFacets($facets)
    {
        if (is_array($this->facets)) {
            $this->facets = array_merge($this->facets, $facets);
        } else {
            $this->facets = $facets;
        }
        return $this;
    }

    /**
     * Sets whether to automatically perform 'SHOW META' for the search query.
     * @param bool|string|Expression $showMeta whether to automatically perform 'SHOW META'
     * @return $this the query object itself
     * @see showMeta
     */
    public function showMeta($showMeta)
    {
        $this->showMeta = $showMeta;
        return $this;
    }

    /**
     * Sets the PHP callback, which should be used to retrieve the source data
     * for the snippets building.
     * @param callable $callback PHP callback, which should be used to fetch source data for the snippets.
     * @return $this the query object itself
     * @see snippetCallback
     */
    public function snippetCallback($callback)
    {
        $this->snippetCallback = $callback;

        return $this;
    }

    /**
     * Sets the call snippets query options.
     * @param array<mixed> $options call snippet options in format: option_name => option_value
     * @return $this the query object itself
     * @see snippetCallback
     */
    public function snippetOptions($options)
    {
        $this->snippetOptions = $options;

        return $this;
    }

    /**
     * Fills the query result rows with the snippets built from source determined by
     * [[snippetCallback]] result.
     * @param array<mixed> $rows raw query result rows.
     * @return array<mixed> query result rows with filled up snippets.
     */
    protected function fillUpSnippets($rows)
    {
        if ($this->snippetCallback === null || empty($rows)) {
            return $rows;
        }
        $snippetSources = call_user_func($this->snippetCallback, $rows);
        $snippets = $this->callSnippets($snippetSources);
        $snippetKey = 0;
        foreach ($rows as $key => $row) {
            $rows[$key]['snippet'] = $snippets[$snippetKey];
            $snippetKey++;
        }

        return $rows;
    }

    /**
     * Builds a snippets from provided source data.
     * @param array<mixed> $source the source data to extract a snippet from.
     * @throws InvalidCallException in case [[match]] is not specified.
     * @return array<mixed> snippets list.
     */
    protected function callSnippets(array $source)
    {
        return $this->callSnippetsInternal($source, ((array) $this->from)[0] ?? throw new \yii\base\InvalidConfigException('Missing source index.'));
    }

    /**
     * Builds a snippets from provided source data by the given index.
     * @param array<mixed> $source the source data to extract a snippet from.
     * @param string $from name of the source index.
     * @return array<mixed> snippets list.
     * @throws InvalidCallException in case [[match]] is not specified.
     */
    protected function callSnippetsInternal(array $source, $from)
    {
        $connection = $this->getConnection();
        $match = $this->match;
        if ($match === null) {
            throw new InvalidCallException('Unable to call snippets: "' . self::class . '::match" should be specified.');
        }

        return $connection->createCommand()
            ->callSnippets($from, $source, $match, $this->snippetOptions)
            ->queryColumn();
    }

    /**
     * {@inheritdoc}
     * @param Connection|null $db
     * @return int|string|false|null
     */
    #[\Override]
    protected function queryScalar($selectExpression, $db)
    {
        if (!empty($this->emulateExecution)) {
            return null;
        }

        if ($this->distinct || !empty($this->union)) {
            throw new NotSupportedException('Sphinx does not support scalar aggregates over DISTINCT or UNION queries.');
        }

        $query = clone $this;
        if (!empty($this->groupBy)) {
            if ($selectExpression !== 'COUNT(*)') {
                throw new NotSupportedException('Sphinx only supports SELECT * outside a grouped subquery.');
            }
            // total_found counts groups before HAVING. Use it as an upper bound
            // and count the filtered rows without hydrating ActiveRecord models.
            $query->limit(1)->offset(0)->facets([])->showMeta(true);
            $reader = $query->createCommand($db)->query();
            $reader->nextResult();
            $meta = array_column($reader->readAll(), 'Value', 'Variable_name');
            $reader->close();
            $groups = (int) $meta['total_found'];
            if (empty($query->having) || $groups === 0) {
                return $groups;
            }
            $query->showMeta(false)->limit($groups)->addOptions(['max_matches' => $groups]);
            $reader = $query->createCommand($db)->query();
            $count = 0;
            while ($reader->read() !== false) {
                ++$count;
            }
            $reader->close();
            return $count;
        }

        $query->select = [$selectExpression];
        $query->limit = null;
        $query->offset = null;
        return $query->createCommand($db)->queryScalar();
    }

    /**
     * Creates a new Query object and copies its property values from an existing one.
     * The properties being copies are the ones to be used by query builders.
     * @param Query $from the source query object
     * @return Query the new Query object
     */
    #[\Override]
    public static function create($from)
    {
        return new self([
            'where' => $from->where,
            'limit' => $from->limit,
            'offset' => $from->offset,
            'orderBy' => $from->orderBy,
            'indexBy' => $from->indexBy,
            'select' => $from->select,
            'selectOption' => $from->selectOption,
            'distinct' => $from->distinct,
            'from' => $from->from,
            'groupBy' => $from->groupBy,
            'join' => $from->join,
            'having' => $from->having,
            'union' => $from->union,
            'params' => $from->params,
            // Sphinx specifics :
            'groupLimit' => $from->groupLimit,
            'options' => $from->options,
            'within' => $from->within,
            'match' => $from->match,
            'snippetCallback' => $from->snippetCallback,
            'snippetOptions' => $from->snippetOptions,
        ]);
    }
}
