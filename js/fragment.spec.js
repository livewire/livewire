import { describe, it, expect, afterEach } from 'vitest'
import { findFragment } from './fragment'

function islandStartMarker(name) {
    return document.createComment(`[if FRAGMENT:type=island|name=${name}]`)
}

function islandEndMarker(name) {
    return document.createComment(`[if ENDFRAGMENT:type=island|name=${name}]`)
}

function buildIsland(name, content = '') {
    let wrapper = document.createElement('div')

    wrapper.appendChild(islandStartMarker(name))
    wrapper.appendChild(document.createTextNode(content))
    wrapper.appendChild(islandEndMarker(name))

    return wrapper
}

// Alpine clones an x-teleport template's contents into the target element and
// keeps the clone on the template as `_x_teleport`.
function buildTeleport(root, target) {
    let template = document.createElement('template')

    template._x_teleport = target

    root.appendChild(template)

    return template
}

let mounted = []

function mount(el) {
    document.body.appendChild(el)

    mounted.push(el)

    return el
}

afterEach(() => {
    mounted.forEach(el => el.remove())

    mounted = []
})

describe('findFragment', () => {
    it('finds a fragment inside a teleported template clone', () => {
        let root = document.createElement('div')

        let target = mount(buildIsland('note'))

        buildTeleport(root, target)

        let fragment = findFragment(root, { isMatch: ({ name }) => name === 'note' })

        expect(fragment).not.toBeNull()
        expect(fragment.metadata.name).toBe('note')
    })

    it('finds a fragment nested deeper inside a teleported template clone', () => {
        let root = document.createElement('div')

        let target = mount(document.createElement('div'))
        let island = buildIsland('note')

        target.appendChild(island)

        buildTeleport(root, target)

        let fragment = findFragment(root, { isMatch: ({ name }) => name === 'note' })

        expect(fragment).not.toBeNull()
    })

    it('stops at a nested component inside a teleported template clone', () => {
        let root = document.createElement('div')

        let target = mount(document.createElement('div'))
        let nested = document.createElement('div')

        nested.setAttribute('wire:id', 'nested')

        nested.appendChild(buildIsland('note'))
        target.appendChild(nested)

        buildTeleport(root, target)

        let fragment = findFragment(root, {
            isMatch: ({ name }) => name === 'note',
            hasReachedBoundary: ({ el }) => el.hasAttribute('wire:id'),
        })

        expect(fragment).toBeNull()
    })

    it('returns null when the teleported clone holds no matching fragment', () => {
        let root = document.createElement('div')

        let target = mount(buildIsland('note'))

        buildTeleport(root, target)

        let fragment = findFragment(root, { isMatch: ({ name }) => name === 'other' })

        expect(fragment).toBeNull()
    })
})
