<?php

namespace Livewire\Features\SupportAsync;

use Livewire\Attributes\Async;
use Livewire\Component;
use Livewire\Livewire;
use Tests\BrowserTestCase;

class BrowserTest extends BrowserTestCase
{
    public function test_an_older_async_response_does_not_revert_a_newer_update()
    {
        Livewire::visit(new class extends Component {
            public string $title = 'Original';

            #[Async]
            public function preview()
            {
                return $this->title;
            }

            public function render()
            {
                return <<<'HTML'
                <div x-data="{ result: '' }">
                    <input dusk="title" wire:model="title">
                    <button dusk="preview" x-on:click="result = await $wire.preview()">Preview</button>
                    <button dusk="refresh" wire:click="$refresh">Refresh</button>
                    <span dusk="saved">{{ $title }}</span>
                    <span dusk="result" x-text="result"></span>

                    @script
                    <script>
                        let originalFetch = window.fetch

                        window.fetch = async (...args) => {
                            window.fetch = originalFetch
                            let response = await originalFetch(...args)
                            await new Promise(resolve => window.releasePreview = resolve)
                            return response
                        }
                    </script>
                    @endscript
                </div>
                HTML;
            }
        })
            ->waitForLivewireToLoad()
            ->click('@preview')
            ->waitUntil('window.releasePreview !== undefined')
            ->type('@title', 'Updated')
            ->waitForLivewire()->click('@refresh')
            ->assertSeeIn('@saved', 'Updated')
            ->tap(fn ($browser) => $browser->script('window.releasePreview()'))
            ->waitForTextIn('@result', 'Original')
            ->assertValue('@title', 'Updated')
            ->assertSeeIn('@saved', 'Updated')
            ->waitForLivewire()->click('@refresh')
            ->assertSeeIn('@saved', 'Updated');
    }
}
