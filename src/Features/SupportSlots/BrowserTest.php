<?php

namespace Livewire\Features\SupportSlots;

use Tests\BrowserTestCase;
use Livewire\Livewire;
use Livewire\Component;

class BrowserTest extends BrowserTestCase
{
    public function test_action_promises_resolve_after_transitioned_slots_finish_morphing()
    {
        Livewire::visit([
            new class extends Component {
                public $count = 0;

                public function increment()
                {
                    $this->count++;
                }

                public function render()
                {
                    return <<<'HTML'
                    <div x-data="{ result: '' }">
                        <button
                            dusk="increment"
                            x-on:click="await $wire.increment(); result = document.querySelector('[dusk=slot-count]').textContent.trim()"
                        >Increment</button>

                        <span dusk="result" x-text="result"></span>

                        <livewire:modal>
                            <div dusk="slot-count" wire:transition>Count: {{ $count }}</div>
                        </livewire:modal>
                    </div>
                    HTML;
                }
            },
            'modal' => new class extends Component {
                public function render()
                {
                    return <<<'HTML'
                    <div>{{ $slot }}</div>
                    HTML;
                }
            },
        ])
            ->assertSeeIn('@slot-count', 'Count: 0')
            ->click('@increment')
            ->waitForTextIn('@result', 'Count: 1')
            ->assertSeeIn('@slot-count', 'Count: 1')
            ;
    }

    public function test_default_slots()
    {
        Livewire::visit([
            new class extends Component {
                public $count = 0;

                public function increment()
                {
                    $this->count++;
                }

                public function render()
                {
                    return <<<'HTML'
                    <div>
                        <h1>Parent Component</h1>

                        <span dusk="outer-count">{{ $count }}</span>

                        <livewire:modal>
                            <button dusk="outer-slot-button" wire:click="increment">Increment</button>
                            <span dusk="outer-slot-count">{{ $count }}</span>

                            <livewire:slot name="header">
                                <button dusk="outer-header-slot-button" wire:click="increment">Increment</button>
                                <span dusk="outer-header-slot-count">{{ $count }}</span>
                            </livewire:slot>
                        </livewire:modal>
                    </div>
                    HTML;
                }
            },
            'modal' => new class extends Component {
                public $count = 0;

                public function increment()
                {
                    $this->count++;
                }

                public function render()
                {
                    return <<<'HTML'
                    <div dusk="modal">
                        <span dusk="inner-count">{{ $count }}</span>
                        <button dusk="inner-count-button" wire:click="increment">Increment</button>

                        <div class="modal-header">
                            {{ $slot('header') }}
                        </div>

                        <div class="modal-body">
                            {{ $slot }}
                        </div>

                        <div x-text="'loaded'"></div>
                    </div>
                    HTML;
                }
            }
        ])
            ->assertSeeIn('@outer-count', '0')
            ->assertSeeIn('@outer-slot-count', '0')
            ->assertSeeIn('@outer-header-slot-count', '0')
            ->assertSeeIn('@inner-count', '0')
            ->waitForLivewire()->click('@outer-slot-button')
            ->assertSeeIn('@outer-count', '1')
            ->assertSeeIn('@outer-slot-count', '1')
            ->assertSeeIn('@outer-header-slot-count', '1')
            ->assertSeeIn('@inner-count', '0')
            ->waitForLivewire()->click('@outer-header-slot-button')
            ->assertSeeIn('@outer-count', '2')
            ->assertSeeIn('@outer-slot-count', '2')
            ->assertSeeIn('@outer-header-slot-count', '2')
            ->assertSeeIn('@inner-count', '0')
            ->waitForLivewire()->click('@inner-count-button')
            ->assertSeeIn('@outer-count', '2')
            ->assertSeeIn('@outer-slot-count', '2')
            ->assertSeeIn('@outer-header-slot-count', '2')
            ->assertSeeIn('@inner-count', '1')
            ;
    }

