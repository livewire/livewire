<?php

namespace Livewire\Features\SupportAutoInjectedAssets;

use Illuminate\Foundation\Http\Events\RequestHandled;
use Livewire\ComponentHook;
use Livewire\Features\SupportScriptsAndAssets\SupportScriptsAndAssets;
use Livewire\Mechanisms\FrontendAssets\FrontendAssets;

use function Livewire\on;

class SupportAutoInjectedAssets extends ComponentHook
{
    static $hasRenderedAComponentThisRequest = false;
    static $forceAssetInjection = false;

    static function provide()
    {
        on('flush-state', function () {
            static::$hasRenderedAComponentThisRequest = false;
            static::$forceAssetInjection = false;
        });

        app('events')->listen(RequestHandled::class, function ($handled) {
            // If this is a successful HTML response...
            if (! str($handled->response->headers->get('content-type'))->contains('text/html')) return;
            if (! method_exists($handled->response, 'status') || $handled->response->status() !== 200) return;

            $assetsHead = '';
            $assetsBody = '';

            // If `@assets` has been used outside of a Livewire component then we need
            // to process those assets to be injected alongside the other assets...
            SupportScriptsAndAssets::processNonLivewireAssets();

            $assets = array_values(SupportScriptsAndAssets::getAssets());

            // If there are additional head assets, inject those...
            if (count($assets) > 0) {
                foreach ($assets as $asset) {
                    $assetsHead .= $asset."\n";
                }
            }

            // If we're injecting Livewire assets...
            if (static::shouldInjectLivewireAssets()) {
                $assetsHead .= FrontendAssets::styles()."\n";
                $assetsBody .= FrontendAssets::scripts()."\n";
            }

            if (trim($assetsHead) === '' && trim($assetsBody) === '') return;

            $html = $handled->response->getContent();

            if (str($html)->contains('</html>')) {
                $originalContent = $handled->response->original;
                $handled->response->setContent(static::injectAssets($html, $assetsHead, $assetsBody));
                $handled->response->original = $originalContent;
            }
        });
    }

    protected static function shouldInjectLivewireAssets()
    {
        if (! static::$forceAssetInjection && config('livewire.inject_assets', true) === false) return false;
        if ((! static::$hasRenderedAComponentThisRequest) && (! static::$forceAssetInjection)) return false;

        return true;
    }

    protected static function getLivewireAssets()
    {
        $livewireStyles = FrontendAssets::styles();
        $livewireScripts = FrontendAssets::scripts();
    }

    public function dehydrate()
    {
        static::$hasRenderedAComponentThisRequest = true;
    }

    static function injectAssets($html, $assetsHead, $assetsBody)
    {
        $closingHeads = $closingBodies = 0;

        $withAssets = static::replaceOutsideScripts('/(<\s*\/\s*head\s*>)/i', $assetsHead.'$1', $html, $closingHeads);
        $withAssets = static::replaceOutsideScripts('/(<\s*\/\s*body\s*>)/i', $assetsBody.'$1', $withAssets, $closingBodies);

        if ($closingHeads > 0 && $closingBodies > 0) return $withAssets;

        $html = static::replaceOutsideScripts('/(<\s*html(?:\s[^>])*>)/i', '$1'.$assetsHead, $html);

        return static::replaceOutsideScripts('/(<\s*\/\s*html\s*>)/i', $assetsBody.'$1', $html);
    }

    protected static function replaceOutsideScripts($pattern, $replacement, $html, &$count = 0)
    {
        // Split the page before each opening and closing script tag, so every script is a part of its own...
        $parts = preg_split('/(?=<\/?script\b)/i', $html);

        foreach ($parts as $index => $part) {
            // Skip scripts, because the tags we are looking for can be part of a string in there. Without
            // a next part the script tag is never closed, like the one in `<!-- <script> -->`...
            if (strncasecmp($part, '<script', 7) === 0 && isset($parts[$index + 1])) continue;

            $parts[$index] = preg_replace($pattern, $replacement, $part, -1, $replaced);

            $count += $replaced;
        }

        return implode('', $parts);
    }
}
