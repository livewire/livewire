<?php

namespace Livewire\Features\SupportTesting;

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Validation\ValidationRule;
use PHPUnit\Framework\ExpectationFailedException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Illuminate\Testing\TestView;
use Livewire\Component;
use Livewire\Livewire;
use Closure;
use Tests\TestComponent;

class UnitTest extends \LegacyTests\Unit\TestCase
{
    public function test_render_assertions_follow_the_latest_request()
    {
        Livewire::test(NotificationBadgeForRenderAssertions::class)
            ->assertRenderNotSkipped()
            ->call('$refresh')
            ->assertRenderNotSkipped()
            ->dispatch('notification-read', notificationId: 999)
            ->assertRenderSkipped()
            ->assertSet('count', 1)
            ->dispatch('notification-read', notificationId: 1)
            ->assertRenderNotSkipped()
            ->assertSet('count', 0)
            ->call('renderlessAction')
            ->assertRenderSkipped()
            ->call('$refresh')
            ->assertRenderNotSkipped()
            ->call('replaceHtml')
            ->assertRenderSkipped()
            ->assertSee('Replacement');
    }

    public function test_render_skipped_assertion_fails_when_rendering_was_not_skipped()
    {
        $this->expectException(ExpectationFailedException::class);
        $this->expectExceptionMessage('Failed asserting that component rendering was skipped.');

        Livewire::test(NotificationBadgeForRenderAssertions::class)
            ->call('$refresh')
            ->assertRenderSkipped();
    }

    public function test_render_not_skipped_assertion_fails_when_rendering_was_skipped()
    {
        $this->expectException(ExpectationFailedException::class);
        $this->expectExceptionMessage('Failed asserting that component rendering was not skipped.');

        Livewire::test(NotificationBadgeForRenderAssertions::class)
            ->dispatch('notification-read', notificationId: 999)
            ->assertRenderNotSkipped();
    }

    public function test_render_skipped_assertion_does_not_pass_for_a_failed_request()
    {
        $this->expectException(ExpectationFailedException::class);

        Livewire::test(NotificationBadgeForRenderAssertions::class)
            ->call('forbidden')
            ->assertRenderSkipped();
    }

    public function test_render_not_skipped_assertion_does_not_pass_for_a_failed_request()
    {
        $this->expectException(ExpectationFailedException::class);

        Livewire::test(NotificationBadgeForRenderAssertions::class)
            ->call('forbidden')
            ->assertRenderNotSkipped();
    }

    public function test_can_assert_see_livewire_on_standard_blade_view()
    {
        Artisan::call('make:livewire', ['name' => 'foo', '--class' => true]);

        $fakeClass = new class {
            public function getContent()
            {
                return view('render-component', [
                    'component' => 'foo',
                ])->render();
            }
        };

        $testResponse = new TestResponse($fakeClass);

        $testResponse->assertSeeLivewire('foo');
    }

    public function test_can_test_component_using_magic_render()
    {
        mkdir($this->livewireViewsPath());
        file_put_contents($this->livewireViewsPath().'/foo.blade.php', <<<'PHP'
        <div>
            Im foo
        </div>
        PHP);

        mkdir($this->livewireClassesPath());
        file_put_contents($this->livewireClassesPath().'/Foo.php', <<<'PHP'
        <?php

        namespace App\Livewire;

        use Livewire\Component;

        class Foo extends Component
        {
            //
        }
        PHP);

        Livewire::test('foo')->assertSee('Im foo');
    }

    public function test_can_assert_see_livewire_on_standard_blade_view_using_class_name()
    {
        Artisan::call('make:livewire', ['name' => 'foo', '--class' => true]);

        $fakeClass = new class {
            public function getContent()
            {
                return view('render-component', [
                    'component' => 'foo',
                ])->render();
            }
        };

        $testResponse = new TestResponse($fakeClass);

        $testResponse->assertSeeLivewire(\App\Livewire\Foo::class);
    }

