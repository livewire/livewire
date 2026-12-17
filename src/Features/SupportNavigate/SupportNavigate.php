<?php

namespace Livewire\Features\SupportNavigate;

use Livewire\ComponentHook;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Facades\Blade;

class SupportNavigate extends ComponentHook
{
    static function provide()
    {
        Blade::directive('persist', function ($expression): string {
            return '<?php app("livewire")->forceAssetInjection(); ?><div x-persist="<?php echo e('.$expression.'); ?>">';
        });

        Blade::directive('endpersist', function ($expression): string {
            return '</div>';
        });

        app('livewire')->useScriptTagAttributes([
            'data-navigate-once' => true,
        ]);

        Vite::useScriptTagAttributes([
            'data-navigate-track' => 'reload',
        ]);

        Vite::useStyleTagAttributes([
            'data-navigate-track' => 'reload',
        ]);
    }
}
