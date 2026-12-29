<?php

namespace Livewire\Features\SupportWireLoading;

use Livewire\Component;
use Livewire\Form;
use Livewire\Livewire;

class BrowserTest extends \Tests\BrowserTestCase
{
    public function setUp(): void
    {
        parent::setUp();

        @unlink(static::releasedRequestFile());
        @unlink(static::heldRequestsFile());
    }

    // Some tests below hold their Livewire request open on the server until the test releases it, so loading states are
    // asserted while a request is known to be in flight instead of racing a fixed sleep against Dusk's own timing...
    public static function holdRequestUntilReleased()
    {
        file_put_contents(static::heldRequestsFile(), "held\n", FILE_APPEND | LOCK_EX);

        // Give up eventually so a request that is never released can't block the test server forever...
        $giveUpAt = microtime(true) + 10;

        // Each release lets exactly one held request through...
        while (! @unlink(static::releasedRequestFile()) && microtime(true) < $giveUpAt) {
            usleep(10 * 1000);
        }
    }

    public static function releaseHeldRequest()
    {
        // Not touch(): the held request may delete the file between touch()'s create and its timestamp update...
        file_put_contents(static::releasedRequestFile(), '');
    }

    public static function heldRequestCount()
    {
        return count(@file(static::heldRequestsFile()) ?: []);
    }

    protected static function releasedRequestFile()
    {
        return sys_get_temp_dir().'/livewire-wire-loading-released-request';
    }

    protected static function heldRequestsFile()
    {
        return sys_get_temp_dir().'/livewire-wire-loading-held-requests';
    }

    function test_can_wire_target_to_a_form_object_property()
    {
        Livewire::visit(new class extends Component {
            public PostFormStub $form;

            public $localText = '';

            public function updating() {
                // Need to delay the update so that Dusk can catch the loading state change in the DOM.
                usleep(500000);
            }

            public function render() {
                return <<<'HTML'
                    <div>
                        <section>
                            <span
                                wire:loading.remove
                                wire:target="localText">
                                Loaded localText...
                            </span>
                            <span
                                wire:loading
                                wire:target="localText"
                            >
                                Loading localText...
                            </span>
                            <input type="text" dusk="localInput" wire:model.live.debounce.100ms="localText">
                            {{ $localText }}
                        </section>
                        <section>
                            <span
                                wire:loading.remove
                                wire:target="form.text">
                                Loaded form.text...
                            </span>
                            <span
                                wire:loading
                                wire:target="form.text"
                            >
                                Loading form.text...
                            </span>
                            <input type="text" dusk="formInput" wire:model.live.debounce.100ms="form.text">
                            {{ $form->text }}
                        </section>
                    </div>
                HTML;
            }
        })
        ->waitForText('Loaded localText')
        ->assertSee('Loaded localText')
        ->type('@localInput', 'Text')
        ->waitUntilMissingText('Loaded localText')
        ->assertDontSee('Loaded localText')
        ->waitForText('Loaded localText')
        ->assertSee('Loaded localText')

        ->waitForText('Loaded form.text')
        ->assertSee('Loaded form.text')
        ->type('@formInput', 'Text')
        ->waitUntilMissingText('Loaded form.text')
        ->assertDontSee('Loaded form.text')
        ->waitForText('Loaded form.text')
        ->assertSee('Loaded form.text')
        ;
    }

    function test_wire_loading_remove_works_with_renderless_methods()
    {
        Livewire::visit(new class extends Component {
            #[\Livewire\Attributes\Renderless]
            public function doSomething() {
                // Need to delay the update so that Dusk can catch the loading state change in the DOM.
                usleep(500000);
            }

            public function render() {
                return <<<'HTML'
                    <div>
                        <button wire:click="doSomething" dusk="button">
                            <span wire:loading.remove>Do something</span>
                            <span wire:loading>...</span>
                        </button>
                    </div>
                HTML;
            }
        })
        ->waitForText('Do something')
        ->click('@button')
        ->waitForText('...')
        ->assertDontSee('Do something')
        ->waitForText('Do something')
        ->assertDontSee('...')
        ;
    }

    function test_wire_loading_attr_restores_existing_attribute_after_renderless_action()
    {
        Livewire::visit(new class extends Component {
            public bool $disabled = true;

            #[\Livewire\Attributes\Renderless]
            public function renderlessAction() {
                usleep(250000);
            }

            public function render() {
                return <<<'HTML'
                    <div>
                        <button type="button" wire:click="renderlessAction" dusk="renderless">
                            Renderless action
                        </button>

                        <button
                            type="button"
                            x-bind:disabled="$wire.$get('disabled')"
                            wire:loading.attr="disabled"
                            dusk="target">
                            Target
                        </button>
                    </div>
                HTML;
            }
        })
        ->waitUntil('document.querySelector(\'[dusk="target"]\').disabled === true')
        ->waitForLivewire()->click('@renderless')
        ->assertScript('document.querySelector(\'[dusk="target"]\').disabled', true)
        ;
    }

