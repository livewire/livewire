CC ?= cc
PHP_CONFIG ?= php-config
PHP_INCLUDES ?= $(shell $(PHP_CONFIG) --includes)
CFLAGS ?= -O3 -Wall -Wextra

.PHONY: all reference clean
all: build/livewire_native_snapshots.so

build/livewire_native_snapshots.so: module.c walk.S bridge.h abi.h
	mkdir -p build
	$(CC) $(CFLAGS) $(PHP_INCLUDES) -fPIC -shared module.c walk.S -o $@

reference: build/reference/livewire_native_snapshots.so

build/reference/livewire_native_snapshots.so: module.c walk-reference.c bridge.h abi.h
	mkdir -p build/reference
	$(CC) $(CFLAGS) $(PHP_INCLUDES) -fPIC -shared module.c walk-reference.c -o $@

clean:
	$(RM) build/livewire_native_snapshots.so build/reference/livewire_native_snapshots.so
