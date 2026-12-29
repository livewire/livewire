import { describe, it, expect } from 'vitest'
import { contextualizeExpression } from './evaluator'

describe('Contextualize expressions', () => {
    it('basic expressions', () => {
        expect(contextualizeExpression('foo')).toBe('$wire.foo')
        expect(contextualizeExpression('foo.bar')).toBe('$wire.foo.bar')
        expect(contextualizeExpression('foo.bar.baz')).toBe('$wire.foo.bar.baz')
        expect(contextualizeExpression('foo[0].bar')).toBe('$wire.foo[0].bar')
        expect(contextualizeExpression("foo['bar']")).toBe('$wire.foo[\'bar\']')
        expect(contextualizeExpression("foo['bar']['baz']")).toBe('$wire.foo[\'bar\'][\'baz\']')
        expect(contextualizeExpression("foo['bar'][0]")).toBe('$wire.foo[\'bar\'][0]')
    })

    it('negations', () => {
        expect(contextualizeExpression('!foo')).toBe('!$wire.foo')
        expect(contextualizeExpression('! foo')).toBe('! $wire.foo')
    })

    it('comparisons', () => {
        expect(contextualizeExpression('foo > 1')).toBe('$wire.foo > 1')
        expect(contextualizeExpression('foo == 1')).toBe('$wire.foo == 1')
        expect(contextualizeExpression('foo != 1')).toBe('$wire.foo != 1')
        expect(contextualizeExpression('foo === 1')).toBe('$wire.foo === 1')
        expect(contextualizeExpression('foo !== 1')).toBe('$wire.foo !== 1')
        expect(contextualizeExpression('foo > bar')).toBe('$wire.foo > $wire.bar')
        expect(contextualizeExpression('foo == bar')).toBe('$wire.foo == $wire.bar')
        expect(contextualizeExpression('foo != bar')).toBe('$wire.foo != $wire.bar')
        expect(contextualizeExpression('foo === bar')).toBe('$wire.foo === $wire.bar')
        expect(contextualizeExpression('foo !== bar')).toBe('$wire.foo !== $wire.bar')
    })

    it('$set', () => {
        expect(contextualizeExpression("$set('foo.bar', baz)")).toBe('$wire.$set(\'foo.bar\', $wire.baz)')
    })

    it('object literals', () => {
        expect(contextualizeExpression("{ foo: foo }")).toBe('{ foo: $wire.foo }')
        expect(contextualizeExpression("{ fooBar: foo }")).toBe('{ fooBar: $wire.foo }')
    })

    it('alpine scope variables are skipped', () => {
        let mockEl = {
            _x_dataStack: [{ user: {}, index: 0 }],
            hasAttribute: () => false,
            parentElement: null,
        }

        expect(contextualizeExpression('user', mockEl)).toBe('user')
        expect(contextualizeExpression('user.name', mockEl)).toBe('user.name')
        expect(contextualizeExpression('doSomething(user)', mockEl)).toBe('$wire.doSomething(user)')
        expect(contextualizeExpression('index', mockEl)).toBe('index')
    })

    it('wire action targets take precedence over alpine scope variables', () => {
        let mockEl = {
            _x_dataStack: [{ open: false, save: false, user: {} }],
            hasAttribute: () => false,
            parentElement: null,
        }

        expect(contextualizeExpression('open(user)', mockEl, true)).toBe('$wire.open(user)')
        expect(contextualizeExpression('save', mockEl, true)).toBe('$wire.save')
        expect(contextualizeExpression('save;', mockEl, true)).toBe('$wire.save;')
        expect(contextualizeExpression('open /* comment */ (user)', mockEl, true)).toBe('$wire.open /* comment */ (user)')
        expect(contextualizeExpression('open = !open', mockEl, true)).toBe('open = !open')
    })

    it('nested alpine scopes', () => {
        let parentEl = {
            _x_dataStack: [{ user: {} }],
            hasAttribute: () => false,
            parentElement: null,
        }

        let childEl = {
            _x_dataStack: [{ item: {} }],
            hasAttribute: () => false,
            parentElement: parentEl,
        }

        expect(contextualizeExpression('item', childEl)).toBe('item')
        expect(contextualizeExpression('user', childEl)).toBe('user')
        expect(contextualizeExpression('other', childEl)).toBe('$wire.other')
    })

    it('$-prefixed alpine scope keys are not skipped', () => {
        let mockEl = {
            _x_dataStack: [{ $set: () => {} }],
            hasAttribute: () => false,
            parentElement: null,
        }

        expect(contextualizeExpression("$set('foo', 'bar')", mockEl)).toBe('$wire.$set(\'foo\', \'bar\')')
    })

    it('stops at livewire component root', () => {
        let rootEl = {
            _x_dataStack: [{ outsideVar: {} }],
            hasAttribute: (attr) => attr === 'wire:id',
            parentElement: {
                _x_dataStack: [{ aboveComponent: {} }],
                hasAttribute: () => false,
                parentElement: null,
            },
        }

        let childEl = {
            _x_dataStack: [{ innerVar: {} }],
            hasAttribute: () => false,
            parentElement: rootEl,
        }

        // innerVar and outsideVar are within the component, so they're skipped
        expect(contextualizeExpression('innerVar', childEl)).toBe('innerVar')
        expect(contextualizeExpression('outsideVar', childEl)).toBe('outsideVar')
        // aboveComponent is above the wire:id root, so it gets prefixed
        expect(contextualizeExpression('aboveComponent', childEl)).toBe('$wire.aboveComponent')
    })

    it('teleported elements use the alpine scopes around their template', () => {
        let rootEl = {
            _x_dataStack: [{ outsideVar: {} }],
            hasAttribute: (attr) => attr === 'wire:id',
            parentElement: {
                _x_dataStack: [{ aboveComponent: {} }],
                hasAttribute: () => false,
                parentElement: null,
            },
        }

        let templateEl = {
            hasAttribute: () => false,
            parentElement: rootEl,
        }

        // Simulate real Alpine behavior: x-teleport moves the element, gives it an empty
        // scope of its own and links it back to its template...
        let teleportedEl = {
            _x_dataStack: [{}, { outsideVar: {} }, { aboveComponent: {} }],
            _x_teleportBack: templateEl,
            hasAttribute: () => false,
            parentElement: {
                _x_dataStack: [{ aroundTarget: {} }],
                hasAttribute: () => false,
                parentElement: null,
            },
        }

        let childEl = {
            _x_dataStack: [{ innerVar: {} }],
            hasAttribute: () => false,
            parentElement: teleportedEl,
        }

        // innerVar and outsideVar are within the component, so they're skipped
        expect(contextualizeExpression('innerVar', childEl)).toBe('innerVar')
        expect(contextualizeExpression('outsideVar', childEl)).toBe('outsideVar')
        // aboveComponent is above the wire:id root, so it gets prefixed
        expect(contextualizeExpression('aboveComponent', childEl)).toBe('$wire.aboveComponent')
        // aroundTarget is only around the place the element was moved to, so it gets prefixed
        expect(contextualizeExpression('aroundTarget', childEl)).toBe('$wire.aroundTarget')
    })

    it('parent alpine scope does not leak across livewire component boundary', () => {
        // Simulate real Alpine behavior: when x-data is on the wire:id element,
        // Alpine's addScopeToNode sets _x_dataStack = [ownData, ...parentDataStack].
        // The parent scope should NOT cause identifiers to be skipped.
        let parentScope = { exampleFunction: () => {} }

        let rootEl = {
            _x_dataStack: [{ childVar: {} }, parentScope],
            hasAttribute: (attr) => attr === 'wire:id',
            parentElement: null,
        }

        let childEl = {
            hasAttribute: () => false,
            parentElement: rootEl,
        }

        // childVar is the component's own x-data, should be skipped
        expect(contextualizeExpression('childVar', childEl)).toBe('childVar')
        // exampleFunction is from parent scope, should be prefixed with $wire
        expect(contextualizeExpression('exampleFunction', childEl)).toBe('$wire.exampleFunction')
    })
})
