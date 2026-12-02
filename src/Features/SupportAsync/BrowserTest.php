<?php

namespace Livewire\Features\SupportAsync;

use Livewire\Attributes\Async;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Json;
use Livewire\Component;
use Livewire\Livewire;
use Tests\BrowserTestCase;

class BrowserTest extends BrowserTestCase
{
    public function test_a_late_async_response_does_not_revert_a_newer_update()
    {
        Livewire::visit([
            AsyncResponseOrderingComponent::class,
            'async-response-slot-child' => AsyncResponseSlotChild::class,
        ])
            ->waitForLivewireToLoad()
            ->tap(fn ($browser) => $browser->script("window.holdNextResponse('releasePreview')"))
            ->click('@preview')
            ->waitUntil("typeof window.releasePreview === 'function'")
            ->type('@title', 'Updated')
            ->waitForLivewire()->click('@refresh')
            ->assertSeeIn('@saved', 'Updated')
            ->assertSeeIn('@slot-title', 'Updated')
            ->tap(fn ($browser) => $browser->script('window.releasePreview()'))
            ->waitForTextIn('@result', 'Original')
            ->assertValue('@title', 'Updated')
            ->assertSeeIn('@saved', 'Updated')
            ->assertSeeIn('@slot-title', 'Updated')
            ->waitForLivewire()->click('@refresh')
            ->assertSeeIn('@saved', 'Updated')
            ->assertSeeIn('@slot-title', 'Updated');
    }

    public function test_an_async_request_started_during_an_in_flight_action_does_not_revert_it()
    {
        Livewire::visit([
            AsyncResponseOrderingComponent::class,
            'async-response-slot-child' => AsyncResponseSlotChild::class,
        ])
            ->waitForLivewireToLoad()
            ->type('@title', 'Draft')
            ->tap(fn ($browser) => $browser->script("window.holdNextResponse('releaseSave')"))
            ->click('@save')
            ->waitUntil("typeof window.releaseSave === 'function'")
            ->tap(fn ($browser) => $browser->script("window.holdNextResponse('releasePreview')"))
            ->click('@preview')
            ->waitUntil("typeof window.releasePreview === 'function'")
            ->tap(fn ($browser) => $browser->script('window.releaseSave()'))
            ->waitForTextIn('@saved', 'Saved')
            ->tap(fn ($browser) => $browser->script('window.releasePreview()'))
            ->waitForTextIn('@result', 'Draft')
            ->assertValue('@title', 'Saved')
            ->assertSeeIn('@saved', 'Saved')
            ->waitForLivewire()->click('@refresh')
            ->assertSeeIn('@saved', 'Saved');
    }

    public function test_an_unchanged_refresh_does_not_drop_a_newer_async_update()
    {
        Livewire::visit([
            AsyncResponseOrderingComponent::class,
            'async-response-slot-child' => AsyncResponseSlotChild::class,
        ])
            ->waitForLivewireToLoad()
            ->tap(fn ($browser) => $browser->script("window.holdNextResponse('releaseRefresh')"))
            ->click('@refresh')
            ->waitUntil("typeof window.releaseRefresh === 'function'")
            ->type('@title', 'Draft')
            ->tap(fn ($browser) => $browser->script("window.holdNextResponse('releasePreview')"))
            ->click('@preview')
            ->waitUntil("typeof window.releasePreview === 'function'")
            ->tap(fn ($browser) => $browser->script('window.releaseRefresh()'))
            ->waitUntil('window.refreshFinished === true')
            ->tap(fn ($browser) => $browser->script('window.releasePreview()'))
            ->waitForTextIn('@result', 'Draft')
            ->assertSeeIn('@saved', 'Draft')
            ->waitForTextIn('@dirty', 'clean')
            ->waitForLivewire()->click('@refresh')
            ->assertSeeIn('@saved', 'Draft');
    }