    public function test_assert_see_livewire_fails_when_the_component_is_not_present()
    {
        $this->expectException(ExpectationFailedException::class);

        Artisan::call('make:livewire', ['name' => 'foo', '--class' => true]);

        $fakeClass = new class {
            public function getContent()
            {
                return view('null-view')->render();
            }
        };

        $testResponse = new TestResponse($fakeClass);

        $testResponse->assertSeeLivewire('foo');
    }

    public function test_assert_see_livewire_fails_when_the_component_is_not_present_using_class_name()
    {
        $this->expectException(ExpectationFailedException::class);

        Artisan::call('make:livewire', ['name' => 'foo', '--class' => true]);

        $fakeClass = new class {
            public function getContent()
            {
                return view('null-view')->render();
            }
        };

        $testResponse = new TestResponse($fakeClass);

        $testResponse->assertSeeLivewire(\App\Livewire\Foo::class);
    }

    public function test_can_assert_dont_see_livewire_on_standard_blade_view()
    {
        $fakeClass = new class {
            public function getContent()
            {
                return view('null-view')->render();
            }
        };

        $testResponse = new TestResponse($fakeClass);

        $testResponse->assertDontSeeLivewire('foo');
    }

    public function test_assert_dont_see_livewire_fails_when_the_component_is_present()
    {
        $this->expectException(ExpectationFailedException::class);

        Artisan::call('make:livewire', ['name' => 'foo', '--class' => true]);

        $fakeClass = new class {
            public function getContent()
            {
                return view('render-component', [
                    'component' => 'foo',
                ])->render();
            }
        };

        $testResponse = new TestResponse($fakeClass);

        $testResponse->assertDontSeeLivewire('foo');
    }

    public function test_assert_dont_see_livewire_fails_when_the_component_is_present_using_class_name()
    {
        $this->expectException(ExpectationFailedException::class);

        Artisan::call('make:livewire', ['name' => 'foo', '--class' => true]);

        $fakeClass = new class {
            public function getContent()
            {
                return view('render-component', [
                    'component' => 'foo',
                ])->render();
            }
        };

        $testResponse = new TestResponse($fakeClass);

        $testResponse->assertDontSeeLivewire(\App\Livewire\Foo::class);
    }

    public function test_can_assert_dont_see_livewire_on_standard_blade_view_using_class_name()
    {
        Artisan::call('make:livewire', ['name' => 'foo', '--class' => true]);

        $fakeClass = new class {
            public function getContent()
            {
                return view('null-view')->render();
            }
        };

        $testResponse = new TestResponse($fakeClass);

        $testResponse->assertDontSeeLivewire(\App\Livewire\Foo::class);
    }

    public function test_can_assert_see_livewire_on_test_view()
    {
        Artisan::call('make:livewire', ['name' => 'foo', '--class' => true]);

        $testView = new TestView(view('render-component', [
            'component' => 'foo',
        ]));

        $testView->assertSeeLivewire('foo');
    }

    public function test_can_assert_see_livewire_on_test_view_refering_by_subfolder_without_dot_index()
    {
        Artisan::call('make:livewire', ['name' => 'bar.index', '--class' => true]);

        $testView = new TestView(view('render-component', [
            'component' => 'bar',
        ]));

        $testView->assertSeeLivewire('bar');
    }

    public function test_can_assert_dont_see_livewire_on_test_view()
    {
        Artisan::call('make:livewire', ['name' => 'foo', '--class' => true]);

        $testView = new TestView(view('null-view'));

        $testView->assertDontSeeLivewire('foo');
    }
    public function test_cant_test_non_livewire_components()
    {
        $this->expectException(\Exception::class);

        Livewire::test(\stdClass::class);
    }

    public function test_livewire_route_works_with_user_route_with_the_same_signature()
    {
        Route::get('/{param1}/{param2}', function() {
            throw new \Exception('I shouldn\'t get executed!');
        });

        Livewire::test(HasMountArguments::class, ['name' => 'foo']);

        $this->assertTrue(true);
    }

    public function test_method_accepts_arguments_to_pass_to_mount()
    {
        $component = Livewire::test(HasMountArguments::class, ['name' => 'foo']);

        $this->assertStringContainsString('foo', $component->html());
    }

