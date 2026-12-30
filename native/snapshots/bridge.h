#ifndef LIVEWIRE_NATIVE_SNAPSHOT_BRIDGE_H
#define LIVEWIRE_NATIVE_SNAPSHOT_BRIDGE_H

#include <php.h>
#include <stdint.h>

struct context {
    uint32_t decode;
    uint32_t budget;
    zval metadata;
};

int lw_snapshot_walk(zval *slot, unsigned depth, struct context *ctx, int wrapped);
HashTable *lw_snapshot_unwrap(const zval *slot);
void lw_snapshot_replace(zval *slot, HashTable *copy, const struct context *ctx, int wrapped);
void lw_snapshot_release(HashTable *array);

#endif
