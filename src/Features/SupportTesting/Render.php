<?php

namespace Livewire\Features\SupportTesting;

use function Livewire\on;

abstract class Render
{
    protected function extractComponentAndBladeView($callback)
    {
        $instance = null;
        $extractedView = null;

        $offA = on('dehydrate', function ($component) use (&$instance): void {
            $instance = $component;
        });

        $offB = on('render', function ($component, $view) use (&$extractedView) {
            return function () use ($view, &$extractedView): void {
                $extractedView = $view;
            };
        });

        $result = $callback();

        $offA(); $offB();

        return [$result, $instance, $extractedView];
    }
}