    public function test_a_json_response_does_not_suppress_a_pending_async_render_for_the_same_state()
    {
        Livewire::visit([
            AsyncResponseOrderingComponent::class,
            'async-response-slot-child' => AsyncResponseSlotChild::class,
        ])
            ->waitForLivewireToLoad()
            ->type('@title', 'First')
            ->tap(fn ($browser) => $browser->script("window.holdNextResponse('releasePreview')"))
            ->click('@preview')
            ->waitUntil("typeof window.releasePreview === 'function'")
            ->click('@read-title')
            ->waitForTextIn('@read-title', 'First')
            ->assertSeeIn('@saved', 'Original')
            ->tap(fn ($browser) => $browser->script('window.releasePreview()'))
            ->waitForTextIn('@result', 'First')
            ->assertValue('@title', 'First')
            ->assertSeeIn('@saved', 'First')
            ->waitUntil('window.previewRendered === true');
    }

    public function test_a_parent_update_does_not_drop_an_in_flight_async_island_refresh()
    {
        Livewire::visit([
            AsyncResponseOrderingComponent::class,
            'async-response-slot-child' => AsyncResponseSlotChild::class,
        ])
            ->waitForLivewireToLoad()
            ->assertSeeIn('@stats', '1')
            ->assertSeeIn('@island-slot', '1')
            ->tap(fn ($browser) => $browser->script("window.holdNextResponse('releaseIsland')"))
            ->click('@refresh-island')
            ->waitUntil("typeof window.releaseIsland === 'function'")
            ->type('@title', 'Updated')
            ->waitForLivewire()->click('@refresh')
            ->assertSeeIn('@saved', 'Updated')
            ->assertSeeIn('@stats', '1')
            ->assertSeeIn('@island-slot', '1')
            ->tap(fn ($browser) => $browser->script('window.releaseIsland()'))
            ->waitForTextIn('@stats', '2')
            ->waitForTextIn('@island-slot', '2')
            ->assertValue('@title', 'Updated')
            ->assertSeeIn('@saved', 'Updated')
            ->waitForLivewire()->click('@refresh')
            ->assertSeeIn('@saved', 'Updated');
    }
}

class AsyncResponseOrderingComponent extends Component
{
    public string $title = 'Original';

    public function mount()
    {
        session()->put('stats', 0);
    }

    #[Computed]
    public function stats()
    {
        session()->put('stats', $count = session('stats', 0) + 1);

        return $count;
    }

    #[Async]
    public function preview()
    {
        return $this->title;
    }

    #[Json]
    public function readTitle()
    {
        return $this->title;
    }

    public function save()
    {
        $this->title = 'Saved';
    }

    public function render()
    {
        return <<<'HTML'
        <div x-data="{ result: '' }">
            <input dusk="title" wire:model="title">
            <button dusk="preview" x-on:click="result = await $wire.preview()">Preview</button>
            <button dusk="read-title" x-on:click="$el.textContent = await $wire.readTitle()">Read</button>
            <button dusk="refresh" wire:click="$refresh">Refresh</button>
            <button dusk="save" wire:click="save">Save</button>
            <span dusk="saved">{{ $title }}</span>
            <span dusk="dirty" x-text="$wire.$dirty('title') ? 'dirty' : 'clean'"></span>
            <span dusk="result" x-text="result"></span>

            <livewire:async-response-slot-child>
                <span dusk="slot-title">{{ $title }}</span>
            </livewire:async-response-slot-child>

            @island(name: 'stats')
                <div>
                    <span dusk="stats">{{ $this->stats }}</span>
                    <livewire:async-response-slot-child>
                        <span dusk="island-slot">{{ $this->stats }}</span>
                    </livewire:async-response-slot-child>
                    <button dusk="refresh-island" wire:click.async="$refresh">Refresh Island</button>
                </div>
            @endisland
        </div>
        @script
        <script>
            window.previewRendered = false
            window.refreshFinished = false

            this.interceptMessage('$refresh', ({ onFinish }) => {
                onFinish(() => window.refreshFinished = true)
            })

            this.interceptMessage('preview', ({ onSuccess }) => {
                onSuccess(({ onRender }) => {
                    onRender(() => window.previewRendered = true)
                })
            })

            window.holdNextResponse = name => {
                let originalFetch = window.fetch
                window.fetch = async (...args) => {
                    window.fetch = originalFetch
                    let response = await originalFetch(...args)
                    await new Promise(resolve => window[name] = resolve)
                    return response
                }
            }
        </script>
        @endscript
        HTML;
    }
}

class AsyncResponseSlotChild extends Component
{
    public function render()
    {
        return <<<'HTML'
        <div>{{ $slot }}</div>
        HTML;
    }
}
