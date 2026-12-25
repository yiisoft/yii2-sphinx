<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yii\sphinx;

use yii\base\InvalidCallException;
use yii\base\InvalidConfigException;

/**
 * ActiveDataProvider is an enhanced version of [[\yii\data\ActiveDataProvider]] specific to the Sphinx.
 * It allows to fetch not only rows and total rows count, but also a meta information and facet results.
 *
 * The following is an example of using ActiveDataProvider to provide facet results:
 *
 * ```php
 * $provider = new ActiveDataProvider([
 *     'query' => Post::find()->facets(['author_id', 'category_id']),
 *     'pagination' => [
 *         'pageSize' => 20,
 *     ],
 * ]);
 *
 * // get the posts in the current page
 * $posts = $provider->getModels();
 *
 * // get all facets
 * $facets = $provider->getFacets();
 *
 * // get particular facet
 * $authorFacet = $provider->getFacet('author_id');
 * ```
 *
 * In case [[Query::showMeta]] is set ActiveDataProvider will fetch total count value from the query meta information,
 * avoiding extra counting query:
 *
 * ```php
 * $provider = new ActiveDataProvider([
 *     'query' => Post::find()->showMeta(true),
 *     'pagination' => [
 *         'pageSize' => 20,
 *     ],
 * ]);
 *
 * $totalCount = $provider->getTotalCount(); // fetched from meta information
 * ```
 *
 * Note: when using 'meta' information results total count will be fetched after pagination limit applying,
 * which eliminates ability to verify if requested page number actually exist. Data provider disables `yii\data\Pagination::validatePage`
 * automatically in this case.
 *
 * Note: because pagination offset and limit may exceed Sphinx 'max_matches' bounds, data provider will set 'max_matches'
 * option automatically based on those values. However, if [[Query::showMeta]] is set, such adjustment is not performed
 * as it will break total count calculation, so you'll have to deal with 'max_matches' bounds on your own.
 *
 * @property array<mixed> $facets Query facet results.
 * @property array<mixed> $meta Search query meta info.
 *
 * @author Paul Klimov <klimov.paul@gmail.com>
 * @since 2.0.4
 */
class ActiveDataProvider extends \yii\data\ActiveDataProvider
{
    /**
     * @var array<mixed>|null search query meta info in format: name => value.
     */
    private ?array $_meta = null;
    /**
     * @var array<mixed>|null query facet results.
     */
    private ?array $_facets = null;


    /**
     * @param array<mixed> $facets query facet results.
     */
    public function setFacets($facets): void
    {
        $this->_facets = $facets;
    }

    /**
     * @return array<mixed> query facet results.
     */
    public function getFacets()
    {
        if (!is_array($this->_facets)) {
            $this->prepare();
        }
        return $this->_facets ?? [];
    }

    /**
     * @param array<mixed> $meta search query meta info
     */
    public function setMeta($meta): void
    {
        $this->_meta = $meta;
    }

    /**
     * @return array<mixed> search query meta info
     */
    public function getMeta()
    {
        if (!is_array($this->_meta)) {
            $this->prepare();
        }
        return $this->_meta ?? [];
    }

    /**
     * Returns results of the specified facet.
     * @param string $name facet name
     * @throws InvalidCallException if requested facet does not present in results.
     * @return array<mixed> facet results.
     */
    public function getFacet($name)
    {
        $facets = $this->getFacets();
        if (!isset($facets[$name])) {
            throw new InvalidCallException("Facet '{$name}' does not present.");
        }
        return $facets[$name];
    }

    /**
     * {@inheritdoc}
     * @return array<mixed>
     */
    #[\Override]
    protected function prepareModels()
    {
        if (!$this->query instanceof Query) {
            throw new InvalidConfigException('The "query" property must be an instance "' . Query::class . '" or its subclasses.');
        }
        $query = clone $this->query;
        if (($pagination = $this->getPagination()) !== false) {
            if (empty($query->showMeta)) {
                $pagination->totalCount = $this->getTotalCount();
                $limit = $pagination->getLimit();
                $offset = $pagination->getOffset();
                // pagination may exceed 'max_matches' boundary producing query error
                if (!isset($query->options['max_matches'])) {
                    $query->options['max_matches'] = $offset + $limit;
                }
                $query->limit($limit)->offset($offset);
            } else {
                // pagination fails to validate page number, if total count is unknown at this stage
                $pagination->validatePage = false;
                $query->limit($pagination->getLimit())->offset($pagination->getOffset());
            }
        }
        if (($sort = $this->getSort()) instanceof \yii\data\Sort) {
            $query->addOrderBy($sort->getOrders());
        }

        $results = $query->search($this->getSphinxConnection());
        $this->setMeta($results['meta']);
        $this->setFacets($results['facets']);

        if ($pagination !== false) {
            $pagination->totalCount = $this->getTotalCount();
        }

        return $results['hits'];
    }

    /**
     * {@inheritdoc}
     */
    #[\Override]
    protected function prepareTotalCount()
    {
        if (!$this->query instanceof Query) {
            throw new InvalidConfigException('The "query" property must be an instance "' . Query::class . '" or its subclasses.');
        }

        if (!empty($this->query->showMeta) && empty($this->query->having)) {
            $meta = $this->getMeta();

            // Manticore may stop counting once it has enough hits for the page.
            $total = $meta['total_found'] ?? $meta['total'] ?? null;
            if ($total !== null && ($meta['total_relation'] ?? 'eq') === 'eq') {
                return (int) $total;
            }
        }

        $query = clone $this->query;
        return (int) $query->limit(-1)->offset(-1)->orderBy([])->facets([])->showMeta(false)->count('*', $this->getSphinxConnection());
    }

    private function getSphinxConnection(): ?Connection
    {
        return $this->db === null ? null : \yii\di\Instance::ensure($this->db, Connection::class);
    }
}
