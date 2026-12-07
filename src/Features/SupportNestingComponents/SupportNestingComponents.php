<?php

namespace Livewire\Features\SupportNestingComponents;

use function Livewire\trigger;
use function Livewire\store;
use function Livewire\on;
use Livewire\ComponentHook;
use Livewire\Drawer\Utils;
use Livewire\Mechanisms\HandleComponents\CorruptComponentPayloadException;

class SupportNestingComponents extends ComponentHook
{
    public static $stubbedChildren = [];

    static function provide()
    {
        on('flush-state', function () {
            static::$stubbedChildren = [];
        });

        // A child that a parent renders again in this request must have been
        // mounted by that same parent under that same key...
        on('snapshot-verified', function ($snapshot) {
            $id = $snapshot['memo']['id'];

            if (! array_key_exists($id, static::$stubbedChildren)) return;

            if (($snapshot['memo']['parent'] ?? null) !== static::$stubbedChildren[$id]) {
                throw new CorruptComponentPayloadException;
            }
        });

        on('pre-mount', function ($name, $params, $key, $parent, $hijack, $slots, $attributes) {
            // If this has already been rendered spoof it...
            if ($parent && static::hasPreviouslyRenderedChild($parent, $key)) {
                [$tag, $childId] = static::getPreviouslyRenderedChild($parent, $key);

                static::$stubbedChildren[$childId] = static::parentMemo($parent, $key);

                $finish = trigger('mount.stub', $tag, $childId, $params, $parent, $key, $slots, $attributes);

                $idAttribute = " wire:id=\"{$childId}\"";
                $nameAttribute = " wire:name=\"{$name}\"";
                $keyAttribute = $key !== null ? " wire:key=\"{$key}\"" : '';

                $html = "<{$tag}{$idAttribute}{$nameAttribute}{$keyAttribute}></{$tag}>";

                static::setParentChild($parent, $key, $tag, $childId);

                $hijack($finish($html));
            }
        });

        on('mount', function ($component, $params, $key, $parent) {
            $start = null;
            if ($parent && config('app.debug')) $start = microtime(true);

            if ($parent) store($component)->set('parent', static::parentMemo($parent, $key));

            static::setParametersToMatchingProperties($component, $params);

            return function (&$html) use ($component, $key, $parent, $start) {
                if ($key !== null) {
                   $html = Utils::insertAttributesIntoHtmlRoot($html, [
                        'wire:key' => $key,
                    ]);
                }

                if ($parent) {
                    if (config('app.debug')) trigger('profile', 'child:'.$component->getId(), $parent->getId(), [$start, microtime(true)]);

                    preg_match('/<([a-zA-Z0-9\-]*)/', $html, $matches, PREG_OFFSET_CAPTURE);

                    $tag = $matches[1][0];

                    static::setParentChild($parent, $key, $tag, $component->getId());
                }
            };
        });
    }

    function hydrate($memo)
    {
        $children = $memo['children'] ?? null;

        // "children" isn't covered by the checksum, so make sure it's still an array of [tag, id] pairs...
        if (! static::hasValidChildrenShape($children)) {
            throw new CorruptComponentPayloadException;
        }

        static::setPreviouslyRenderedChildren($this->component, $children);

        if (isset($memo['parent'])) $this->storeSet('parent', $memo['parent']);

        $this->ifThisComponentIsAChildThatHasBeenRemovedByTheParent(function () {
            // Let's skip its render so that we aren't wasting extra rendering time
            // on a component that has already been thrown-away by its parent...
            $this->component->skipRender();
        });
    }

    function dehydrate($context)
    {
        if ($this->component->shouldSkipRender()) {
            $this->keepRenderedChildren();
        }

        $this->storeRemovedChildrenToReferenceWhenThoseChildrenHydrateSoWeCanSkipTheirRenderAndAvoideUselessWork();

        $context->addMemo('children', $this->getChildren());

        if ($this->storeHas('parent')) $context->addMemo('parent', $this->storeGet('parent'));
    }

    static function parentMemo($parent, $key) { return [$parent->getId(), (string) $key]; }

    function getChildren() { return $this->storeGet('children', []); }
    function setChild($key, $tag, $id) { $this->storePush('children', [$tag, $id], $key); }

    static function setParentChild($parent, $key, $tag, $id) { store($parent)->push('children', [$tag, $id], $key); }
    static function setPreviouslyRenderedChildren($component, $children) { store($component)->set('previousChildren', $children); }
    static function hasPreviouslyRenderedChild($parent, $key) {
        return array_key_exists($key, store($parent)->get('previousChildren', []));
    }

    static function getPreviouslyRenderedChild($parent, $key)
    {
        $child = store($parent)->get('previousChildren')[$key];

        [$tag, $childId] = $child;

        // Validate tag name - only allow valid HTML tag characters (letters, numbers, hyphens)
        // Must start with a letter to be a valid HTML tag
        if (! preg_match('/^[a-zA-Z][a-zA-Z0-9\-]*$/', $tag)) {
            throw new CorruptComponentPayloadException;
        }

        // Validate child ID format - only allow alphanumeric and hyphens
        if (! preg_match('/^[a-zA-Z0-9\-]+$/', $childId)) {
            throw new CorruptComponentPayloadException;
        }

        return $child;
    }

    static function hasValidChildrenShape($children)
    {
        if (! is_array($children)) return false;

        foreach ($children as $child) {
            if (! is_array($child) || ! array_is_list($child) || count($child) !== 2) return false;

            if (! is_string($child[0]) || ! is_string($child[1])) return false;
        }

        return true;
    }

    function keepRenderedChildren()
    {
        $this->storeSet('children', array_replace($this->storeGet('previousChildren', []), $this->getChildren()));
    }

    static function setParametersToMatchingProperties($component, $params)
    {
        // Assign all public component properties that have matching parameters.
        collect(array_intersect_key($params, Utils::getPublicPropertiesDefinedOnSubclass($component)))
            ->each(function ($value, $property) use ($component) {
                $component->{$property} = $value;
            });
    }

    protected function storeRemovedChildrenToReferenceWhenThoseChildrenHydrateSoWeCanSkipTheirRenderAndAvoideUselessWork()
    {
        // Get a list of children that we're "removed" in this request...
        $removedChildren = array_diff_key($this->storeGet('previousChildren', []), $this->getChildren());

        foreach ($removedChildren as $key => $child) {
            store()->push('removedChildren', $key, $child[1]);
        }
    }

    protected function ifThisComponentIsAChildThatHasBeenRemovedByTheParent($callback)
    {
        $removedChildren = store()->get('removedChildren', []);

        if (isset($removedChildren[$this->component->getId()])) {
            $callback();

            store()->unset('removedChildren', $this->component->getId());
        }
    }
}
