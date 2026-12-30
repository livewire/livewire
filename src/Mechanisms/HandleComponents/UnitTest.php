<?php

namespace Livewire\Mechanisms\HandleComponents;

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Stringable;
use Livewire\Component;
use Livewire\Exceptions\MaxNestingDepthExceededException;
use Livewire\Exceptions\MethodNotFoundException;
use Livewire\Exceptions\PublicPropertyNotFoundException;
use Livewire\Form;
use Livewire\Livewire;
use Livewire\Mechanisms\HandleRequests\EndpointResolver;
use Tests\TestComponent;

class UnitTest extends \Tests\TestCase
{
    public function test_it_restores_laravel_middleware_after_livewire_test()
    {
        // Run a basic Livewire test first to ensure Livewire has disabled
        // trim strings and convert empty strings to null middleware
        Livewire::test(BasicComponent::class)
            ->set('name', 'test')
            ->assertSetStrict('name', 'test');

        // Then make a standard laravel test and ensure that the input has
        // had trim strings re-applied
        Route::post('laravel', function() {
            return 'laravel' . request()->input('name') . 'laravel';
        });

        $this->post('laravel', ['name' => '    aaa    '])
        ->assertSee('laravelaaalaravel');
    }

    public function test_synthesized_property_types_are_preserved_after_update()
    {
        Livewire::test(new class extends TestComponent {
            public $foo;
            public $isStringable;
            public function mount() { $this->foo = str('bar'); }
            public function checkStringable()
            {
                $this->isStringable = $this->foo instanceof Stringable;
            }
        })
            ->assertSet('foo', 'bar')
            ->call('checkStringable')
            ->assertSetStrict('isStringable', true)
            ->set('foo', 'baz')
            ->assertSet('foo', 'baz')
            ->call('checkStringable')
            ->assertSetStrict('isStringable', true)
        ;
    }

    public function test_uninitialized_integer_can_be_set_to_empty_string()
    {
        Livewire::test(new class extends Component {
            public int $count;

            public function render() {
                return <<<'HTML'
                    <div>
                        <h1 dusk="count">count: {{ $count }};</h1>
                    </div>
                HTML;
            }
        })
            ->assertSee('count: ;')
            ->set('count', 1)
            ->assertSee('count: 1;')
            ->set('count', '')
            ->assertSee('count: ;')
        ;
    }

    public function test_uninitialized_integer_in_a_form_object_can_be_set_to_empty_string()
    {
        Livewire::test(new class extends Component {
            public CountForm $form;

            public function render() {
                return <<<'HTML'
                    <div>
                        <!--  -->
                    </div>
                HTML;
            }
        })
            ->assertSetStrict('form.count', null)
            ->set('form.count', 1)
            ->assertSetStrict('form.count', 1)
            ->set('form.count', '')
            ->assertSetStrict('form.count', null)
        ;
    }

    public function test_it_uses_the_synthesizers_for_enum_property_updates_when_initial_state_is_null()
    {
        Livewire::test(new class extends \Livewire\Component {
            public ?UnitSuit $selected;

            #[\Livewire\Attributes\Computed]
            public function cases()
            {
                return UnitSuit::cases();
            }

            public function render()
            {
                return <<<'HTML'
                <div>
                    <select wire:model.live="selected" dusk="selectInput">
                        @foreach($this->cases() as $suit)
                            <option value="{{ $suit->value }}">{{ $suit }}</option>
                        @endforeach
                    </select>

                    <span dusk="selected">{{ $selected }}</span>
                </div>
                HTML;
            }
        })
        ->assertSetStrict('selected', null)
        ->set('selected', 'D')
        ->assertSetStrict('selected', UnitSuit::Diamonds)
        ->set('selected', null)
        ->assertSetStrict('selected', null)
        ;
    }