    function test_wire_loading_class_restores_existing_class_state_after_renderless_action()
    {
        Livewire::visit(new class extends Component {
            #[\Livewire\Attributes\Renderless]
            public function renderlessAction() {
                usleep(250000);
            }

            public function render() {
                return <<<'HTML'
                    <div>
                        <button type="button" wire:click="renderlessAction" dusk="renderless">
                            Renderless action
                        </button>

                        <div
                            class="existing"
                            wire:loading.class="existing added"
                            dusk="add">
                            Add classes
                        </div>

                        <div
                            class="existing"
                            wire:loading.class.remove="existing absent"
                            dusk="remove">
                            Remove classes
                        </div>
                    </div>
                HTML;
            }
        })
        ->assertHasClass('@add', 'existing')
        ->assertScript('document.querySelector(\'[dusk="add"]\').classList.contains(\'added\')', false)
        ->assertHasClass('@remove', 'existing')
        ->assertScript('document.querySelector(\'[dusk="remove"]\').classList.contains(\'absent\')', false)
        ->waitForLivewire()->click('@renderless')
        ->assertHasClass('@add', 'existing')
        ->assertScript('document.querySelector(\'[dusk="add"]\').classList.contains(\'added\')', false)
        ->assertHasClass('@remove', 'existing')
        ->assertScript('document.querySelector(\'[dusk="remove"]\').classList.contains(\'absent\')', false)
        ;
    }

    function test_wire_loading_attr_restores_after_all_overlapping_requests_finish()
    {
        Livewire::visit(new class extends Component {
            #[\Livewire\Attributes\Renderless]
            public function slowAction() {
                usleep(500000);

                $this->dispatch('slow-finished');
            }

            #[\Livewire\Attributes\Renderless]
            public function fastAction() {
                usleep(100000);

                $this->dispatch('fast-finished');
            }

            public function render() {
                return <<<'HTML'
                    <div
                        x-data="{ fastFinished: false, slowFinished: false }"
                        x-on:fast-finished.window="fastFinished = true"
                        x-on:slow-finished.window="slowFinished = true"
                    >
                        <button type="button" wire:click.async="slowAction" dusk="slow">
                            Slow action
                        </button>

                        <button type="button" wire:click.async="fastAction" dusk="fast">
                            Fast action
                        </button>

                        <button type="button" wire:loading.attr="disabled" dusk="target">
                            Target
                        </button>

                        <span x-show="fastFinished">Fast finished</span>
                        <span x-show="slowFinished">Slow finished</span>
                    </div>
                HTML;
            }
        })
        ->waitForLivewireToLoad()
        ->assertAttributeMissing('@target', 'disabled')
        ->click('@fast')
        ->click('@slow')
        ->waitForText('Fast finished')
        ->assertAttribute('@target', 'disabled', 'true')
        ->waitForText('Slow finished')
        ->assertAttributeMissing('@target', 'disabled')
        ;
    }

    function test_wire_loading_delay_restores_after_all_overlapping_requests_finish()
    {
        Livewire::visit(new class extends Component {
            #[\Livewire\Attributes\Renderless]
            public function slowAction() {
                usleep(500000);

                $this->dispatch('slow-finished');
            }

            #[\Livewire\Attributes\Renderless]
            public function fastAction() {
                usleep(100000);

                $this->dispatch('fast-finished');
            }

            public function render() {
                return <<<'HTML'
                    <div
                        x-data="{ fastFinished: false, slowFinished: false }"
                        x-on:fast-finished.window="fastFinished = true"
                        x-on:slow-finished.window="slowFinished = true"
                    >
                        <button type="button" wire:click.async="slowAction" dusk="slow">
                            Slow action
                        </button>

                        <button type="button" wire:click.async="fastAction" dusk="fast">
                            Fast action
                        </button>

                        <button type="button" wire:loading.delay.shortest.attr="disabled" dusk="target">
                            Target
                        </button>

                        <span x-show="fastFinished">Fast finished</span>
                        <span x-show="slowFinished">Slow finished</span>
                    </div>
                HTML;
            }
        })
        ->waitForLivewireToLoad()
        ->assertAttributeMissing('@target', 'disabled')
        ->click('@fast')
        ->click('@slow')
        ->waitForText('Fast finished')
        ->assertAttribute('@target', 'disabled', 'true')
        ->waitForText('Slow finished')
        ->assertAttributeMissing('@target', 'disabled')
        ;
    }

    function test_wire_loading_attr_doesnt_conflict_with_exist_one()
    {
        Livewire::visit(new class extends Component {
            public $localText = '';

            public function updating() {
                // Need to delay the update so that Dusk can catch the loading state change in the DOM.
                usleep(250000);
            }

            public function render() {
                return <<<'HTML'
                    <div>
                        <section>
                            <button
                                disabled
                                dusk="button"
                                wire:loading.attr="disabled"
                                wire:target="localText">
                                Submit
                            </button>
                            <input type="text" dusk="localInput" wire:model.live.debounce.100ms="localText">
                            {{ $localText }}
                        </section>
                    </div>
                HTML;
            }
        })
        ->waitForText('Submit')
        ->assertSee('Submit')
        ->assertAttribute('@button', 'disabled', 'true')
        ->type('@localInput', 'Text')
        ->assertAttribute('@button', 'disabled', 'true')
        ->waitForText('Text')
        ->assertAttribute('@button', 'disabled', 'true')
        ;
    }

