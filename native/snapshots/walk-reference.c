/* Optional optimized-C baseline using exactly the same Zend bridge. */
#include "bridge.h"

int lw_snapshot_walk(zval *slot, unsigned depth, struct context *ctx, int wrapped)
{
    if (depth == 0)
        return 0;
    HashTable *source = ctx->decode && wrapped ? lw_snapshot_unwrap(slot) : Z_ARRVAL_P(slot);
    if (source == NULL || source->nNumUsed > ctx->budget)
        return 0;
    ctx->budget -= source->nNumUsed;

    zval *entry;
    ZEND_HASH_FOREACH_VAL(source, entry) {
        if (Z_TYPE_P(entry) > IS_ARRAY)
            return 0;
    } ZEND_HASH_FOREACH_END();

    HashTable *copy = zend_array_dup(source);
    ZEND_HASH_FOREACH_VAL(copy, entry) {
        if (Z_TYPE_P(entry) == IS_ARRAY) {
            if (!lw_snapshot_walk(entry, depth - 1, ctx, 1)) {
                lw_snapshot_release(copy);
                return 0;
            }
        } else if (!ctx->decode && Z_TYPE_P(entry) == IS_DOUBLE && Z_DVAL_P(entry) == 0.0) {
            ZVAL_LONG(entry, 0);
        }
    } ZEND_HASH_FOREACH_END();
    lw_snapshot_replace(slot, copy, ctx, wrapped);
    return 1;
}