    public function test_set_multiple_with_array()
    {
        Livewire::test(HasMountArguments::class, ['name' => 'foo'])
            ->set(['name' => 'bar'])
            ->assertSetStrict('name', 'bar');
    }

    public function test_set_for_backed_enums()
    {
        Livewire::test(ComponentWithEnums::class)
            ->set('backedFooBarEnum', BackedFooBarEnum::FOO->value)
            ->assertSetStrict('backedFooBarEnum', BackedFooBarEnum::FOO)
            ->set('backedFooBarEnum', BackedFooBarEnum::FOO)
            ->assertSetStrict('backedFooBarEnum', BackedFooBarEnum::FOO);
    }

    public function test_assert_set()
    {
        $component = Livewire::test(HasMountArguments::class, ['name' => 'foo'])
            ->assertSet('name', 'foo')
            ->set('name', 'info')
            ->assertSet('name', 'info')
            ->set('name', 'is_array')
            ->assertSet('name', 'is_array')
            ->set('name', 0)
            ->assertSet('name', null)
            ->assertSetStrict('name', 0)
            ->assertSet(
                'name',
                function ($propertyValue) {
                    return $propertyValue === 0;
                }
            );

        $this->expectException(\PHPUnit\Framework\ExpectationFailedException::class);

        $component->assertSetStrict('name', null);
    }

    public function test_assert_not_set()
    {
        $component = Livewire::test(HasMountArguments::class, ['name' => 'bar'])
            ->assertNotSet('name', 'foo')
            ->set('name', 100)
            ->assertNotSet('name', '1e2', true)
            ->set('name', 0)
            ->assertNotSet('name', false, true)
            ->assertNotSet('name', null, true);

        $this->expectException(\PHPUnit\Framework\ExpectationFailedException::class);

        $component->assertNotSet('name', null);
    }

    public function test_assert_set_strict()
    {
        $component = Livewire::test(HasMountArguments::class, ['name' => 'foo'])
            ->set('name', '')
            ->assertSetStrict('name', '');

        $this->expectException(\PHPUnit\Framework\ExpectationFailedException::class);

        $component->assertSetStrict('name', null);
    }

    public function test_assert_not_set_strict()
    {
        $component = Livewire::test(HasMountArguments::class, ['name' => 'bar'])
            ->set('name', '')
            ->assertNotSetStrict('name', null);

        $this->expectException(\PHPUnit\Framework\ExpectationFailedException::class);

        $component->assertNotSetStrict('name', '');
    }

    public function test_assert_snapshot_set_strict()
    {
        $component = Livewire::test(HasMountArguments::class, ['name' => 'foo'])
            ->set('name', '')
            ->assertSnapshotSetStrict('name', '');

        $this->expectException(\PHPUnit\Framework\ExpectationFailedException::class);

        $component->assertSnapshotSetStrict('name', null);
    }

    public function test_assert_snapshot_not_set_strict()
    {
        $component = Livewire::test(HasMountArguments::class, ['name' => 'foo'])
            ->set('name', '')
            ->assertSnapshotNotSetStrict('name', null);

        $this->expectException(\PHPUnit\Framework\ExpectationFailedException::class);

        $component->assertSnapshotNotSetStrict('name', '');
    }

    public function test_assert_count()
    {
        Livewire::test(HasMountArgumentsButDoesntPassThemToBladeView::class, ['name' => ['foo']])
            ->assertCount('name', 1)
            ->set('name', ['foo', 'bar'])
            ->assertCount('name', 2)
            ->set('name', ['foo', 'bar', 'baz'])
            ->assertCount('name', 3)
            ->set('name', [])
            ->assertCount('name', 0);
    }

    public function test_assert_see()
    {
        Livewire::test(HasMountArguments::class, ['name' => 'should see me'])
            ->assertSee('should see me');
    }

    public function test_assert_see_unescaped()
    {
        Livewire::test(HasHtml::class)
                ->assertSee('<p style', false);
    }

    public function test_assert_see_multiple()
    {
        Livewire::test(HasMountArguments::class, ['name' => 'should see me'])
            ->assertSee(['should', 'see', 'me']);
    }

    public function test_assert_see_html()
    {
        Livewire::test(HasHtml::class)
            ->assertSeeHtml('<p style="display: none">Hello HTML</p>');
    }