    function test_wire_loading_delay_is_removed_after_being_triggered_once()
    {
        /**
         * The (broken) scenario:
         *   - first request takes LONGER than the wire:loading.delay, so the loader shows (and hides) once
         *   - second request takes SHORTER than the wire:loading.delay, the loader shows, but never hides
         */
        Livewire::visit(new class extends Component {
            public $stuff;

            public $count = 0;

            public function updating() {
                // Need to delay the update, but only on the first request
                if ($this->count === 0) {
                    usleep(500000);
                }

                $this->count++;
            }


            public function render() {
                return <<<'HTML'
                    <div>
                        <div wire:loading.delay>
                            <span>Loading...</span>
                        </div>
                        <input wire:model.live="stuff" dusk="input" type="text">
                    </div>
                HTML;
            }
        })
        ->type('@input', 'Hello Caleb')
        ->waitForText('Loading...')
        ->assertSee('Loading...')
        ->waitUntilMissingText('Loading...')
        ->assertDontSee('Loading...')
        ->type('@input', 'Bye Caleb')
        ->pause(500) // wait for the loader to show when it shouldn't (second request is fast)
        ->assertDontSee('Loading...')
        ;
    }

	function test_wire_loading_targets_single_correct_element()
    {
		/*
		 * Previously
		 */
        Livewire::visit(new class extends Component {

			public $myModel;

			public function mount()
			{
				$this->myModel = [
					'prop' => 'one',
					'prop2' => 'two',
				];
			}

			public function updating() {
                // Need to delay the update so that Dusk can catch the loading state change in the DOM.
                sleep(2);
            }

			public function render()
			{
			    return <<<'HTML'
                <div>
                	<input type="text" wire:model.live="myModel.prop" dusk="input">
                	<div wire:loading wire:target="myModel.prop">Loading "prop"...</div>
                	<input type="text" wire:model.live="myModel.prop2" dusk="input2">
                	<div wire:loading wire:target="myModel.prop2">Loading "prop2"...</div>
                	<div wire:loading wire:target="myModel">Loading "myModel"...</div>
                </div>
                HTML;
            }

        })
        ->type('@input', 'Foo')
		->waitForText('Loading "prop"...')
        ->assertSee('Loading "prop"...')
        ->assertSee('Loading "myModel"...')
        ->assertDontSee('Loading "prop2"...')

        ->waitUntilMissingText('Loading "prop"...')

        ->type('@input2', 'Hello Caleb')
		->waitForText('Loading "prop2"...')
        ->assertSee('Loading "prop2"...')
        ->assertSee('Loading "myModel"...')
        ->assertDontSee('Loading "prop"...')
        ;
    }

    function test_inverted_wire_target_hides_loading_for_specified_action()
    {
        Livewire::visit(new class extends Component {

            public function render()
            {
                return <<<'HTML'
                    <div>
                        <button wire:click="process1Function" dusk="process1Button">Process 1</button>
                        <button wire:click="process2Function" dusk="process2Button">Process 2</button>
                        <button wire:click="resetFunction" dusk="resetButton">Reset</button>
                        <div wire:loading wire:target.except="process1Function, process2Function" dusk="loadingIndicator">
                            Waiting to process...
                        </div>
                        <div wire:loading wire:target.except="resetFunction" dusk="loadingIndicator2">
                            Processing...
                        </div>
                    </div>
                HTML;
            }

            public function process1Function()
            {
                usleep(500000); // Simulate some processing time.
            }

            public function process2Function()
            {
                usleep(500000); // Simulate some processing time.
            }

            public function resetFunction()
            {
                usleep(500000); // Simulate reset time.
            }
        })
        ->press('@resetButton')
        ->waitForText('Waiting to process...')
        ->assertSee('Waiting to process...')
        ->assertDontSee('Processing...')
        ->waitUntilMissingText('Waiting to process...')
        ->press('@process1Button')
        ->pause(250)
        ->assertDontSee('Waiting to process...')
        ->assertSee('Processing...')
        ->press('@resetButton')
        ->waitForText('Waiting to process...')
        ->assertSee('Waiting to process...')
        ->waitUntilMissingText('Waiting to process...')
        ->press('@process2Button')
        ->pause(250)
        ->assertDontSee('Waiting to process...')
        ->assertSee('Processing...')
        ;
    }