    public function test_it_uses_the_synthesizers_for_enum_property_updates_when_initial_state_is_null_inside_form_object()
    {
        Livewire::test(new class extends \Livewire\Component {
            public SuitForm $form;

            public function render()
            {
                return <<<'HTML'
                <div>
                    <!--  -->
                </div>
                HTML;
            }
        })
        ->assertSetStrict('form.selected', null)
        ->set('form.selected', 'D')
        ->assertSetStrict('form.selected', UnitSuit::Diamonds)
        ->set('form.selected', null)
        ->assertSetStrict('form.selected', null)
        ;
    }

    public function test_it_bypasses_synthesizer_hydration_when_deleting()
    {
        Livewire::test(new class extends \Livewire\Component {
            public $suits;
            public $dates;
            public $objects;

            public function mount() {
                $this->suits = UnitSuit::cases();
                $this->objects = [
                    (object) ['foo' => 'bar'],
                    (object) ['bing' => 'buzz'],
                    (object) ['ping' => 'pong'],
                ];
                $this->dates = [
                    Carbon::make('2001-01-01'),
                    Carbon::make('2002-02-02'),
                    Carbon::make('2003-03-03'),
                ];
            }

            public function render()
            {
                return <<<'HTML'
                <div>
                    <!--  -->
                </div>
                HTML;
            }
        })
            // simulate a client side unsets by setting the '__rm__' value
            ->set('objects.1', '__rm__')
            ->assertSet('objects', [
                0 => (object) ['foo' => 'bar'],
                2 => (object) ['ping' => 'pong'],
            ])
            ->set('dates.1', '__rm__')
            ->assertSet('dates', [
                0 => Carbon::make('2001-01-01'),
                2 => Carbon::make('2003-03-03'),
            ])
            ->set('suits.1', '__rm__')
            ->assertSetStrict('suits', [
                0 => UnitSuit::Hearts,
                2 => UnitSuit::Clubs,
                3 => UnitSuit::Spades,
            ])
        ;
    }

    public function test_it_leaves_camel_case_params_when_matching_component_properties()
    {
        Livewire::test(
            new class extends \Tests\TestComponent {
                public $fooBar;
            },
            ['fooBar' => 'baz']
            )
        ->assertSet('fooBar', 'baz');
    }

    public function test_it_leaves_snake_case_params_when_matching_component_properties()
    {
        Livewire::test(
            new class extends \Tests\TestComponent {
                public $foo_bar;
            },
            ['foo_bar' => 'baz']
        )
        ->assertSet('foo_bar', 'baz');
    }

    public function test_it_converts_kebab_case_params_to_camel_case_when_matching_component_properties()
    {
        Livewire::test(
            new class extends \Tests\TestComponent {
                public $fooBar;

                public function render()
                {
                    return '<div>fooBar: {{ $fooBar }}</div>';
                }
            },
            ['foo-bar' => 'baz']
        )
        ->assertSet('fooBar', 'baz');
    }

    public function test_kebab_case_params_are_left_as_kebab_if_it_does_not_match_component_property_and_is_stored_in_html_attributes()
    {
        Livewire::test(
            new class extends \Tests\TestComponent { },
            ['data-foo' => 'bar']
        )
        ->tap(function ($component) {
            $this->assertEquals(['data-foo' => 'bar'], $component->instance()->getHtmlAttributes());
        });
    }

    public function test_negative_zero_float_does_not_cause_checksum_corruption()
    {
        Livewire::test(new class extends TestComponent {
            public $value;
            public $refreshed = false;

            public function mount()
            {
                $this->value = -0.0;
            }

            public function refresh()
            {
                $this->refreshed = true;
            }
        })
        ->call('refresh')
        ->assertSetStrict('refreshed', true);
    }

