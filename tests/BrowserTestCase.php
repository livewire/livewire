<?php

declare(strict_types=1);

namespace Tests;

use function Livewire\trigger;

class BrowserTestCase extends TestCase
{
    public static function tweakApplicationHook() {
        return function () {};
    }

    public function setUp(): void
    {
        parent::setUp();

        trigger('browser.testCase.setUp', $this);
    }

    public function tearDown(): void
    {
        trigger('browser.testCase.tearDown', $this);

        parent::tearDown();
    }
}