    function test_wire_target_works_with_multiple_function_including_multiple_params()
    {
        Livewire::visit(new class extends Component {

            public function render()
            {
                return <<<'HTML'
                    <div>
                        <button wire:click="processFunction('1', 2)" dusk="process1Button">Process 1 and 2</button>
                        <button wire:click="processFunction('3', 4)" dusk="process2Button">Process 3 adn 4</button>
                        <button wire:click="resetFunction" dusk="resetButton">Reset</button>
                        <div wire:loading wire:target="resetFunction" dusk="loadingIndicator">
                            Waiting to process...
                        </div>
                        <div wire:loading wire:target="processFunction('1', 2), processFunction('3', 4)" dusk="loadingIndicator2">
                            Processing...
                        </div>
                    </div>
                HTML;
            }

            public function processFunction(string $value)
            {
                usleep(500000); // Simulate some processing time.
            }
            public function resetFunction()
            {
                usleep(500000); // Simulate reset time.
            }
        })
            ->press('@resetButton')
            ->pause(250)
            ->waitForText('Waiting to process...')
            ->assertSee('Waiting to process...')
            ->assertDontSee('Processing...')
            ->waitUntilMissingText('Waiting to process...')
            ->press('@process1Button')
            ->pause(250)
            ->assertDontSee('Waiting to process...')
            ->assertSee('Processing...')
            ->press('@resetButton')
            ->waitForText('Waiting to process...')
            ->assertSee('Waiting to process...')
            ->waitUntilMissingText('Waiting to process...')
            ->press('@process2Button')
            ->pause(250)
            ->assertDontSee('Waiting to process...')
            ->assertSee('Processing...')
        ;
    }

    function test_wire_target_works_with_multiple_function_multiple_params_using_js_helper()
    {
        Livewire::visit(new class extends Component {
            public function mountAction(string $action, array $params = [], array $context = [])
            {
                usleep(500000); // Simulate some processing time.
            }

            public function render()
            {
                return <<<'HTML'
                    <div>
                        <button wire:click="mountAction('add', {{ \Illuminate\Support\Js::from(['block' => 'name']) }}, { schemaComponent: 'tableFiltersForm.queryBuilder.rules' })" dusk="mountButton">Mount</button>
                        <div wire:loading wire:target="mountAction('add', {{ \Illuminate\Support\Js::from(['block' => 'name']) }}, { schemaComponent: 'tableFiltersForm.queryBuilder.rules' })">
                            Mounting...
                        </div>
                    </div>
                    HTML;
            }
        })
            ->assertDontSee('Mounting...')
            ->press('@mountButton')
            ->waitForText('Mounting...')
            ->assertSee('Mounting...')
            ->pause(400)
            ->waitUntilMissingText('Mounting...')
            ->assertDontSee('Mounting...')
        ;
    }

    function test_wire_target_works_with_function_JSONparse_params()
    {
        Livewire::visit(new class extends Component {

            public function render()
            {
                return <<<'HTML'
                    <div>
                        <button wire:click="processFunction(@js(['bar' => 'baz']))" dusk="processButton">Process</button>
                        <button wire:click="resetFunction" dusk="resetButton">Reset</button>
                        <div wire:loading wire:target="resetFunction" dusk="loadingIndicator">
                            Waiting to process...
                        </div>
                        <div wire:loading wire:target="processFunction" dusk="loadingIndicator2">
                            Processing...
                        </div>
                    </div>
                HTML;
            }

            public function processFunction(mixed $value)
            {
                usleep(500000); // Simulate some processing time.
            }
            public function resetFunction()
            {
                usleep(500000); // Simulate reset time.
            }
        })
            ->press('@resetButton')
            ->pause(250)
            ->waitForText('Waiting to process...')
            ->assertSee('Waiting to process...')
            ->assertDontSee('Processing...')
            ->waitUntilMissingText('Waiting to process...')
            ->press('@processButton')
            ->pause(250)
            ->assertDontSee('Waiting to process...')
            ->assertSee('Processing...')
        ;
    }

    /**
    function test_inverted_wire_target_hides_loading_for_file_upload()
    {
        Storage::persistentFake('tmp-for-tests');
        Livewire::visit(new class extends Component {
            use WithFileUploads;

            public $file1, $file2;

            public function render()
            {
                return <<<'HTML'
                    <div>
                        <input type="file" wire:model="file1" dusk="file1Input">
                        <input type="file" wire:model="file2" dusk="file2Input">
                        <button wire:click="resetFunction" dusk="resetButton">Reset</button>
                        <div wire:loading wire:target.except="file1" dusk="loadingIndicator">
                            Waiting to process...
                        </div>
                    </div>
                HTML;
            }

            public function resetFunction()
            {
                usleep(500000); // Simulate reset time.
            }
        })
        ->pause(10000000)
        ->press('@resetButton')
        ->waitForText('Waiting to process...')
        ->assertSee('Waiting to process...')
        ->waitUntilMissingText('Waiting to process...')
        ->attach('@file1Input', __DIR__ . '/browser_test_image.png')
        ->assertDontSee('Waiting to process...')
        ->attach('@file2Input', __DIR__ . '/browser_test_image.png')
        ->waitForText('Waiting to process...')
        ->assertSee('Waiting to process...')
        ;
    }
    */

