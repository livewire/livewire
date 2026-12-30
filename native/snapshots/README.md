# Native array snapshots

This experiment accelerates packing and restoring a component's snapshot `data`
when its properties consist of arrays and scalar values. It reads Zend arrays
in place, duplicates them with Zend's array API, and traverses the copies in
x86-64 assembly. The wire representation stays compatible with PHP synthesis.

## Build and try it

The extension targets Linux x86-64 and non-thread-safe PHP 8.4. The build checks
the Zend offsets and type tags used by the assembly.

```sh
make -C native/snapshots PHP_CONFIG=php-config8.4
php -d extension="$PWD/native/snapshots/build/livewire_native_snapshots.so" \
    vendor/bin/phpunit src/Mechanisms/HandleSynths/NativeSnapshotUnitTest.php
```

To try it in a Laravel application, load the extension in the PHP process and
set `livewire.native_array_snapshots` to `true`. Livewire reads this option at
boot. The PHP synthesizers handle unsupported shapes, references, custom
synthesizers, and trees outside the native walk's depth and work budget.

## Where it runs

The packer runs after Livewire reads a component's public properties. The
unpacker runs after Livewire verifies the incoming snapshot checksum. It
recognizes the standard array tuple and its exact `arr` tag. The property update
path, custom synthesis, class checks, actions, and Blade rendering run through
Livewire's existing PHP mechanisms. Zend manages array allocation and reference
counts for both paths.

## Reproduce the benchmark

```sh
php -d opcache.enable_cli=1 -d opcache.jit=disable \
    -d extension="$PWD/native/snapshots/build/livewire_native_snapshots.so" \
    vendor/bin/phpunit --no-progress native/snapshots/BenchmarkTest.php
```

The benchmark checks identical decoded state and update output before timing.
It alternates stock PHP and native trials. Snapshot round trips include signing,
JSON conversion, verification, and state restoration. Complete updates also
include a property change, a component action, and a Blade render. They are
in-process server timings. The browser and network are outside these timings.

Use `make -C native/snapshots reference PHP_CONFIG=php-config8.4` and substitute
`build/reference/livewire_native_snapshots.so` to repeat the measurement with the
same extension boundary and an optimized C walker. Load one extension build at
a time.

## Sample run

Linux x86-64, Intel Core i5-8600K pinned to CPU 3, PHP 8.4.28 with CLI
OPcache on, Laravel 13.45.0, Livewire `e8ffabe`, and GCC `-O3`.
Medians of seven alternating trials, in microseconds per operation.

| Fixture     | PHP snapshot | ASM snapshot | PHP update | ASM update |
| ----------- | -----------: | -----------: | ---------: | ---------: |
| Cart        |       121.44 |        65.13 |     707.45 |     641.76 |
| Table       |       668.64 |       272.01 |   1,230.44 |     813.70 |
| Dashboard   |     5,399.06 |     2,064.19 |   5,815.41 |   2,111.23 |
| Mixed array |       683.38 |       687.81 |   1,244.80 |   1,263.66 |

Cart, table, and dashboard fixtures contain 8, 64, and 512 rows, respectively.
The mixed fixture also has a Laravel collection, so it uses the fallback. In a
separate run the C reference took 64.72, 268.77, and 2,084.79 microseconds for
the snapshot round trips. Both native walkers avoid recursive PHP dispatch.
