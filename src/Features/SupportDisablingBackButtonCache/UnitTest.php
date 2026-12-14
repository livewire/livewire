<?php

namespace Livewire\Features\SupportDisablingBackButtonCache;

use Illuminate\Support\Facades\Route;
use Illuminate\View\ViewException;
use Livewire\Attributes\Locked;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestComponent;

class UnitTest extends \Tests\TestCase
{
    public function test_ensure_disable_browser_cache_middleware_is_not_applied_to_a_route_that_does_not_contain_a_component()
    {
        Route::get('test-route-without-livewire-component', function () { return 'ok'; });

        $response = $this->get('test-route-without-livewire-component')->assertSuccessful();

        // There are a couple of different headers applied in the middleware,
        // so just testing for one that isn't normally in a Laravel request
        $this->assertFalse($response->baseResponse->headers->hasCacheControlDirective('must-revalidate'));
    }

    public function test_ensure_browser_cache_middleware_is_applied_to_a_route_that_contains_a_component_with_disable_set_to_true()
    {
        Route::get('test-route-containing-livewire-component', DisableBrowserCache::class);

        $response = $this->get('test-route-containing-livewire-component')->assertSuccessful();

        // There are a couple of different headers applied in the middleware,
        // so just testing for one that isn't normally in a Laravel request
        $this->assertTrue($response->baseResponse->headers->hasCacheControlDirective('must-revalidate'));
    }

    public function test_ensure_disable_browser_cache_middleware_is_disabled_after_a_livewire_request_so_no_following_non_livewire_requests_have_it_enabled()
    {
        Route::get('test-route-containing-livewire-component', DisableBrowserCache::class);
        Route::get('test-route-without-livewire-component', function () { return 'ok'; });

        $response = $this->get('test-route-containing-livewire-component')->assertSuccessful();

        // There are a couple of different headers applied in the middleware,
        // so just testing for one that isn't normally in a Laravel request
        $this->assertTrue($response->baseResponse->headers->hasCacheControlDirective('must-revalidate'));

        $response = $this->get('test-route-without-livewire-component')->assertSuccessful();

        // There are a couple of different headers applied in the middleware,
        // so just testing for one that isn't normally in a Laravel request
        $this->assertFalse($response->baseResponse->headers->hasCacheControlDirective('must-revalidate'));
    }

    public function test_ensure_disable_browser_cache_middleware_is_disabled_after_a_testing_mount_that_throws()
    {
        Route::get('test-route-without-livewire-component', function () { return 'ok'; });

        try {
            Livewire::test(ThrowsOnMount::class);

            $this->fail('The component did not throw on mount.');
        } catch (ViewException $e) {
            $this->assertSame('Thrown on mount.', $e->getPrevious()?->getMessage());
        }

        $response = $this->get('test-route-without-livewire-component')->assertSuccessful();

        $this->assertFalse($response->baseResponse->headers->hasCacheControlDirective('must-revalidate'));
    }

    public function test_ensure_disable_browser_cache_middleware_is_disabled_after_a_testing_update_that_throws()
    {
        Route::get('test-route-without-livewire-component', function () { return 'ok'; });

        $component = Livewire::test(HasLockedProperty::class);

        try {
            $component->set('count', 2);

            $this->fail('The locked property update did not throw.');
        } catch (CannotUpdateLockedPropertyException) {
            //
        }

        $response = $this->get('test-route-without-livewire-component')->assertSuccessful();

        $this->assertFalse($response->baseResponse->headers->hasCacheControlDirective('must-revalidate'));
    }
}

class DisableBrowserCache extends TestComponent
{
    public function mount()
    {
        $this->disableBackButtonCache();
    }
}


class ThrowsOnMount extends TestComponent
{
    public function mount()
    {
        throw new \RuntimeException('Thrown on mount.');
    }
}

class HasLockedProperty extends TestComponent
{
    #[Locked]
    public $count = 1;
}