	function test_wire_loading_doesnt_error_when_class_contains_two_consecutive_spaces()
    {
        Livewire::visit(new class extends Component {

			public $myModel;

			public function mount()
			{
				$this->myModel = [
					'prop' => 'one',
				];
			}

			public function updating() {
                // Need to delay the update so that Dusk can catch the loading state change in the DOM.
                sleep(2);
            }

			public function render()
			{
			    return <<<'HTML'
                <div>
                	<input type="text" wire:model.live="myModel.prop" dusk="input">
                	<div wire:loading.class="foo  bar" wire:target="myModel.prop">{{ $myModel['prop'] }}</div>
                </div>
                HTML;
            }

        })
        ->type('@input', 'Foo')
		->waitForText('Foo')
        ->assertSee('Foo')
        ;
    }

    function test_wire_loading_targets_exclude_wire_navigate()
    {
        Livewire::visit(new class extends Component {
            public function hydrate()
            {
                sleep(1);
            }

            public function render()
            {
                return <<<'HTML'
                    <div>
                        <a href="/otherpage" wire:navigate dusk="link" class="text-blue-500" wire:loading.class="text-red-500">Link</a>
                        <button type="button" wire:click="$refresh" dusk="refresh-button">Refresh</button>
                    </div>
                HTML;
            }
        })
        ->assertHasClass('@link', 'text-blue-500')
        ->click('@refresh-button')
        ->waitUntil("document.querySelector('[dusk=\"link\"]')?.classList.contains('text-red-500')")
        ->assertHasClass('@link', 'text-red-500')
        ;
    }

    public function test_a_component_can_show_loading_without_showing_island_loading()
    {
        Livewire::visit([
            new class extends \Livewire\Component {
                public function slowRequest() {
                    BrowserTest::holdRequestUntilReleased();
                }

                public function render() {
                    return <<<'HTML'
                    <div>
                        <button wire:click="slowRequest" dusk="component-slow-request">Component slow request</button>
                        <div wire:loading.block dusk="component-loading">Loading...</div>

                        <div>
                            @island
                                <button wire:click="slowRequest" dusk="island-slow-request">Island slow request</button>
                                <div wire:loading.block dusk="island-loading">Island loading...</div>
                            @endisland
                        </div>
                    </div>
                    HTML;
                }
            }
        ])
            ->waitForLivewireToLoad()
            ->assertMissing('@component-loading')
            ->assertMissing('@island-loading')

            ->click('@component-slow-request')
            // Wait for the Livewire request to start (it is held on the server until released)...
            ->waitFor('@component-loading')
            ->assertMissing('@island-loading')

            // Let the Livewire request finish...
            ->tap(fn () => static::releaseHeldRequest())
            ->waitUntilMissingText('Loading...')

            ->assertMissing('@component-loading')
            ->assertMissing('@island-loading')
            ;
    }

    public function test_an_island_can_show_loading_without_showing_component_loading()
    {
        Livewire::visit([
            new class extends \Livewire\Component {
                public function slowRequest() {
                    BrowserTest::holdRequestUntilReleased();
                }

                public function render() {
                    return <<<'HTML'
                    <div>
                        <button wire:click="slowRequest" dusk="component-slow-request">Component slow request</button>
                        <div wire:loading.block dusk="component-loading">Loading...</div>

                        <div>
                            @island
                                <button wire:click="slowRequest" dusk="island-slow-request">Island slow request</button>
                                <div wire:loading.block dusk="island-loading">Island loading...</div>
                            @endisland
                        </div>
                    </div>
                    HTML;
                }
            }
        ])
            ->waitForLivewireToLoad()
            ->assertMissing('@component-loading')
            ->assertMissing('@island-loading')

            ->click('@island-slow-request')
            // Wait for the Livewire request to start (it is held on the server until released)...
            ->waitFor('@island-loading')
            ->assertMissing('@component-loading')

            // Let the Livewire request finish...
            ->tap(fn () => static::releaseHeldRequest())
            ->waitUntilMissingText('Island loading...')

            ->assertMissing('@component-loading')
            ->assertMissing('@island-loading')
            ;
    }

