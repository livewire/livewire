<?php

namespace Livewire\Features\SupportRedirects;

use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Exceptions\UrlGenerationException;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Session;
use Livewire\Component;
use Livewire\Livewire;
use Tests\TestComponent;

class UnitTest extends \Tests\TestCase
{
    public function test_standard_redirect()
    {
        $component = Livewire::test(TriggersRedirectStub::class);

        $component->runAction('triggerRedirect');

        $this->assertEquals('/local', $component->effects['redirect']);
    }

    public function test_route_redirect()
    {
        $this->registerNamedRoute();

        $component = Livewire::test(TriggersRedirectStub::class);

        $component->runAction('triggerRedirectRoute');

        $this->assertEquals('http://localhost/foo', $component->effects['redirect']);
    }

    public function test_intended_redirect()
    {
        $this->registerNamedRoute();

        $component = Livewire::test(TriggersRedirectStub::class);

        session()->put('url.intended', route('foo'));

        $component->runAction('triggerRedirectIntended');

        $this->assertEquals(route('foo'), $component->effects['redirect']);
    }

    public function test_action_redirect()
    {
        $this->registerAction();

        $component = Livewire::test(TriggersRedirectStub::class);

        $component->runAction('triggerRedirectAction');

        $this->assertEquals('http://localhost/foo', $component->effects['redirect']);
    }

    public function test_can_redirect_to_other_component_from_redirect_method()
    {
        Route::get('/test', TriggersRedirectStub::class);

        Livewire::test(new class extends TestComponent {
            public function triggerRedirect()
            {
                $this->redirect(TriggersRedirectStub::class);
            }
        })
        ->call('triggerRedirect')
        ->assertRedirect(TriggersRedirectStub::class)
        ->assertRedirect('/test');
    }

    public function test_can_redirect_to_component_registered_with_route_livewire_macro()
    {
        Route::livewire('/dashboard', TriggersRedirectStub::class);

        Livewire::test(new class extends TestComponent {
            public function triggerRedirect()
            {
                $this->redirect(TriggersRedirectStub::class, navigate: true);
            }
        })
        ->call('triggerRedirect')
        ->assertRedirect(TriggersRedirectStub::class)
        ->assertRedirect('/dashboard');
    }

    public function test_redirect_helper()
    {
        $component = Livewire::test(TriggersRedirectStub::class);

        $component->runAction('triggerRedirectHelper');

        $this->assertEquals(url('foo'), $component->effects['redirect']);
    }

    public function test_redirect_helper_using_key_value_with()
    {
        $component = Livewire::test(TriggersRedirectStub::class);

        $component->runAction('triggerRedirectHelperUsingKeyValueWith');

        $this->assertEquals(url('foo'), $component->effects['redirect']);

        $this->assertEquals('livewire-is-awesome', Session::get('success'));
    }

    public function test_redirect_helper_using_array_with()
    {
        $component = Livewire::test(TriggersRedirectStub::class);

        $component->runAction('triggerRedirectHelperUsingArrayWith');

        $this->assertEquals(url('foo'), $component->effects['redirect']);

        $this->assertEquals('livewire-is-awesome', Session::get('success'));
    }

    public function test_redirect_facade_with_to_method()
    {
        $component = Livewire::test(TriggersRedirectStub::class);

        $component->runAction('triggerRedirectFacadeUsingTo');

        $this->assertEquals(url('foo'), $component->effects['redirect']);
    }

    public function test_redirect_facade_with_route_method()
    {
        $this->registerNamedRoute();

        $component = Livewire::test(TriggersRedirectStub::class);

        $component->runAction('triggerRedirectFacadeUsingRoute');

        $this->assertEquals(route('foo'), $component->effects['redirect']);
    }

    public function test_redirect_helper_with_route_method()
    {
        $this->registerNamedRoute();

        $component = Livewire::test(TriggersRedirectStub::class);

        $component->runAction('triggerRedirectHelperUsingRoute');

        $this->assertEquals(route('foo'), $component->effects['redirect']);
    }

