<?php

namespace Livewire\Features\SupportStdClasses;

use Livewire\Component;
use Livewire\Livewire;
use Tests\BrowserTestCase;

class UnitTest extends BrowserTestCase
{
    public function test_can_use_wire_stdclass_property()
    {
        Livewire::test(new class extends Component {
            public $obj;

            public function mount()
            {
                $this->obj = (object)[];
            }

            public function render()
            {
                return <<<'HTML'
                    <div>
                        <input type="text" dusk="input" wire:model.live="obj.property" />
                        <span dusk="output">{{ $obj?->property ?? '' }}</span>
                    </div>
                HTML;
            }
        })
            ->assertSetStrict('obj.property', null)
            ->set('obj.property', 'foo')
            ->assertSetStrict('obj.property', 'foo')
            ->set('obj.property', 'bar')
            ->assertSetStrict('obj.property', 'bar')
        ;
    }
}