    public function test_an_island_and_component_can_show_different_loading_states()
    {
        Livewire::visit([
            new class extends \Livewire\Component {
                public function slowRequest() {
                    BrowserTest::holdRequestUntilReleased();
                }

                public function render() {
                    return <<<'HTML'
                    <div>
                        <button wire:click="slowRequest" dusk="component-slow-request">Component slow request</button>
                        <div wire:loading.block dusk="component-loading">Loading...</div>

                        <div>
                            @island
                                <button wire:click="slowRequest" dusk="island-slow-request">Island slow request</button>
                                <div wire:loading.block dusk="island-loading">Island loading...</div>
                            @endisland
                        </div>
                    </div>
                    HTML;
                }
            }
        ])
            ->waitForLivewireToLoad()
            ->assertMissing('@component-loading')
            ->assertMissing('@island-loading')

            // Run the component request and then the island request...

            ->click('@component-slow-request')
            // Wait for the component request to start (it is held on the server until released)...
            ->waitFor('@component-loading')
            ->assertMissing('@island-loading')

            ->click('@island-slow-request')
            // Wait for the island request to start...
            ->waitFor('@island-loading')
            ->assertVisible('@component-loading')

            // Let the component request finish (the island request is held next)...
            ->tap(fn () => static::releaseHeldRequest())
            ->waitUntilMissingText('Loading...')

            ->assertMissing('@component-loading')
            ->assertVisible('@island-loading')

            // Let the island request finish...
            ->tap(fn () => static::releaseHeldRequest())
            ->waitUntilMissingText('Island loading...')

            ->assertMissing('@component-loading')
            ->assertMissing('@island-loading')

            // Run the island request and then the component request...

            ->click('@island-slow-request')
            // Wait for the island request to start (it is held on the server until released)...
            ->waitFor('@island-loading')
            ->assertMissing('@component-loading')

            ->click('@component-slow-request')
            // Wait for the component request to start...
            ->waitFor('@component-loading')
            ->assertVisible('@island-loading')

            // Let the island request finish (the component request is held next)...
            ->tap(fn () => static::releaseHeldRequest())
            ->waitUntilMissingText('Island loading...')

            ->assertVisible('@component-loading')
            ->assertMissing('@island-loading')

            // Let the component request finish...
            ->tap(fn () => static::releaseHeldRequest())
            ->waitUntilMissingText('Loading...')

            ->assertMissing('@component-loading')
            ->assertMissing('@island-loading')
            ;
    }

    public function test_a_component_can_show_targeted_loading()
    {
        Livewire::visit([
            new class extends \Livewire\Component {
                public function slowRequest() {
                    BrowserTest::holdRequestUntilReleased();
                }

                public function render() {
                    return <<<'HTML'
                    <div>
                        <button wire:click="slowRequest" dusk="component-slow-request">Component slow request</button>
                        <div wire:loading.block dusk="component-loading">Loading...</div>
                        <div wire:loading.block wire:target="slowRequest" dusk="component-loading-targeted">Component loading targeted...</div>
                        <div wire:loading.block wire:target="otherRequest" dusk="component-loading-targeted-other">Component loading targeted other...</div>

                        <div>
                            @island
                                <button wire:click="slowRequest" dusk="island-slow-request">Island slow request</button>
                                <div wire:loading.block dusk="island-loading">Island loading...</div>
                                <div wire:loading.block wire:target="slowRequest" dusk="island-loading-targeted">Island loading targeted...</div>
                                <div wire:loading.block wire:target="otherRequest" dusk="island-loading-targeted-other">Island loading targeted other...</div>
                            @endisland
                        </div>
                    </div>
                    HTML;
                }
            }
        ])
            ->waitForLivewireToLoad()
            ->assertMissing('@component-loading')
            ->assertMissing('@component-loading-targeted')
            ->assertMissing('@component-loading-targeted-other')
            ->assertMissing('@island-loading')
            ->assertMissing('@island-loading-targeted')
            ->assertMissing('@island-loading-targeted-other')

            ->click('@component-slow-request')
            // Wait for the component request to start (it is held on the server until released)...
            ->waitFor('@component-loading')
            ->assertVisible('@component-loading-targeted')
            ->assertMissing('@component-loading-targeted-other')
            ->assertMissing('@island-loading')
            ->assertVisible('@island-loading-targeted')
            ->assertMissing('@island-loading-targeted-other')

            // Let the component request finish...
            ->tap(fn () => static::releaseHeldRequest())
            ->waitUntilMissingText('Loading...')

            ->assertMissing('@component-loading')
            ->assertMissing('@component-loading-targeted')
            ->assertMissing('@component-loading-targeted-other')
            ->assertMissing('@island-loading')
            ->assertMissing('@island-loading-targeted')
            ->assertMissing('@island-loading-targeted-other')
            ;
    }

    public function test_an_island_can_show_targeted_loading()
    {
        Livewire::visit([
            new class extends \Livewire\Component {
                public function slowRequest() {
                    BrowserTest::holdRequestUntilReleased();
                }

                public function render() {
                    return <<<'HTML'
                    <div>
                        <button wire:click="slowRequest" dusk="component-slow-request">Component slow request</button>
                        <div wire:loading.block dusk="component-loading">Loading...</div>
                        <div wire:loading.block wire:target="slowRequest" dusk="component-loading-targeted">Component loading targeted...</div>
                        <div wire:loading.block wire:target="otherRequest" dusk="component-loading-targeted-other">Component loading targeted other...</div>

                        <div>
                            @island
                                <button wire:click="slowRequest" dusk="island-slow-request">Island slow request</button>
                                <div wire:loading.block dusk="island-loading">Island loading...</div>
                                <div wire:loading.block wire:target="slowRequest" dusk="island-loading-targeted">Island loading targeted...</div>
                                <div wire:loading.block wire:target="otherRequest" dusk="island-loading-targeted-other">Island loading targeted other...</div>
                            @endisland
                        </div>
                    </div>
                    HTML;
                }
            }
        ])
            ->waitForLivewireToLoad()
            ->assertMissing('@component-loading')
            ->assertMissing('@component-loading-targeted')
            ->assertMissing('@component-loading-targeted-other')
            ->assertMissing('@island-loading')
            ->assertMissing('@island-loading-targeted')
            ->assertMissing('@island-loading-targeted-other')

            ->click('@island-slow-request')
            // Wait for the island request to start (it is held on the server until released)...
            ->waitFor('@island-loading')
            ->assertMissing('@component-loading')
            ->assertVisible('@component-loading-targeted')
            ->assertMissing('@component-loading-targeted-other')
            ->assertVisible('@island-loading-targeted')
            ->assertMissing('@island-loading-targeted-other')

            // Let the island request finish...
            ->tap(fn () => static::releaseHeldRequest())
            ->waitUntilMissingText('Island loading...')

            ->assertMissing('@component-loading')
            ->assertMissing('@component-loading-targeted')
            ->assertMissing('@component-loading-targeted-other')
            ->assertMissing('@island-loading')
            ->assertMissing('@island-loading-targeted')
            ->assertMissing('@island-loading-targeted-other')
            ;
    }

