<?php

namespace Livewire\Features\SupportModels;

use Livewire\Mechanisms\HandleComponents\Synthesizers\Synth;
use Livewire\Mechanisms\HandleComponents\ComponentContext;
use Illuminate\Queue\SerializesAndRestoresModelIdentifiers;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Eloquent\Model;

class ModelSynth extends Synth {
    use SerializesAndRestoresModelIdentifiers, IsLazy;

    public static $key = 'mdl';

    public static function match($target) {
        return $target instanceof Model;
    }

    public function dehydrate($target) {
        if ($this->isLazy($target)) {
            $meta = $this->getLazyMeta($target);

            return [
                null,
                $meta,
            ];
        }

        $class = $target::class;

        $morphMap = Relation::morphMap();

        $alias = in_array($class, $morphMap)
            ? array_search($class, $morphMap, true)
            : $class;

        $serializedModel = $target->exists
            ? (array) $this->getSerializedPropertyValue($target)
            : null;

        $meta = ['class' => $alias];

        // If the model doesn't exist as it's an empty model or has been
        // recently deleted, then we don't want to include any key.
        if ($serializedModel) $meta['key'] = $serializedModel['id'];

        return [
            null,
            $meta,
        ];
    }

    public function hydrate($data, $meta) {
        $class = $meta['class'] ?? null;

        // If no alias found, this returns `null`
        $aliasClass = Relation::getMorphedModel($class);

        if (! is_null($aliasClass)) {
            $class = $aliasClass;
        }

        // Verify class extends Model even though checksum protects this...
        if (! $class || ! is_a($class, Model::class, true)) {
            throw new \Exception('Livewire: Invalid model class.');
        }

        // If no key is provided then an empty model is returned
        if (! array_key_exists('key', $meta)) {
            return new $class;
        }

        $key = $meta['key'];

        // If this model was already resolved this request — by route binding (via
        // SubstituteBindings middleware) or by another hydrated property — then
        // reuse it to avoid a duplicate query.
        $resolvedModel = SupportModels::getResolvedModel($class, $key);

        if ($resolvedModel) {
            return $resolvedModel;
        }

        return $this->makeLazyProxy($class, $meta, function () use ($class, $key) {
            // Another property (like a collection containing this model) may have
            // resolved since hydration, so check for a match one more time...
            $resolvedModel = SupportModels::getResolvedModel($class, $key);

            if ($resolvedModel) {
                return $resolvedModel;
            }

            $model = (new $class)->newQueryForRestoration($key)->useWritePdo()->firstOrFail();

            SupportModels::rememberResolvedModel($model);

            return $model;
        });
    }

    public function get(&$target, $key) {
        throw new \Exception('Can\'t access model properties directly');
    }

    public function set(&$target, $key, $value, $pathThusFar, $fullPath) {
        throw new \Exception('Can\'t set model properties directly');
    }

    public function call($target, $method, $params, $addEffect) {
        throw new \Exception('Can\'t call model methods directly');
    }
}