    public function test_slot_content_and_child_actions_resolve_their_component_beside_a_long_list()
    {
        Livewire::visit([
            new class extends Component {
                public $offset = 0;

                public $selected = 'none';

                public $count = 0;

                public function shift()
                {
                    $this->offset += 100;
                }

                public function select($id)
                {
                    $this->selected = $id;
                }

                public function increment()
                {
                    $this->count++;
                }

                public function render()
                {
                    return <<<'HTML'
                    <div>
                        <button dusk="shift" wire:click="shift">Shift</button>

                        <span dusk="selected">{{ $selected }}</span>
                        <span dusk="outer-count">{{ $count }}</span>

                        <livewire:modal>
                            @foreach (range(1, 20) as $i)
                                <span wire:key="slot-item-{{ $i }}">{{ $i }}</span>
                            @endforeach

                            <button dusk="outer-slot-button" wire:click="increment">Increment</button>
                        </livewire:modal>

                        <table>
                            <tbody>
                                @foreach (range($offset, $offset + 99) as $id)
                                    <tr wire:key="row-{{ $id }}">
                                        <td>{{ $id }}</td>
                                        <td><button dusk="row-{{ $id }}" wire:click="select({{ $id }})">Select</button></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    HTML;
                }
            },
            'modal' => new class extends Component {
                public $count = 0;

                public function increment()
                {
                    $this->count++;
                }

                public function render()
                {
                    return <<<'HTML'
                    <div>
                        <span dusk="inner-count">{{ $count }}</span>
                        <button dusk="inner-count-button" wire:click="increment">Increment</button>

                        <div>{{ $slot }}</div>
                    </div>
                    HTML;
                }
            },
        ])
            ->waitForLivewire()->click('@row-99')
            ->assertSeeIn('@selected', '99')
            ->waitForLivewire()->click('@outer-slot-button')
            ->assertSeeIn('@outer-count', '1')
            ->assertSeeIn('@inner-count', '0')
            ->waitForLivewire()->click('@inner-count-button')
            ->assertSeeIn('@outer-count', '1')
            ->assertSeeIn('@inner-count', '1')

            // Re-render every row under new keys, so the morph inserts new rows...
            ->waitForLivewire()->click('@shift')
            ->assertMissing('@row-99')
            ->waitForLivewire()->click('@row-150')
            ->assertSeeIn('@selected', '150')
            ->waitForLivewire()->click('@outer-slot-button')
            ->assertSeeIn('@outer-count', '2')
            ->assertSeeIn('@inner-count', '1')
            ->waitForLivewire()->click('@inner-count-button')
            ->assertSeeIn('@outer-count', '2')
            ->assertSeeIn('@inner-count', '2')
            ;
    }

    public function test_slot_content_resolves_the_parent_when_the_slot_is_rendered_after_load()
    {
        Livewire::visit([
            new class extends Component {
                public $count = 0;

                public function increment()
                {
                    $this->count++;
                }

                public function render()
                {
                    return <<<'HTML'
                    <div>
                        <button dusk="outer-refresh" wire:click="$refresh">Refresh</button>

                        <span dusk="outer-count">{{ $count }}</span>

                        <livewire:modal>
                            <button dusk="outer-slot-button" wire:click="increment">Increment</button>
                        </livewire:modal>
                    </div>
                    HTML;
                }
            },
            'modal' => new class extends Component {
                public $count = 0;

                public $open = false;

                public function increment()
                {
                    $this->count++;
                }

                public function render()
                {
                    return <<<'HTML'
                    <div>
                        <span dusk="inner-count">{{ $count }}</span>
                        <button dusk="inner-count-button" wire:click="increment">Increment</button>
                        <button dusk="open" wire:click="$set('open', true)">Open</button>

                        @if ($open)
                            {{ $slot }}
                        @endif
                    </div>
                    HTML;
                }
            },
        ])
            ->assertMissing('@outer-slot-button')

            // The child renders its slot markers into an element whose children were already initialized...
            ->waitForLivewire()->click('@open')

            // The parent then fills the slot with its own content...
            ->waitForLivewire()->click('@outer-refresh')
            ->waitFor('@outer-slot-button')
            ->waitForLivewire()->click('@outer-slot-button')
            ->assertSeeIn('@outer-count', '1')
            ->assertSeeIn('@inner-count', '0')
            ->waitForLivewire()->click('@inner-count-button')
            ->assertSeeIn('@outer-count', '1')
            ->assertSeeIn('@inner-count', '1')
            ;
    }

    public function test_slot_content_resolves_the_parent_when_the_child_is_rendered_after_load()
    {
        Livewire::visit([
            new class extends Component {
                public $count = 0;

                public $show = false;

                public function increment()
                {
                    $this->count++;
                }

                public function render()
                {
                    return <<<'HTML'
                    <div>
                        <button dusk="show" wire:click="$set('show', true)">Show</button>

                        <span dusk="outer-count">{{ $count }}</span>

                        @if ($show)
                            <livewire:modal>
                                <button dusk="outer-slot-button" wire:click="increment">Increment</button>
                            </livewire:modal>
                        @endif
                    </div>
                    HTML;
                }
            },
            'modal' => new class extends Component {
                public $count = 0;

                public function increment()
                {
                    $this->count++;
                }

                public function render()
                {
                    return <<<'HTML'
                    <div>
                        <span dusk="inner-count">{{ $count }}</span>
                        <button dusk="inner-count-button" wire:click="increment">Increment</button>

                        {{ $slot }}
                    </div>
                    HTML;
                }
            },
        ])
            ->assertMissing('@outer-slot-button')
            ->waitForLivewire()->click('@show')
            ->waitFor('@outer-slot-button')
            ->waitForLivewire()->click('@outer-slot-button')
            ->assertSeeIn('@outer-count', '1')
            ->assertSeeIn('@inner-count', '0')
            ->waitForLivewire()->click('@inner-count-button')
            ->assertSeeIn('@outer-count', '1')
            ->assertSeeIn('@inner-count', '1')
            ;
    }
}