    public function test_a_second_component_request_doesnt_cancel_loading()
    {
        Livewire::visit([
            new class extends \Livewire\Component {
                public function slowRequest() {
                    BrowserTest::holdRequestUntilReleased();
                }

                public function render() {
                    return <<<'HTML'
                    <div>
                        <button wire:click="slowRequest" dusk="component-slow-request">Component slow request</button>
                        <div wire:loading.block dusk="component-loading">Loading...</div>

                        <div>
                            @island
                                <button wire:click="slowRequest" dusk="island-slow-request">Island slow request</button>
                                <div wire:loading.block dusk="island-loading">Island loading...</div>
                            @endisland
                        </div>
                    </div>
                    HTML;
                }
            }
        ])
            ->waitForLivewireToLoad()
            ->assertMissing('@component-loading')
            ->assertMissing('@island-loading')

            ->click('@component-slow-request')
            // Wait for the component request to start (it is held on the server until released)...
            ->waitFor('@component-loading')
            ->assertMissing('@island-loading')

            // Start the second request while the first one is still running...
            ->click('@component-slow-request')
            ->assertVisible('@component-loading')
            ->assertMissing('@island-loading')

            // Let the first request finish, and wait for the second one to reach the server...
            ->tap(fn () => static::releaseHeldRequest())
            ->waitUsing(5, 25, fn () => static::heldRequestCount() === 2)
            ->assertVisible('@component-loading')
            ->assertMissing('@island-loading')

            // Let the second request finish...
            ->tap(fn () => static::releaseHeldRequest())
            ->waitUntilMissingText('Loading...')
            ->assertMissing('@component-loading')
            ->assertMissing('@island-loading')
            ;
    }

    public function test_a_second_island_request_doesnt_cancel_loading()
    {
        Livewire::visit([
            new class extends \Livewire\Component {
                public function slowRequest() {
                    BrowserTest::holdRequestUntilReleased();
                }

                public function render() {
                    return <<<'HTML'
                    <div>
                        <button wire:click="slowRequest" dusk="component-slow-request">Component slow request</button>
                        <div wire:loading.block dusk="component-loading">Loading...</div>

                        <div>
                            @island
                                <button wire:click="slowRequest" dusk="island-slow-request">Island slow request</button>
                                <div wire:loading.block dusk="island-loading">Island loading...</div>
                            @endisland
                        </div>
                    </div>
                    HTML;
                }
            }
        ])
            ->waitForLivewireToLoad()
            ->assertMissing('@component-loading')
            ->assertMissing('@island-loading')

            ->click('@island-slow-request')
            // Wait for the island request to start (it is held on the server until released)...
            ->waitFor('@island-loading')
            ->assertMissing('@component-loading')

            // Start the second request while the first one is still running...
            ->click('@island-slow-request')
            ->assertMissing('@component-loading')
            ->assertVisible('@island-loading')

            // Let the first request finish, and wait for the second one to reach the server...
            ->tap(fn () => static::releaseHeldRequest())
            ->waitUsing(5, 25, fn () => static::heldRequestCount() === 2)
            ->assertMissing('@component-loading')
            ->assertVisible('@island-loading')

            // Let the second request finish...
            ->tap(fn () => static::releaseHeldRequest())
            ->waitUntilMissingText('Island loading...')
            ->assertMissing('@component-loading')
            ->assertMissing('@island-loading')
            ;
    }

