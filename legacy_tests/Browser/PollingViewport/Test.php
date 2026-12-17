<?php

namespace LegacyTests\Browser\PollingViewport;

use Laravel\Dusk\Browser;
use LegacyTests\Browser\TestCase;

class Test extends TestCase
{
    public function test()
    {
        $this->markTestSkipped(); // @flaky

        $this->browse(function (Browser $browser): void {
            $this->visitLivewireComponent($browser, Component::class)
                ->assertSeeIn('@output', '1')
                ->waitForLivewire(function (): void {})
                ->assertSeeIn('@output', '2')
                ->scrollTo('#bottom')
                ->pause(2000)
                ->scrollTo('#top')
                ->waitForLivewire(function (): void {})
                ->assertSeeIn('@output', '3');
        });
    }
}