    public function test_assert_dont_see_html()
    {
        Livewire::test(HasHtml::class)
            ->assertDontSeeHtml('<span style="display: none">Hello HTML</span>');
    }

    public function test_assert_dont_see()
    {
        Livewire::test(HasMountArguments::class, ['name' => 'should see me'])
            ->assertDontSee('no one should see this');
    }

    public function test_assert_dont_see_unescaped()
    {
        Livewire::test(HasHtml::class)
                ->assertDontSee('<span>', false);
    }

    public function test_assert_dont_see_multiple()
    {
        Livewire::test(HasMountArguments::class, ['name' => 'should see me'])
            ->assertDontSee(['nobody', 'really', 'knows']);
    }

    public function test_assert_see_doesnt_include_wire_id_and_wire_data_attribute()
    {
        /*
        * See for more info: https://github.com/calebporzio/livewire/issues/62
        * Regex test: https://regex101.com/r/UhjREC/2/
        */
        Livewire::test(HasMountArgumentsButDoesntPassThemToBladeView::class, ['name' => 'shouldnt see me'])
            ->assertDontSee('shouldnt see me');
    }

    public function test_assert_dispatched()
    {
        Livewire::test(DispatchesEventsComponentStub::class)
            ->call('dispatchFoo')
            ->assertDispatched('foo')
            ->call('dispatchFooWithParam', 'bar')
            ->assertDispatched('foo', 'bar')
            ->call('dispatchFooWithParam', 'info')
            ->assertDispatched('foo', 'info')
            ->call('dispatchFooWithParam', 'last')
            ->assertDispatched('foo', 'last')
            ->call('dispatchFooWithParam', 'retry')
            ->assertDispatched('foo', 'retry')
            ->call('dispatchFooWithParam', 'baz')
            ->assertDispatched('foo', function ($event, $params) {
                return $event === 'foo' && $params === ['baz'];
            });
    }

    public function test_assert_dispatched_to()
    {
        Livewire::component('some-component', SomeComponentStub::class);

        Livewire::test(DispatchesEventsComponentStub::class)
            ->call('dispatchFooToSomeComponent')
            ->assertDispatchedTo('some-component', 'foo')
            ->call('dispatchFooToAComponentAsAModel')
            ->assertDispatchedTo(ComponentWhichReceivesEvent::class, 'foo')
            ->call('dispatchFooToSomeComponentWithParam', 'bar')
            ->assertDispatchedTo('some-component', 'foo', 'bar')
            ->call('dispatchFooToSomeComponentWithParam', 'bar')
            ->assertDispatchedTo('some-component','foo', function ($event, $params) {
                return $event === 'foo' && $params === ['bar'];
            })
        ;
    }

    public function test_assert_not_dispatched()
    {
        Livewire::test(DispatchesEventsComponentStub::class)
            ->assertNotDispatched('foo')
            ->call('dispatchFoo')
            ->assertNotDispatched('bar')
            ->call('dispatchFooWithParam', 'not-bar')
            ->assertNotDispatched('foo', 'bar')
            ->call('dispatchFooWithParam', 'foo')
            ->assertNotDispatched('bar', 'foo')
            ->call('dispatchFooWithParam', 'baz')
            ->assertNotDispatched('bar', function ($event, $params) {
                return $event !== 'bar' && $params === ['baz'];
            })
            ->call('dispatchFooWithParam', 'baz')
            ->assertNotDispatched('foo', function ($event, $params) {
                return $event !== 'foo' && $params !== ['bar'];
            });
    }

    public function test_assert_has_errors()
    {
        Livewire::test(ValidatesDataWithSubmitStub::class)
            ->call('submit')
            ->assertHasErrors()
            ->assertHasErrors('foo')
            ->assertHasErrors(['foo'])
            ->assertHasErrors(['foo' => 'required'])
            ->assertHasErrors(['foo' => 'The foo field is required.'])
            ->assertHasErrors(['foo' => 'required', 'bar' => 'required'])
            ->assertHasErrors(['foo' => 'The foo field is required.', 'bar' => 'The bar field is required.'])
            ->assertHasErrors(['foo' => ['The foo field is required.'], 'bar' => ['The bar field is required.']])
            ->assertHasErrors(['foo' => function ($rules, $messages) {
                return in_array('required', $rules) && in_array('The foo field is required.', $messages);
            }])
        ;
    }

