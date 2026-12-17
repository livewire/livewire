#include "bridge.h"
#include <stddef.h>
#include "abi.h"

#if PHP_VERSION_ID < 80400 || PHP_VERSION_ID >= 80500 || defined(ZTS) || !defined(__x86_64__) || !defined(__linux__)
#error "The native snapshot experiment requires Linux x86-64 and PHP 8.4 NTS"
#endif

_Static_assert(sizeof(zval) == LW_ZVAL_SIZE && sizeof(Bucket) == LW_BUCKET_SIZE, "entry ABI");
_Static_assert(offsetof(zval, u1) == LW_Z_TYPE && offsetof(zval, value) == 0, "zval ABI");
_Static_assert(offsetof(HashTable, u.v.flags) == LW_ARRAY_FLAGS &&
               offsetof(HashTable, arData) == LW_ARRAY_DATA &&
               offsetof(HashTable, nNumUsed) == LW_ARRAY_USED &&
               HASH_FLAG_PACKED == LW_ARRAY_PACKED, "array ABI");
_Static_assert(IS_UNDEF == LW_IS_UNDEF && IS_LONG == LW_IS_LONG && IS_DOUBLE == LW_IS_DOUBLE &&
               IS_STRING == LW_IS_STRING && IS_ARRAY == LW_IS_ARRAY &&
               IS_REFERENCE == LW_IS_REFERENCE && IS_INDIRECT == LW_IS_INDIRECT, "type ABI");
_Static_assert(offsetof(struct context, decode) == LW_CTX_DECODE &&
               offsetof(struct context, budget) == LW_CTX_BUDGET, "context ABI");

/* A native restore only accepts the standard array tuple and its exact tag. */
HashTable *lw_snapshot_unwrap(const zval *slot)
{
    const HashTable *tuple = Z_ARRVAL_P(slot);
    if (zend_hash_num_elements(tuple) != 2)
        return NULL;
    const zval *value = zend_hash_index_find(tuple, 0);
    const zval *meta = zend_hash_index_find(tuple, 1);
    if (value == NULL || Z_TYPE_P(value) != IS_ARRAY || meta == NULL ||
        Z_TYPE_P(meta) != IS_ARRAY || zend_hash_num_elements(Z_ARRVAL_P(meta)) != 1)
        return NULL;
    const zval *tag = zend_hash_str_find(Z_ARRVAL_P(meta), ZEND_STRL("s"));
    return tag != NULL && Z_TYPE_P(tag) == IS_STRING && zend_string_equals_literal(Z_STR_P(tag), "arr")
        ? Z_ARRVAL_P(value) : NULL;
}

void lw_snapshot_replace(zval *slot, HashTable *copy, const struct context *ctx, int wrapped)
{
    zval result;
    if (!ctx->decode && wrapped) {
        zval value, meta;
        ZVAL_ARR(&value, copy);
        ZVAL_COPY(&meta, &ctx->metadata);
        array_init_size(&result, 2);
        zend_hash_next_index_insert_new(Z_ARRVAL(result), &value);
        zend_hash_next_index_insert_new(Z_ARRVAL(result), &meta);
    } else {
        ZVAL_ARR(&result, copy);
    }
    zval_ptr_dtor(slot);
    ZVAL_COPY_VALUE(slot, &result);     /* preserve the destination bucket's collision link */
}

void lw_snapshot_release(HashTable *array)
{
    zend_array_release(array);
}

static void transform(zend_execute_data *execute_data, zval *return_value, uint32_t decode)
{
    zval *input;
    ZEND_PARSE_PARAMETERS_START(1, 1)
        Z_PARAM_ARRAY(input)
    ZEND_PARSE_PARAMETERS_END();

    if (Z_ARRVAL_P(input)->nNumUsed > LW_MAX_SLOTS) {
        RETURN_NULL();
    }

    /* Reject mixed-synth components before copying a large sibling array. */
    if (decode) {
        zval *property;
        ZEND_HASH_FOREACH_VAL(Z_ARRVAL_P(input), property) {
            if (Z_TYPE_P(property) == IS_ARRAY && lw_snapshot_unwrap(property) == NULL) {
                RETURN_NULL();
            }
        } ZEND_HASH_FOREACH_END();
    }

    struct context ctx = {.decode = decode, .budget = LW_MAX_SLOTS};
    if (!decode) {
        array_init_size(&ctx.metadata, 1);
        add_assoc_string(&ctx.metadata, "s", "arr");
    }
    ZVAL_COPY(return_value, input);
    int success = lw_snapshot_walk(return_value, LW_MAX_DEPTH, &ctx, 0);
    if (!decode)
        zval_ptr_dtor(&ctx.metadata);
    if (!success) {
        zval_ptr_dtor(return_value);
        ZVAL_NULL(return_value);
    }
}

PHP_FUNCTION(livewire_native_pack_snapshot_data) { transform(execute_data, return_value, 0); }
PHP_FUNCTION(livewire_native_unpack_snapshot_data) { transform(execute_data, return_value, 1); }

ZEND_BEGIN_ARG_WITH_RETURN_TYPE_INFO_EX(snapshot_args, 0, 1, IS_ARRAY, 1)
    ZEND_ARG_TYPE_INFO(0, data, IS_ARRAY, 0)
ZEND_END_ARG_INFO()

static const zend_function_entry functions[] = {
    PHP_FE(livewire_native_pack_snapshot_data, snapshot_args)
    PHP_FE(livewire_native_unpack_snapshot_data, snapshot_args)
    PHP_FE_END
};

zend_module_entry livewire_native_snapshots_module_entry = {
    STANDARD_MODULE_HEADER,
    "livewire_native_snapshots",
    functions,
    NULL, NULL, NULL, NULL, NULL,
    "0.1.0",
    STANDARD_MODULE_PROPERTIES
};
ZEND_GET_MODULE(livewire_native_snapshots)
