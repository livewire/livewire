import { afterEach, describe, it, vi, expect } from 'vitest'
import { fireAction } from './index'

describe('Request System', () => {
    // Test is incomplete, so we'll skip it for now...
    it.skip('should say hello world', async () => {
        global.fetch = vi.fn(() =>
            Promise.resolve({
                json: () => Promise.resolve(JSON.stringify({
                    components: [
                        {
                            snapshot: JSON.stringify({
                                memo: { id: '1' },
                            }),
                        },
                    ],
                    assets: {},
                })),
            }),
        )

        let component = createComponent()

        let results = await fireAction(component, '$refresh')

        expect(results).toBe('hello world')
    })
})

describe('Request isolation', () => {
    afterEach(() => {
        vi.useRealTimers()
        vi.unstubAllGlobals()
    })

    async function collectRequests(...components) {
        let requests = []

        vi.useFakeTimers()
        vi.stubGlobal('livewireScriptConfig', { uri: '/livewire/update', csrf: 'token' })
        vi.stubGlobal('Alpine', { transaction: callback => callback() })
        vi.stubGlobal('fetch', async (uri, { body }) => {
            let { components } = JSON.parse(body)
            requests.push(components.map(({ snapshot }) => JSON.parse(snapshot).memo.id))

            return Response.json({ components: components.map(({ snapshot }) => ({ snapshot, effects: {} })) })
        })

        let actions = components.map(component => fireAction(component, '$refresh'))

        await vi.runAllTimersAsync()
        await Promise.all(actions)

        return requests
    }

    it('bundles ordinary updates together without making them wait for an isolated component', async () => {
        let requests = await collectRequests(
            createComponent('first'),
            createComponent('isolated', { isIsolated: true }),
            createComponent('second'),
        )

        expect(requests).toEqual([['isolated'], ['first', 'second']])
    })

    it('keeps an isolated lazy load separate from opted-out and already loaded components', async () => {
        let requests = await collectRequests(
            createComponent('lazy', { isLazy: true, isLazyIsolated: true }),
            createComponent('bundled', { isLazy: true, isLazyIsolated: false }),
            createComponent('loaded', { isLazy: true, isLazyIsolated: true, hasBeenLazyLoaded: true }),
        )

        expect(requests).toEqual([['lazy'], ['bundled', 'loaded']])
    })

    it('still sends bound children with their isolated parent', async () => {
        let child = createComponent('child')
        let parent = createComponent('parent', { isIsolated: true })
        parent.getDeepChildrenWithBindings = callback => callback(child)

        expect(await collectRequests(parent, createComponent('other'))).toEqual([['parent', 'child'], ['other']])
    })
})

function createComponent(id = '1', options = {}) {
    return {
        ...options,

        get el() {
            throw new Error('el not implemented')
        },

        id,

        effects: {},

        snapshot: {
            memo: {
                id,
            },
        },

        islands: {},

        getDeepChildrenWithBindings() {},

        getUpdates() {
            //
        },

        getEncodedSnapshotWithLatestChildrenMergedIn() {
            return JSON.stringify(this.snapshot)
        },

        processEffects() {
            //
        },

        mergeNewSnapshot() {
            //
        },
    }
}