    public function test_assert_has_errors_with_validation_class()
    {
        Livewire::test(ValidatesDataWithCustomRuleStub::class)
            ->call('submit')
            ->assertHasErrors()
            ->assertHasErrors('foo')
            ->assertHasErrors(['foo'])
            ->assertHasErrors(['foo' => CustomValidationRule::class])
            ->assertHasErrors(['foo' => 'My custom message'])
            ->assertHasErrors(['foo' => function ($rules, $messages) {
                return in_array(CustomValidationRule::class, $rules) && in_array('My custom message', $messages);
            }])
            ->set('foo', true)
            ->call('submit')
            ->assertHasNoErrors()
            ->assertHasNoErrors('foo')
            ->assertHasNoErrors(['foo'])
            ->assertHasNoErrors(['foo' => CustomValidationRule::class])
            ->assertHasNoErrors(['foo' => 'My custom message'])
        ;
    }

    public function test_assert_has_error_with_manually_added_error()
    {
        Livewire::test(ValidatesDataWithSubmitStub::class)
            ->call('manuallyAddError')
            ->assertHasErrors('bob');
    }

    public function test_assert_has_error_with_submit_validation()
    {
        Livewire::test(ValidatesDataWithSubmitStub::class)
            ->call('submit')
            ->assertHasErrors('foo')
            ->assertHasErrors(['foo', 'bar'])
            ->assertHasErrors([
                'foo' => ['required'],
                'bar' => ['required'],
            ]);
    }

    public function test_assert_has_error_with_real_time_validation()
    {
        Livewire::test(ValidatesDataWithRealTimeStub::class)
            // ->set('foo', 'bar-baz')
            // ->assertHasNoErrors()
            ->set('foo', 'bar')
            ->assertHasErrors('foo')
            ->assertHasNoErrors('bar')
            ->assertHasErrors(['foo'])
            ->assertHasErrors([
                'foo' => ['min'],
            ])
            ->assertHasNoErrors([
                'foo' => ['required'],
            ])
            ->set('bar', '')
            ->assertHasErrors(['foo', 'bar']);
    }

    public function test_it_ignores_rules_with_params()
    {
        Livewire::test(ValidatesDataWithRulesHasParams::class)
            ->call('submit')
            ->assertHasErrors(['foo' => 'min'])
            ->assertHasErrors(['foo' => 'min:2'])
            ->set('foo', 'FOO')
            ->assertHasNoErrors(['foo' => 'min'])
            ->assertHasNoErrors(['foo' => 'min:2']);
    }

    public function test_assert_response_of_calling_method()
    {
        Livewire::test(ComponentWithMethodThatReturnsData::class)
            ->call('foo')
            ->assertReturned('bar')
            ->assertReturned(fn ($data) => $data === 'bar');
    }

    public function test_type_errors_thrown_from_component_actions_are_rethrown()
    {
        config()->set('app.debug', false);

        $this->expectException(\TypeError::class);
        $this->expectExceptionMessage('array_merge(): Argument #1 must be of type array, Illuminate\\Support\\Collection given');

        Livewire::test(ComponentWithActionThatThrowsTypeError::class)
            ->call('save');
    }

    public function test_type_errors_thrown_while_binding_component_action_parameters_are_rethrown()
    {
        config()->set('app.debug', false);

        $this->expectException(\TypeError::class);
        $this->expectExceptionMessage('must be of type array, string given');

        Livewire::test(ComponentWithActionThatThrowsTypeError::class)
            ->call('saveItems', 'not-an-array');
    }

