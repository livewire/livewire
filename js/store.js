import { Component } from "@/component";
import { trigger } from "@/hooks";
import { walkBackwards, walkUpwards } from "./utils";
import { extractFragmentMetadataFromMarkerNode, isEndFragmentMarker, isStartFragmentMarker } from "./fragment";

let components = {}

export function initComponent(el) {
    let component = new Component(el)

    if (components[component.id]) throw 'Component already registered'

    let cleanup = (i) => component.addCleanup(i)

    trigger('component.init', { component, cleanup })

    components[component.id] = component

    // Process initial effects after registering so mount-time effects like `$this->js()` can resolve `$wire`...
    component.processEffects(component.effects)

    trigger('component.initialized', { component })

    return component
}

export function destroyComponent(id) {
    let component = components[id]

    if (! component) return

    component.cleanup()

    delete components[id]
}

export function hasComponent(id) {
    return !! components[id]
}

export function findComponent(id, strict = true) {
    let component = components[id]

    if (! component) {
        if (strict) throw 'Component not found: ' + id

        return
    }

    return component
}

export function findComponentByEl(el, strict = true) {
    let componentId = walkUpwards(el, (node, { stop }) => {
        if (node.__livewire) return stop(node.__livewire.id)

        // Only a slot start marker among the previous siblings can hand this node to
        // another component. Most parents hold none, so skip the sibling walk there:
        // walking it for every element makes start-up quadratic in long lists.
        if (! mayHoldSlotStartMarker(node.parentNode)) return

        let endMarkers = []

        let slotParentId = walkBackwards(node, (siblingNode, { stop }) => {
            if (isEndFragmentMarker(siblingNode)) {
                let metadata = extractFragmentMetadataFromMarkerNode(siblingNode)

                if (metadata.type !== 'slot') return

                endMarkers.push('a')

                return
            }

            if (isStartFragmentMarker(siblingNode)) {
                let metadata = extractFragmentMetadataFromMarkerNode(siblingNode)

                if (metadata.type !== 'slot') return


                if (endMarkers.length > 0) {
                    endMarkers.pop()
                } else {
                    return stop(metadata.parent)
                }
            }
        })

        if (slotParentId) return stop(slotParentId)
    })

    let component = findComponent(componentId, strict)

    if (! component) {
        if (strict) throw "Could not find Livewire component in DOM tree"

        return
    }

    return component
}

// parent node => whether any of its child nodes is a slot start marker
let slotMarkerParents = new WeakMap()
let slotMarkerObserver = null

function mayHoldSlotStartMarker(parent) {
    // A tree outside the document cannot be observed: walk it as before.
    if (! parent || ! parent.isConnected || typeof MutationObserver === 'undefined') return true

    if (! slotMarkerObserver) {
        slotMarkerObserver = new MutationObserver(forgetChangedParents)

        slotMarkerObserver.observe(document, { childList: true, characterData: true, subtree: true })
    }

    // Apply the DOM changes made since the last lookup before trusting the cache.
    forgetChangedParents(slotMarkerObserver.takeRecords())

    let holds = slotMarkerParents.get(parent)

    if (holds === undefined) {
        holds = false

        for (let child = parent.firstChild; child; child = child.nextSibling) {
            if (isSlotStartMarker(child)) {
                holds = true

                break
            }
        }

        slotMarkerParents.set(parent, holds)
    }

    return holds
}

function forgetChangedParents(records) {
    for (let record of records) {
        if (record.type === 'characterData') {
            if (record.target.parentNode) slotMarkerParents.delete(record.target.parentNode)

            continue
        }

        slotMarkerParents.delete(record.target)

        // A subtree put back into the document may have changed while it was out of it.
        for (let node of record.addedNodes) {
            if (node.nodeType === 1 && node.firstChild && subtreeHasSlotStartMarker(node)) {
                slotMarkerParents = new WeakMap()

                return
            }
        }
    }
}

function subtreeHasSlotStartMarker(el) {
    let walker = document.createTreeWalker(el, NodeFilter.SHOW_COMMENT)

    while (walker.nextNode()) {
        if (isSlotStartMarker(walker.currentNode)) return true
    }

    return false
}

function isSlotStartMarker(node) {
    return isStartFragmentMarker(node) && extractFragmentMetadataFromMarkerNode(node).type === 'slot'
}

export function componentsByName(name) {
    return Object.values(components).filter(component => {
        return name == component.name
    })
}

export function getByName(name) {
    return componentsByName(name).map(i => i.$wire)
}

export function find(id) {
    let component = components[id]

    return component && component.$wire
}

export function first() {
    return Object.values(components)[0].$wire
}

export function all() {
    return Object.values(components)
}
