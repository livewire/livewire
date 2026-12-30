import { describe, it, expect } from 'vitest'
import Alpine from '../node_modules/alpinejs/dist/module.esm'
import { Component } from './component'
import { dataGet, dataSet } from './utils'

window.Alpine = Alpine
globalThis.Alpine = Alpine

function createComponent(data) {
    let el = document.createElement('div')

    el.setAttribute('wire:id', '1')
    el.setAttribute('wire:snapshot', JSON.stringify({
        data,
        memo: { name: 'test-component' },
    }))
    el.setAttribute('wire:effects', JSON.stringify({}))

    return new Component(el)
}

function resetSnapshot() {
    return JSON.stringify({
        data: { formData: [[], { s: 'arr' }] },
        memo: { name: 'test-component' },
    })
}

describe('Component snapshot merging', () => {
    it('clears stale nested properties when resetting an emptied array back to its initial empty array', () => {
        let component = createComponent({ formData: [[], { s: 'arr' }] })

        let observed = []
        Alpine.effect(() => { observed.push(dataGet(component.$wire, 'formData.firstname')) })

        // Simulate typing into wire:model="formData.firstname" on an initially empty array...
        dataSet(component.$wire, 'formData.firstname', 'abc')

        let updates = component.getUpdates()

        expect(updates).toEqual({ 'formData.firstname': 'abc' })

        // Simulate the server resetting `$formData = []` and sending the fresh snapshot back...
        component.mergeNewSnapshot(resetSnapshot(), {}, updates)

        expect(dataGet(component.$wire, 'formData.firstname')).toBeUndefined()
        expect(component.$wire.formData).toEqual([])
        expect(observed.at(-1)).toBeUndefined()
    })

    it('clears stale string keys set directly on a reactive array', () => {
        let component = createComponent({ formData: [[], { s: 'arr' }] })

        let observed = []
        Alpine.effect(() => { observed.push(dataGet(component.$wire, 'formData.firstname')) })

        component.$wire.formData.firstname = 'abc'

        let updates = component.getUpdates()

        component.mergeNewSnapshot(resetSnapshot(), {}, updates)

        expect(dataGet(component.$wire, 'formData.firstname')).toBeUndefined()
        expect(observed.at(-1)).toBeUndefined()
    })
})