    public function test_nested_update_to_uninitialized_typed_property_returns_419_when_debug_is_disabled()
    {
        config()->set('app.debug', false);

        $component = Livewire::test(new class extends TestComponent {
            public string $name;
        });

        $response = $this->withHeaders(['X-Livewire' => 'true'])
            ->postJson(EndpointResolver::updatePath(), ['components' => [
                [
                    'snapshot' => json_encode($component->snapshot),
                    'updates' => ['name.first' => 'Caleb'],
                    'calls' => [],
                ],
            ]]);

        $response->assertStatus(419);
    }

    public function test_nested_update_to_uninitialized_typed_property_throws_type_error_when_debug_is_enabled()
    {
        config()->set('app.debug', true);

        $this->expectException(\TypeError::class);

        Livewire::test(new class extends TestComponent {
            public string $name;
        })
        ->set('name.first', 'Caleb');
    }

    public function test_invalid_call_method_name_returns_419_when_debug_is_disabled()
    {
        config()->set('app.debug', false);

        $component = Livewire::test(TestComponent::class);

        $response = $this->withHeaders(['X-Livewire' => 'true'])
            ->postJson(EndpointResolver::updatePath(), ['components' => [
                [
                    'snapshot' => json_encode($component->snapshot),
                    'updates' => [],
                    'calls' => [
                        ['method' => '|', 'params' => [], 'metadata' => []],
                    ],
                ],
            ]]);

        $response->assertStatus(419);
    }

    public function test_method_not_found_exception_is_not_reported_when_debug_is_disabled()
    {
        config()->set('app.debug', false);

        $reported = [];
        app(ExceptionHandler::class)
            ->reportable(function (MethodNotFoundException $e) use (&$reported) {
                $reported[] = $e;

                return false;
            });

        app(ExceptionHandler::class)->report(new MethodNotFoundException('invalidAction'));

        $this->assertEmpty($reported);
    }

    public function test_invalid_call_method_name_throws_method_not_found_when_debug_is_enabled()
    {
        config()->set('app.debug', true);

        $this->expectException(MethodNotFoundException::class);

        Livewire::test(TestComponent::class)->call('missingAction');
    }

    public function test_method_not_found_exception_is_reported_when_debug_is_enabled()
    {
        config()->set('app.debug', true);

        $reported = [];
        app(ExceptionHandler::class)
            ->reportable(function (MethodNotFoundException $e) use (&$reported) {
                $reported[] = $e;

                return false;
            });

        app(ExceptionHandler::class)->report(new MethodNotFoundException('invalidAction'));

        $this->assertCount(1, $reported);
    }

    public function test_update_to_unknown_property_returns_419_when_debug_is_disabled()
    {
        config()->set('app.debug', false);
        config()->set('livewire.payload.max_nesting_depth', 10);

        $component = Livewire::test(TestComponent::class);

        $response = $this->withHeaders(['X-Livewire' => 'true'])
            ->postJson(EndpointResolver::updatePath(), ['components' => [
                [
                    'snapshot' => json_encode($component->snapshot),
                    'updates' => ['doesNotExist' => 'x'],
                    'calls' => [],
                ],
            ]]);

        $response->assertStatus(419);
    }

    public function test_property_not_found_exception_is_not_reported_when_debug_is_disabled()
    {
        config()->set('app.debug', false);

        $reported = [];
        app(ExceptionHandler::class)
            ->reportable(function (PublicPropertyNotFoundException $e) use (&$reported) {
                $reported[] = $e;

                return false;
            });

        app(ExceptionHandler::class)->report(new PublicPropertyNotFoundException('doesNotExist', 'test-component'));

        $this->assertEmpty($reported);
    }

    public function test_update_to_unknown_property_throws_property_not_found_when_debug_is_enabled()
    {
        config()->set('app.debug', true);
        config()->set('livewire.payload.max_nesting_depth', 10);

        $this->expectException(PublicPropertyNotFoundException::class);

        Livewire::test(TestComponent::class)->set('doesNotExist', 'x');
    }

