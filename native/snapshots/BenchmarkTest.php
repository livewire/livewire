<?php

use Composer\InstalledVersions;
use Livewire\Component;
use Livewire\Livewire;
use Livewire\LivewireServiceProvider;
use Livewire\Mechanisms\HandleComponents\ComponentContext;
use Livewire\Mechanisms\HandleComponents\HandleComponents;
use Livewire\Mechanisms\HandleSynths\HandleSynths;
use Orchestra\Testbench\TestCase;

require __DIR__.'/../../vendor/autoload.php';

final class BenchmarkTest extends TestCase
{
    protected function getPackageProviders($app)
    {
        return [LivewireServiceProvider::class];
    }

    protected function defineEnvironment($app)
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(random_bytes(32)));
        $app['config']->set('cache.default', 'array');
        $app['config']->set('session.driver', 'array');
    }

    public function test_native_snapshot_performance(): void
    {
        Livewire::component('snapshot-benchmark', SnapshotBenchmarkComponent::class);
        $handler = app(HandleComponents::class);
        printf("PHP %s, Laravel %s, CLI OPcache %s\n", PHP_VERSION,
            InstalledVersions::getPrettyVersion('laravel/framework'), ini_get('opcache.enable_cli'));
        printf("%-12s %-22s %11s %11s %8s\n", 'Fixture', 'Operation', 'PHP (us)', 'Native (us)', 'Speedup');

        foreach (['Cart' => 8, 'Table' => 64, 'Dashboard' => 512, 'Mixed array' => 64] as $name => $count) {
            $initial = Livewire::test(SnapshotBenchmarkComponent::class, ['rowCount' => $count, 'mixed' => $name === 'Mixed array']);
            $component = $initial->instance();
            $this->select(false);
            if (! preg_match('/wire:snapshot="([^"]+)"/', $initial->html(), $match)) {
                throw new RuntimeException('Livewire did not render a snapshot.');
            }
            $snapshot = json_decode(html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'), true, flags: JSON_THROW_ON_ERROR);
            $context = new ComponentContext($component);
            $context->memo = $snapshot['memo'];
            $roundtrip = static function () use ($handler, $component, $context) {
                $wire = json_encode($handler->snapshot($component, $context), JSON_THROW_ON_ERROR);
                return $handler->fromSnapshot(json_decode($wire, true, flags: JSON_THROW_ON_ERROR))[0]->rows;
            };
            $update = static fn () => $handler->update($snapshot, ['filter' => 'recent'], [
                ['method' => 'adjust', 'params' => []],
            ]);
            $this->compare($name, 'Snapshot round trip', $roundtrip, max(48, intdiv(24000, $count)));
            $this->compare($name, 'Complete update', $update, max(35, intdiv(3500, $count)));
        }
    }

    private function select(bool $native): void
    {
        config()->set('livewire.native_array_snapshots', $native);
        $synths = app(HandleSynths::class);
        $synths->boot();
        if ($native && ! $synths->usesNativeArraySnapshots()) {
            throw new RuntimeException('Load the native snapshot extension to run this benchmark.');
        }
    }

    private function compare(string $fixture, string $operation, Closure $run, int $rounds): void
    {
        $outputs = [];
        foreach ([false, true] as $native) {
            $this->select($native);
            $outputs[] = $run();
            for ($i = 0; $i < 20; ++$i) $run();
        }
        $this->assertSame(json_encode($outputs[0], JSON_THROW_ON_ERROR),
            json_encode($outputs[1], JSON_THROW_ON_ERROR), "$fixture $operation");

        $samples = [[], []];
        for ($trial = 0; $trial < 7; ++$trial) {
            foreach ([$trial % 2, 1 - $trial % 2] as $mode) {
                $this->select((bool) $mode);
                $start = hrtime(true);
                for ($i = 0; $i < $rounds; ++$i) $result = $run();
                $samples[$mode][] = (hrtime(true) - $start) / ($rounds * 1000);
                unset($result);
            }
        }
        sort($samples[0]);
        sort($samples[1]);
        [$stock, $native] = [$samples[0][3], $samples[1][3]];
        printf("%-12s %-22s %11.2f %11.2f %7.2fx\n", $fixture, $operation, $stock, $native, $stock / $native);
    }
}

final class SnapshotBenchmarkComponent extends Component
{
    public array $rows = [];

    public string $filter = '';

    public int $revision = 0;

    public $archive = null;

    public function mount(int $rowCount, bool $mixed)
    {
        for ($i = 0; $i < $rowCount; ++$i) {
            $this->rows[] = ['id' => 100000 + $i, 'name' => "Item $i", 'quantity' => $i % 5 + 1,
                'prices' => ['list' => 1000 + $i * 13, 'sale' => null], 'active' => true];
        }
        if ($mixed) $this->archive = collect(['pending' => 4]);
    }

    public function adjust()
    {
        ++$this->revision;
        ++$this->rows[0]['quantity'];
    }

    public function render()
    {
        return '<div>{{ $filter }} @foreach(array_slice($rows, 0, 15) as $row)<p>{{ $row["name"] }} {{ $row["quantity"] }}</p>@endforeach</div>';
    }
}