    public function test_exception_handling_and_middleware_are_restored_after_component_exceptions()
    {
        config()->set('app.debug', false);

        $cachedHandler = app(ExceptionHandler::class);
        $cachedShouldSkipMiddleware = app()->shouldSkipMiddleware();

        try {
            Livewire::test(ComponentWithActionThatThrowsTypeError::class)
                ->call('save');

            $this->fail('The component TypeError was not rethrown.');
        } catch (\TypeError $e) {
            $this->assertStringContainsString('array_merge()', $e->getMessage());
        }

        $this->assertSame($cachedHandler, app(ExceptionHandler::class));
        $this->assertSame($cachedShouldSkipMiddleware, app()->shouldSkipMiddleware());

        Livewire::test(ComponentWithMethodThatReturnsData::class)
            ->call('foo')
            ->assertReturned('bar');
    }

    public function test_can_set_cookies_for_use_with_testing()
    {
        // Test both the `withCookies` and `withCookie` methods that Laravel normally provides
        Livewire::withCookies(['colour' => 'blue'])
            ->withCookie('name', 'Taylor')
            ->test(new class extends TestComponent {
                public $colourCookie = '';
                public $nameCookie = '';
                public function mount()
                {
                    $this->colourCookie = request()->cookie('colour');
                    $this->nameCookie = request()->cookie('name');
                }
            })
            ->assertSetStrict('colourCookie', 'blue')
            ->assertSetStrict('nameCookie', 'Taylor')
            ;
    }

    public function test_can_set_headers_for_use_with_testing()
    {
        Livewire::withHeaders(['colour' => 'blue', 'name' => 'Taylor'])
            ->test(new class extends TestComponent {
                public $colourHeader = '';
                public $nameHeader = '';
                public function mount()
                {
                    $this->colourHeader = request()->header('colour');
                    $this->nameHeader = request()->header('name');
                }
            })
            ->assertSetStrict('colourHeader', 'blue')
            ->assertSetStrict('nameHeader', 'Taylor')
            ;
    }

    public function test_can_set_cookies_and_use_it_for_testing_subsequent_request()
    {
        // Test both the `withCookies` and `withCookie` methods that Laravel normally provides
        Livewire::withCookies(['colour' => 'blue'])->withCookie('name', 'Taylor')
            ->test(new class extends TestComponent {
                public $colourCookie = '';
                public $nameCookie = '';

                public function setTheCookies()
                {
                    $this->colourCookie = request()->cookie('colour');
                    $this->nameCookie = request()->cookie('name');
                }
            })
            ->call('setTheCookies')
            ->assertSetStrict('colourCookie', 'blue')
            ->assertSetStrict('nameCookie', 'Taylor');
    }

    public function test_testing_does_not_create_dynamic_properties_on_test_response()
    {
        $previousHandler = set_error_handler(function ($level, $message, $file, $line) use (&$previousHandler) {
            if ($level === E_DEPRECATED && str_contains($message, 'Creation of dynamic property')) {
                throw new \ErrorException($message, 0, $level, $file, $line);
            }

            return $previousHandler ? $previousHandler($level, $message, $file, $line) : false;
        });

        try {
            Livewire::test(HasMountArguments::class, ['name' => 'foo'])
                ->assertSee('foo')
                ->set('name', 'bar')
                ->assertSee('bar');
        } finally {
            restore_error_handler();
        }
    }

    public function test_compiler_cache_directory_is_synced_during_parallel_test_set_up()
    {
        // Regression test for https://github.com/livewire/livewire/issues/10262.
        // Resolve the singleton at one path (freezing it), then change config
        // and confirm the SupportTesting hook patches the cache directory back
        // in line with the new config when ParallelTesting fires its callbacks.
        $oldPath = sys_get_temp_dir() . '/before-parallel-' . uniqid();
        config()->set('view.compiled', $oldPath);

        $compiler = app('livewire.compiler');

        $this->assertSame($oldPath . '/livewire', $compiler->cacheManager->cacheDirectory);

        $newPath = sys_get_temp_dir() . '/test_5-' . uniqid();
        config()->set('view.compiled', $newPath);

        // ParallelTesting only fires setUpTestCase callbacks when actually
        // running in parallel, so fake the env vars that signal parallel mode.
        $_SERVER['LARAVEL_PARALLEL_TESTING'] = 1;
        $_SERVER['TEST_TOKEN'] = 5;

        try {
            \Illuminate\Support\Facades\ParallelTesting::callSetUpTestCaseCallbacks($this);
        } finally {
            unset($_SERVER['LARAVEL_PARALLEL_TESTING'], $_SERVER['TEST_TOKEN']);
        }

        // Follows whatever config('view.compiled') ended up as; on Laravel 12+
        // the `TestViews` trait appends another `/test_<token>` segment, but we
        // only care that the cache directory was synced to current config.
        $this->assertSame(
            rtrim(config('view.compiled'), '/\\') . '/livewire',
            $compiler->cacheManager->cacheDirectory,
        );
        $this->assertNotSame($oldPath . '/livewire', $compiler->cacheManager->cacheDirectory);
    }
}