    public function test_redirect_helper_with_away_method()
    {
        $this->registerNamedRoute();

        $component = Livewire::test(TriggersRedirectStub::class);

        $component->runAction('triggerRedirectHelperUsingAway');

        $this->assertEquals(route('foo'), $component->effects['redirect']);
    }

    public function test_skip_render_on_redirect_by_default()
    {
        $component = Livewire::test(SkipsRenderOnRedirect::class)->call('triggerRedirect');

        $this->assertEquals('/local', $component->effects['redirect']);
        $this->assertNull($component->effects['html'] ?? null);
    }

    public function test_dont_skip_render_on_redirect_if_config_set()
    {
        config()->set('livewire.render_on_redirect', true);

        $component = Livewire::test(SkipsRenderOnRedirect::class)->call('triggerRedirect');

        $this->assertEquals('/local', $component->effects['redirect']);
        $this->assertStringContainsString('Render has run', $component->html());
    }

    public function test_manually_override_dont_skip_render_on_redirect_using_skip_render_method()
    {
        config()->set('livewire.render_on_redirect', true);

        $component = Livewire::test(RenderOnRedirectWithSkipRenderMethod::class)->call('triggerRedirect');

        $this->assertEquals('/local', $component->effects['redirect']);
        $this->assertNull($component->effects['html'] ?? null);
    }

    public function test_flash_data_is_available_after_render()
    {
        session()->flash('foo', 'bar');
        $this->assertEquals('bar', session()->get('foo'));

        Livewire::test(RenderOnRedirectWithSkipRenderMethod::class);

        $this->assertEquals('bar', session()->get('foo'));
    }

    public function test_flash_data_is_unavailable_after_subsequent_requests()
    {
        session()->flash('foo', 'bar');
        $this->assertEquals('bar', session()->get('foo'));

        $component = Livewire::test(RenderOnRedirectWithSkipRenderMethod::class);

        $this->assertEquals('bar', session()->get('foo'));

        $component->call('$refresh');

        $this->assertNull(session()->get('foo'));
    }

    public function test_flash_data_is_available_after_render_of_multiple_components()
    {
        session()->flash('foo', 'bar');
        $this->assertEquals('bar', session()->get('foo'));

        $component1 = Livewire::test(RenderOnRedirectWithSkipRenderMethod::class);

        $component2 = Livewire::test(RenderOnRedirectWithSkipRenderMethod::class);

        $this->assertEquals('bar', session()->get('foo'));

        $component1->call('$refresh');

        $this->assertNull(session()->get('foo'));
    }

    public function test_redirect_helper_preserves_redirect_effects()
    {
        $component = Livewire::test(TriggersRedirectStub::class);

        $component->runAction('triggerRedirectHelper');

        $component->assertRedirect('/foo');
    }

    public function test_redirect_helper_returns_redirect_response_instance()
    {
        $component = Livewire::test(TriggersRedirectStub::class);

        $return = $component->instance()->triggerRedirectHelper();

        $this->assertInstanceOf(RedirectResponse::class, $return);
        $this->assertEquals(url('foo'), $return->getTargetUrl());
    }

    public function test_redirect_helper_to_method_returns_redirect_response_instance()
    {
        $component = Livewire::test(TriggersRedirectStub::class);

        $return = $component->instance()->triggerRedirectHelperUsingTo();

        $this->assertInstanceOf(RedirectResponse::class, $return);
        $this->assertEquals(url('foo'), $return->getTargetUrl());
    }

    public function test_redirect_helper_route_method_returns_redirect_response_instance()
    {
        $this->registerNamedRoute();

        $component = Livewire::test(TriggersRedirectStub::class);

        $return = $component->instance()->triggerRedirectHelperUsingRoute();

        $this->assertInstanceOf(RedirectResponse::class, $return);
        $this->assertEquals(route('foo'), $return->getTargetUrl());
    }

