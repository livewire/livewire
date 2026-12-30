#ifndef LIVEWIRE_NATIVE_SNAPSHOT_ABI_H
#define LIVEWIRE_NATIVE_SNAPSHOT_ABI_H

/* PHP 8.4 NTS, x86-64 System V. module.c verifies all offsets and tags. */
#define LW_Z_TYPE 8
#define LW_ZVAL_SIZE 16
#define LW_BUCKET_SIZE 32
#define LW_ARRAY_FLAGS 8
#define LW_ARRAY_DATA 16
#define LW_ARRAY_USED 24
#define LW_ARRAY_PACKED (1 << 2)
#define LW_IS_UNDEF 0
#define LW_IS_LONG 4
#define LW_IS_DOUBLE 5
#define LW_IS_STRING 6
#define LW_IS_ARRAY 7
#define LW_IS_REFERENCE 10
#define LW_IS_INDIRECT 12
#define LW_CTX_DECODE 0
#define LW_CTX_BUDGET 4
#define LW_MAX_DEPTH 64
#define LW_MAX_SLOTS 131072

#endif
