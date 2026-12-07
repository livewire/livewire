<?php

namespace Livewire\Features\SupportWireModelingNestedComponents;

use Livewire\Component;
use Livewire\Exceptions\ModelableRootHasWireModelException;
use Livewire\Livewire;

class UnitTest extends \Tests\TestCase
{
    public function test_modelable_throws_when_root_element_has_wire_model()
    {
        $this->expectException(ModelableRootHasWireModelException::class);

        Livewire::test([
            new class extends Component {
                public $foo = '';

                public function render() { return <<<'HTML'
                <div>
                    <livewire:child wire:model="foo" />
                </div>
                HTML; }
            },
            'child' => new class extends Component {
                #[BaseModelable]
                public $value = '';

                public function render() { return <<<'HTML'
                <select wire:model="value">
                    <option value="a">A</option>
                    <option value="b">B</option>
                </select>
                HTML; }
            },
        ]);
    }

    public function test_modelable_works_when_input_is_wrapped_in_div()
    {
        Livewire::test([
            new class extends Component {
                public $foo = '';

                public function render() { return <<<'HTML'
                <div>
                    <livewire:child wire:model="foo" />
                </div>
                HTML; }
            },
            'child' => new class extends Component {
                #[BaseModelable]
                public $value = '';

                public function render() { return <<<'HTML'
                <div>
                    <select wire:model="value">
                        <option value="a">A</option>
                        <option value="b">B</option>
                    </select>
                </div>
                HTML; }
            },
        ])->assertSee('A');
    }

    public function test_modelable_binding_is_kept_when_child_also_has_a_listener_or_ref()
    {
        $html = Livewire::test([
            new class extends Component {
                public $foo = '';

                public function render() { return <<<'HTML'
                <div>
                    <livewire:child wire:model="foo" @saved="$refresh" />
                    <livewire:child wire:model="foo" wire:ref="picker" />
                </div>
                HTML; }
            },
            'child' => new class extends Component {
                #[BaseModelable]
                public $value = '';

                public function render() { return <<<'HTML'
                <div><input wire:model="value"></div>
                HTML; }
            },
        ])->html();

        preg_match_all('/<div\b[^>]*>/', $html, $matches);

        $listenerRoot = null;
        $refRoot = null;

        foreach ($matches[0] as $tag) {
            if (str_contains($tag, 'x-on:saved="$wire.$parent.$refresh"')) {
                $listenerRoot = $tag;
            }

            if (str_contains($tag, 'wire:ref="picker"')) {
                $refRoot = $tag;
            }
        }

        $this->assertNotNull($listenerRoot);
        $this->assertStringContainsString('wire:model="$parent.foo"', $listenerRoot);
        $this->assertStringContainsString('x-modelable="$wire.value"', $listenerRoot);

        $this->assertNotNull($refRoot);
        $this->assertStringContainsString('wire:model="$parent.foo"', $refRoot);
        $this->assertStringContainsString('x-modelable="$wire.value"', $refRoot);
    }
}