class HasMountArguments extends Component
{
    public $name;

    public function mount($name)
    {
        $this->name = $name;
    }

    public function render()
    {
        return app('view')->make('show-name-with-this');
    }
}

class HasHtml extends Component
{
    public function render()
    {
        return '<div><p style="display: none">Hello HTML</p></div>';
    }
}

class SomeComponentStub extends TestComponent
{
}

class HasMountArgumentsButDoesntPassThemToBladeView extends TestComponent
{
    public $name;

    public function mount($name)
    {
        $this->name = $name;
    }
}

class DispatchesEventsComponentStub extends TestComponent
{
    public function dispatchFoo()
    {
        $this->dispatch('foo');
    }

    public function dispatchFooWithParam($param)
    {
        $this->dispatch('foo', $param);
    }

    public function dispatchFooToSomeComponent()
    {
        $this->dispatch('foo')->to('some-component');
    }

    public function dispatchFooToSomeComponentWithParam($param)
    {
        $this->dispatch('foo', $param)->to('some-component');
    }

    public function dispatchFooToAComponentAsAModel()
    {
        $this->dispatch('foo')->to(ComponentWhichReceivesEvent::class);
    }
}

class CustomValidationRule implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === false) {
            $fail('My custom message');
        }
    }
}

class ValidatesDataWithCustomRuleStub extends TestComponent
{
    public bool $foo = false;

    public function submit()
    {
        $this->validate([
            'foo' => new CustomValidationRule,
        ]);
    }
}

class ValidatesDataWithSubmitStub extends TestComponent
{
    public $foo;
    public $bar;

    public function submit()
    {
        $this->validate([
            'foo' => 'required',
            'bar' => 'required',
        ]);
    }

    public function manuallyAddError()
    {
        $this->addError('bob', 'lob');
    }
}

class ValidatesDataWithRealTimeStub extends TestComponent
{
    public $foo;
    public $bar;

    public function updated($field)
    {
        $this->validateOnly($field, [
            'foo' => 'required|min:6',
            'bar' => 'required',
        ]);
    }
}

class ValidatesDataWithRulesHasParams extends TestComponent
{
    public $foo, $bar;

    public function submit()
    {
        $this->validate([
            'foo' => 'string|min:2',
        ]);
    }
}

class ComponentWhichReceivesEvent extends Component
{
}

class ComponentWithMethodThatReturnsData extends TestComponent
{
    public function foo()
    {
        return 'bar';
    }
}

class ComponentWithActionThatThrowsTypeError extends TestComponent
{
    public function save()
    {
        array_merge(collect(), []);
    }

    public function saveItems(array $items)
    {
    }
}

class ComponentWithEnums extends TestComponent
{
    public BackedFooBarEnum $backedFooBarEnum;
}

enum BackedFooBarEnum : string
{
    case FOO = 'foo';
    case BAR = 'bar';
}

class NotificationBadgeForRenderAssertions extends TestComponent
{
    public $notificationId = 1;
    public $count = 1;

    #[\Livewire\Attributes\On('notification-read')]
    public function markAsRead($notificationId)
    {
        if ($notificationId !== $this->notificationId) {
            $this->skipRender();
            return;
        }

        $this->count = 0;
    }

    #[\Livewire\Attributes\Renderless]
    public function renderlessAction() {}

    public function replaceHtml()
    {
        $this->skipRender('<div>Replacement</div>');
    }

    public function forbidden()
    {
        abort(403);
    }
}