    public function test_property_not_found_exception_is_reported_when_debug_is_enabled()
    {
        config()->set('app.debug', true);

        $reported = [];
        app(ExceptionHandler::class)
            ->reportable(function (PublicPropertyNotFoundException $e) use (&$reported) {
                $reported[] = $e;

                return false;
            });

        app(ExceptionHandler::class)->report(new PublicPropertyNotFoundException('doesNotExist', 'test-component'));

        $this->assertCount(1, $reported);
    }

    public function test_update_to_over_deep_property_path_returns_419_when_debug_is_disabled()
    {
        config()->set('app.debug', false);
        config()->set('livewire.payload.max_nesting_depth', 10);

        $component = Livewire::test(TestComponent::class);

        $response = $this->withHeaders(['X-Livewire' => 'true'])
            ->postJson(EndpointResolver::updatePath(), ['components' => [
                [
                    'snapshot' => json_encode($component->snapshot),
                    'updates' => ['data'.str_repeat('.a', 10) => 'x'],
                    'calls' => [],
                ],
            ]]);

        $response->assertStatus(419);
    }

    public function test_max_nesting_depth_exception_is_not_reported_when_debug_is_disabled()
    {
        config()->set('app.debug', false);

        $reported = [];
        app(ExceptionHandler::class)
            ->reportable(function (MaxNestingDepthExceededException $e) use (&$reported) {
                $reported[] = $e;

                return false;
            });

        app(ExceptionHandler::class)->report(new MaxNestingDepthExceededException('data', 10));

        $this->assertEmpty($reported);
    }

    public function test_update_to_over_deep_property_path_throws_max_nesting_depth_when_debug_is_enabled()
    {
        config()->set('app.debug', true);
        config()->set('livewire.payload.max_nesting_depth', 10);

        $this->expectException(MaxNestingDepthExceededException::class);

        Livewire::test(TestComponent::class)->set('data'.str_repeat('.a', 10), 'x');
    }

    public function test_max_nesting_depth_exception_is_reported_when_debug_is_enabled()
    {
        config()->set('app.debug', true);

        $reported = [];
        app(ExceptionHandler::class)
            ->reportable(function (MaxNestingDepthExceededException $e) use (&$reported) {
                $reported[] = $e;

                return false;
            });

        app(ExceptionHandler::class)->report(new MaxNestingDepthExceededException('data', 10));

        $this->assertCount(1, $reported);
    }

    public function test_shared_view_state_is_reverted_when_render_throws()
    {
        try {
            Livewire::test(new class extends Component {
                public function render()
                {
                    return '<div>{{ $undefined }}</div>';
                }
            });
        } catch (\Illuminate\View\ViewException) {}

        $this->assertNull(view()->shared('__livewire'));
        $this->assertNull(view()->shared('_instance'));
    }

    public function test_shared_view_state_is_reverted_when_island_render_throws()
    {
        $component = Livewire::test(new class extends Component {
            public bool $fail = false;

            public function breakIsland()
            {
                $this->fail = true;
                $this->skipRender();
                $this->renderIsland('foo');
            }

            public function render()
            {
                return <<<'HTML'
                <div>
                    @island(name: 'foo')
                        <div>@if ($fail) {{ $undefined }} @endif</div>
                    @endisland
                </div>
                HTML;
            }
        });

        try {
            $component->call('breakIsland');
        } catch (\Illuminate\View\ViewException) {}

        $this->assertNull(view()->shared('__livewire'));
    }

}

class BasicComponent extends TestComponent
{
    public $name;
}

class ComponentWithStringPropertiesStub extends TestComponent
{
    public $emptyString = '';
    public $oneSpace = ' ';
}

enum UnitSuit: string
{
    case Hearts = 'H';

    case Diamonds = 'D';

    case Clubs = 'C';

    case Spades = 'S';
}

class CountForm extends Form
{
    public int $count;
}

class SuitForm extends Form
{
    public UnitSuit $selected;
}