    public function test_typed_redirect_response_return_does_not_throw()
    {
        $component = Livewire::test(TriggersRedirectStub::class);

        $component->runAction('triggerTypedRedirectResponse');

        $component->assertRedirect('/foo');
    }

    public function test_redirect_helper_to_then_with_flashes_session()
    {
        $component = Livewire::test(TriggersRedirectStub::class);

        $component->runAction('triggerRedirectHelperUsingToThenWith');

        $component->assertRedirect('/foo');

        $this->assertEquals('livewire-is-awesome', Session::get('success'));
    }

    public function test_redirect_response_is_not_included_in_returns()
    {
        $component = Livewire::test(TriggersRedirectStub::class);

        $component->runAction('triggerRedirectHelper');

        $this->assertNull($component->effects['returns'][0]);
    }

    public function test_redirect_to_component_with_parameterized_livewire_route_throws_missing_parameter_exception()
    {
        Route::livewire('/posts/{post}', TriggersRedirectStub::class);

        $this->expectException(UrlGenerationException::class);

        Livewire::test(new class extends TestComponent {
            public function triggerRedirect()
            {
                $this->redirect(TriggersRedirectStub::class);
            }
        })->call('triggerRedirect');
    }

    public function test_mount_redirect_on_page_route_ignores_request_headers()
    {
        Route::get('/redirects-on-mount', TriggersRedirectOnMountStub::class)->middleware('web');

        $this->withHeader('X-Livewire', 'true')
            ->get('/redirects-on-mount')
            ->assertRedirect('/local');
    }

    protected function registerNamedRoute()
    {
        Route::get('foo', function () {
            return true;
        })->name('foo');
    }

    protected function registerAction()
    {
        Route::get('foo', 'HomeController@index')->name('foo');
    }
}

class TriggersRedirectStub extends TestComponent
{
    public function triggerRedirect()
    {
        return $this->redirect('/local');
    }

    public function triggerRedirectRoute()
    {
        return $this->redirectRoute('foo');
    }

    public function triggerRedirectIntended()
    {
        return $this->redirectIntended();
    }

    public function triggerRedirectAction()
    {
        return $this->redirectAction('HomeController@index');
    }

    public function triggerRedirectHelper()
    {
        return redirect('foo');
    }

    public function triggerRedirectHelperUsingKeyValueWith()
    {
        return redirect('foo')->with('success', 'livewire-is-awesome');
    }

    public function triggerRedirectHelperUsingArrayWith()
    {
        return redirect('foo')->with([
            'success' => 'livewire-is-awesome'
        ]);
    }

    public function triggerRedirectHelperUsingTo()
    {
        return redirect()->to('foo');
    }

    public function triggerTypedRedirectResponse(): RedirectResponse
    {
        return redirect('foo');
    }

    public function triggerRedirectHelperUsingToThenWith()
    {
        return redirect()->to('foo')->with('success', 'livewire-is-awesome');
    }

    public function triggerRedirectFacadeUsingTo()
    {
        return Redirect::to('foo');
    }

    public function triggerRedirectFacadeUsingRoute()
    {
        return Redirect::route('foo');
    }

    public function triggerRedirectHelperUsingRoute()
    {
        return redirect()->route('foo');
    }

    public function triggerRedirectHelperUsingAway()
    {
        return redirect()->away('foo');
    }
}

class TriggersRedirectOnMountStub extends TestComponent
{
    public function mount()
    {
        $this->redirect('/local');
    }
}

class SkipsRenderOnRedirect extends Component
{
    public function triggerRedirect()
    {
        return $this->redirect('/local');
    }

    public function render()
    {
        return <<<'HTML'
<div>
    Render has run
</div>
HTML;
    }
}

class RenderOnRedirectWithSkipRenderMethod extends Component
{
    public function triggerRedirect()
    {
        $this->skipRender();
        return $this->redirect('/local');
    }

    public function render()
    {
        return <<<'HTML'
<div>
    Render has run
</div>
HTML;
    }
}
