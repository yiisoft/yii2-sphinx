Using the ActiveRecord
======================

This extension provides ActiveRecord solution similar ot the [[\yii\db\ActiveRecord]].
To declare an ActiveRecord class you need to extend [[\yii\sphinx\ActiveRecord]] and
implement the `indexName` method:

```php
use yii\sphinx\ActiveRecord;

class Article extends ActiveRecord
{
    /**
     * @return string the name of the index associated with this ActiveRecord class.
     */
    public static function indexName()
    {
        return 'idx_article';
    }
}
```

Transactions on real-time indexes
---------------------------------

Sphinx 3.5.1 applies attribute-only `UPDATE` statements immediately, even inside a transaction.
Yii Sphinx rejects these statements in a Yii transaction with `NotSupportedException`.
Use a complete `REPLACE` when rollback is required. Active Record uses `REPLACE` when a full-text field changes.
For attribute-only updates, leave `OP_UPDATE` out of `transactions()` and run the update outside an explicit transaction.

A transactional `DELETE` reports zero affected rows until commit. Active Record rejects deletes with
optimistic locking inside a transaction because it cannot distinguish a stale version from a pending delete.
Run version-checked deletes outside a transaction and omit `OP_DELETE` from the model's transaction settings.