    public function test_a_cancelled_component_request_cancels_loading()
    {
        Livewire::visit([
            new class extends \Livewire\Component {
                public function slowRequest() {
                    BrowserTest::holdRequestUntilReleased();
                }

                public function render() {
                    return <<<'HTML'
                    <div>
                        <button wire:click="slowRequest" dusk="component-slow-request">Component slow request</button>
                        <div wire:loading.block dusk="component-loading">Loading...</div>

                        <div>
                            @island
                                <button wire:click="slowRequest" dusk="island-slow-request">Island slow request</button>
                                <div wire:loading.block dusk="island-loading">Island loading...</div>
                            @endisland
                        </div>
                    </div>
                    @script
                    <script>
                        this.interceptMessage(({ message }) => {
                            window.cancelMessage = () => message.cancel()
                        })
                    </script>
                    @endscript
                    HTML;
                }
            }
        ])
            ->waitForLivewireToLoad()
            ->assertMissing('@component-loading')
            ->assertMissing('@island-loading')

            ->click('@component-slow-request')
            // Wait for the component request to start (it is held on the server until released)...
            ->waitFor('@component-loading')
            ->assertMissing('@island-loading')

            // Cancel the request while it is still held on the server, so only the cancellation can clear loading...
            ->tap(fn ($browser) => $browser->script('window.cancelMessage()'))
            ->waitUntilMissing('@component-loading')
            ->assertMissing('@island-loading')

            // Let the server finish the abandoned request...
            ->tap(fn () => static::releaseHeldRequest())
            ;
    }

    public function test_a_cancelled_island_request_cancels_loading()
    {
        Livewire::visit([
            new class extends \Livewire\Component {
                public function slowRequest() {
                    BrowserTest::holdRequestUntilReleased();
                }

                public function render() {
                    return <<<'HTML'
                    <div>
                        <button wire:click="slowRequest" dusk="component-slow-request">Component slow request</button>
                        <div wire:loading.block dusk="component-loading">Loading...</div>

                        <div>
                            @island
                                <button wire:click="slowRequest" dusk="island-slow-request">Island slow request</button>
                                <div wire:loading.block dusk="island-loading">Island loading...</div>
                            @endisland
                        </div>
                    </div>
                    @script
                    <script>
                        this.interceptMessage(({ message }) => {
                            window.cancelMessage = () => message.cancel()
                        })
                    </script>
                    @endscript
                    HTML;
                }
            }
        ])
            ->waitForLivewireToLoad()
            ->assertMissing('@component-loading')
            ->assertMissing('@island-loading')

            ->click('@island-slow-request')
            // Wait for the island request to start (it is held on the server until released)...
            ->waitFor('@island-loading')
            ->assertMissing('@component-loading')

            // Cancel the request while it is still held on the server, so only the cancellation can clear loading...
            ->tap(fn ($browser) => $browser->script('window.cancelMessage()'))
            ->waitUntilMissing('@island-loading')
            ->assertMissing('@component-loading')

            // Let the server finish the abandoned request...
            ->tap(fn () => static::releaseHeldRequest())
            ;
    }

    public function test_wire_loading_with_target_outside_island_shows_for_island_scoped_request()
    {
        Livewire::visit([
            new class extends \Livewire\Component {
                public $search = '';

                public function updatedSearch() {
                    usleep(500 * 1000); // 500ms

                    $this->renderIsland('posts');
                }

                public function render() {
                    return <<<'HTML'
                    <div>
                        <div wire:loading.block wire:target="search" dusk="outside-loading">Loading...</div>
                        <input type="text" wire:model.live="search" wire:island="posts" dusk="search-input" />

                        <div>
                            @island(name: 'posts', always: true)
                                <div wire:loading.block wire:target="search" dusk="island-loading">Island loading...</div>
                                <div>Results for: {{ $this->search }}</div>
                            @endisland
                        </div>
                    </div>
                    HTML;
                }
            }
        ])
            ->waitForLivewireToLoad()
            ->assertMissing('@outside-loading')
            ->assertMissing('@island-loading')

            ->type('@search-input', 'a')
            // Wait for the debounce (150ms) and the Livewire request to start...
            ->pause(300)
            ->assertVisible('@outside-loading')
            ->assertVisible('@island-loading')

            // Wait for the Livewire request to finish...
            ->waitUntilMissingText('Loading...')

            ->assertMissing('@outside-loading')
            ->assertMissing('@island-loading')
            ;
    }

    public function test_wire_loading_with_target_inside_island_shows_for_component_scoped_request()
    {
        Livewire::visit([
            new class extends \Livewire\Component {
                public $search = '';

                public function updatedSearch() {
                    usleep(500 * 1000); // 500ms
                }

                public function render() {
                    return <<<'HTML'
                    <div>
                        <div wire:loading.block wire:target="search" dusk="outside-loading">Loading...</div>
                        <input type="text" wire:model.live="search" dusk="search-input" />

                        <div>
                            @island(name: 'posts', always: true)
                                <div wire:loading.block wire:target="search" dusk="island-loading">Island loading...</div>
                                <div>Results for: {{ $this->search }}</div>
                            @endisland
                        </div>
                    </div>
                    HTML;
                }
            }
        ])
            ->waitForLivewireToLoad()
            ->assertMissing('@outside-loading')
            ->assertMissing('@island-loading')

            ->type('@search-input', 'a')
            // Wait for the debounce (150ms) and the Livewire request to start...
            ->pause(300)
            ->assertVisible('@outside-loading')
            ->assertVisible('@island-loading')

            // Wait for the Livewire request to finish...
            ->waitUntilMissingText('Loading...')

            ->assertMissing('@outside-loading')
            ->assertMissing('@island-loading')
            ;
    }
}

class PostFormStub extends Form
{
    public $text = '';
}
