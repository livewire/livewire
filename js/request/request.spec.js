import { describe, it, vi, expect, beforeEach, afterEach } from 'vitest'
import { on } from '@/hooks.js'
import { fireAction, interceptAction, interceptMessage, interceptRequest } from './index'

describe('Request System', () => {
    let originalFetch
    let hadScriptConfig
    let originalScriptConfig
    let cleanups = []

    beforeEach(() => {
        originalFetch = global.fetch
        hadScriptConfig = 'livewireScriptConfig' in window
        originalScriptConfig = window.livewireScriptConfig
        window.livewireScriptConfig = { csrf: 'test-token', uri: '/livewire/update' }
    })

    afterEach(() => {
        cleanups.forEach(fn => fn())
        cleanups = []
        global.fetch = originalFetch

        if (hadScriptConfig) {
            window.livewireScriptConfig = originalScriptConfig
        } else {
            delete window.livewireScriptConfig
        }
    })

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

    it('invokes failure and finish handlers without unhandled rejection when reading response body fails', async () => {
        let bodyError = new TypeError('Simulated body failure')
        let events = []
        let failureErrors = []

        global.fetch = vi.fn(() =>
            Promise.resolve({
                ok: true,
                status: 200,
                headers: new Headers(),
                text: () => Promise.reject(bodyError),
            }),
        )

        let finishPromise = new Promise(resolve => {
            cleanups.push(interceptRequest(({ onResponse, onFailure, onFinish }) => {
                onResponse(() => events.push('request:onResponse'))
                onFailure(({ error }) => {
                    events.push('request:onFailure')
                    failureErrors.push(error)
                })
                onFinish(() => {
                    events.push('request:onFinish')
                    resolve()
                })
            }))
        })

        cleanups.push(interceptMessage(({ onFailure, onFinish }) => {
            onFailure(({ error }) => {
                events.push('message:onFailure')
                failureErrors.push(error)
            })
            onFinish(() => events.push('message:onFinish'))
        }))

        cleanups.push(interceptAction(({ onFailure, onFinish }) => {
            onFailure(({ error }) => {
                events.push('action:onFailure')
                failureErrors.push(error)
            })
            onFinish(() => events.push('action:onFinish'))
        }))

        let actionPromise = fireAction(createComponent(), 'save')

        await expect(actionPromise).rejects.toEqual({
            status: null,
            body: null,
            json: null,
            errors: null,
        })

        await finishPromise

        expect(events).toEqual([
            'request:onResponse',
            'request:onFailure',
            'message:onFailure',
            'action:onFailure',
            'action:onFinish',
            'message:onFinish',
            'request:onFinish',
        ])
        expect(failureErrors).toEqual([bodyError, bodyError, bodyError])
    })

    it('invokes failure and finish handlers without unhandled rejection when reading a streamed response fails', async () => {
        let streamError = new TypeError('Simulated stream failure')
        let events = []
        let receivedError = null

        global.fetch = vi.fn(() =>
            Promise.resolve({
                ok: true,
                status: 200,
                headers: new Headers({ 'X-Livewire-Stream': 'true' }),
                body: {
                    getReader: () => ({
                        read: () => Promise.reject(streamError),
                    }),
                },
            }),
        )

        let finishPromise = new Promise(resolve => {
            cleanups.push(interceptRequest(({ onResponse, onStream, onCancel, onFailure, onFinish }) => {
                onResponse(() => events.push('request:onResponse'))
                onStream(() => events.push('request:onStream'))
                onCancel(() => events.push('request:onCancel'))
                onFailure(({ error }) => {
                    events.push('request:onFailure')
                    receivedError = error
                })
                onFinish(() => {
                    events.push('request:onFinish')
                    resolve()
                })
            }))
        })

        cleanups.push(interceptMessage(({ onCancel }) => {
            onCancel(() => events.push('message:onCancel'))
        }))

        let actionPromise = fireAction(createComponent(), 'save')

        await expect(actionPromise).rejects.toEqual({
            status: null,
            body: null,
            json: null,
            errors: null,
        })

        await finishPromise

        expect(events).toEqual([
            'request:onResponse',
            'request:onStream',
            'request:onFailure',
            'request:onFinish',
        ])
        expect(receivedError).toBe(streamError)
    })

    it('does not invoke failure or request finish when body read fails after request cancellation', async () => {
        let rejectBody
        let failureCalled = false
        let requestFinishCalled = false
        let activeRequest

        global.fetch = vi.fn(() =>
            Promise.resolve({
                ok: true,
                status: 200,
                headers: new Headers(),
                text: () => new Promise((_, reject) => {
                    rejectBody = reject
                }),
            }),
        )

        let responseSeen = new Promise(resolve => {
            cleanups.push(interceptRequest(({ request, onResponse, onFailure, onFinish }) => {
                activeRequest = request
                onResponse(() => resolve())
                onFailure(() => { failureCalled = true })
                onFinish(() => { requestFinishCalled = true })
            }))
        })

        let actionPromise = fireAction(createComponent(), 'save')

        await responseSeen
        activeRequest.cancel()
        rejectBody(new DOMException('Aborted', 'AbortError'))

        await expect(actionPromise).rejects.toEqual({
            status: null,
            body: null,
            json: null,
            errors: null,
        })

        // Flush microtasks to confirm no unhandled rejection or delayed callbacks occur
        await new Promise(resolve => setTimeout(resolve, 0))

        expect(failureCalled).toBe(false)
        expect(requestFinishCalled).toBe(false)
    })

    it('skips already-cancelled messages in a bundled request when reading response body fails', async () => {
        let rejectBody
        let bodyError = new TypeError('Bundled body failure')
        let events = []
        let messagesById = {}

        global.fetch = vi.fn(() =>
            Promise.resolve({
                ok: true,
                status: 200,
                headers: new Headers(),
                text: () => new Promise((_, reject) => {
                    rejectBody = reject
                }),
            }),
        )

        let responseSeen
        let finishPromise = new Promise(resolve => {
            responseSeen = new Promise(resolveResponse => {
                cleanups.push(interceptRequest(({ onResponse, onFailure, onFinish }) => {
                    onResponse(() => resolveResponse())
                    onFailure(() => events.push('request:onFailure'))
                    onFinish(() => {
                        events.push('request:onFinish')
                        resolve()
                    })
                }))
            })
        })

        cleanups.push(interceptMessage(({ message, onCancel, onFailure, onFinish }) => {
            let id = message.component.id
            messagesById[id] = message

            onCancel(() => events.push(`message-${id}:onCancel`))
            onFailure(() => events.push(`message-${id}:onFailure`))
            onFinish(() => events.push(`message-${id}:onFinish`))
        }))

        let firstAction = fireAction(createComponent('1'), 'save')
        let secondAction = fireAction(createComponent('2'), 'save')

        // Attach rejection handlers before cancelling/failing
        let firstExpectation = expect(firstAction).rejects.toEqual({
            status: null,
            body: null,
            json: null,
            errors: null,
        })
        let secondExpectation = expect(secondAction).rejects.toEqual({
            status: null,
            body: null,
            json: null,
            errors: null,
        })

        await responseSeen
        messagesById['1'].cancel()
        rejectBody(bodyError)

        await firstExpectation
        await secondExpectation
        await finishPromise

        expect(events).toEqual([
            'message-1:onCancel',
            'message-1:onFinish',
            'request:onFailure',
            'message-2:onFailure',
            'message-2:onFinish',
            'request:onFinish',
        ])
    })

    it('cancels the stream reader and aborts the controller when mid-stream processing throws', async () => {
        let streamCallbackError = new Error('Mid-stream handler failed')
        let readerCancel = vi.fn(() => Promise.resolve())
        let events = []
        let receivedError = null
        let activeRequest = null
        let chunkPayload = new TextEncoder().encode(
            JSON.stringify({ stream: true, body: { id: '1', name: 'out', content: 'hi' }, endStream: true }),
        )

        global.fetch = vi.fn(() =>
            Promise.resolve({
                ok: true,
                status: 200,
                headers: new Headers({ 'X-Livewire-Stream': 'true' }),
                body: {
                    getReader: () => ({
                        read: vi.fn().mockResolvedValueOnce({ done: false, value: chunkPayload }),
                        cancel: readerCancel,
                    }),
                },
            }),
        )

        let finishPromise = new Promise(resolve => {
            cleanups.push(interceptRequest(({ request, onCancel, onFailure, onFinish }) => {
                activeRequest = request
                onCancel(() => events.push('request:onCancel'))
                onFailure(({ error }) => {
                    events.push('request:onFailure')
                    receivedError = error
                })
                onFinish(() => {
                    events.push('request:onFinish')
                    resolve()
                })
            }))
        })

        cleanups.push(interceptMessage(({ onStream, onCancel }) => {
            onStream(() => {
                throw streamCallbackError
            })
            onCancel(() => events.push('message:onCancel'))
        }))

        let actionPromise = fireAction(createComponent('1'), 'save')

        await expect(actionPromise).rejects.toEqual({
            status: null,
            body: null,
            json: null,
            errors: null,
        })

        await finishPromise

        expect(readerCancel).toHaveBeenCalledTimes(1)
        expect(activeRequest.controller.signal.aborted).toBe(true)
        expect(activeRequest.isCancelled()).toBe(false)
        expect(receivedError).toBe(streamCallbackError)
        expect(events).toEqual([
            'request:onFailure',
            'request:onFinish',
        ])
    })

    it('invokes legacy commit fail callbacks when reading a streamed response fails', async () => {
        let streamError = new TypeError('Legacy stream failure')
        let legacyEvents = []

        global.fetch = vi.fn(() =>
            Promise.resolve({
                ok: true,
                status: 200,
                headers: new Headers({ 'X-Livewire-Stream': 'true' }),
                body: {
                    getReader: () => ({
                        read: () => Promise.reject(streamError),
                        cancel: () => Promise.resolve(),
                    }),
                },
            }),
        )

        cleanups.push(on('commit', ({ fail, respond }) => {
            fail(() => legacyEvents.push('commit:fail'))
            respond(() => legacyEvents.push('commit:respond'))
        }))

        let finishPromise = new Promise(resolve => {
            cleanups.push(interceptRequest(({ onFinish }) => {
                onFinish(() => resolve())
            }))
        })

        let actionPromise = fireAction(createComponent('1'), 'save')

        await expect(actionPromise).rejects.toEqual({
            status: null,
            body: null,
            json: null,
            errors: null,
        })

        await finishPromise

        expect(legacyEvents).toEqual([
            'commit:fail',
            'commit:respond',
        ])
    })
})

function createComponent(id = '1') {
    return {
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

        getDeepChildrenWithBindings() {
            return []
        },

        getUpdates() {
            //
        },

        getEncodedSnapshotWithLatestChildrenMergedIn() {
            //
        },

        processEffects() {
            //
        },

        mergeNewSnapshot() {
            //
        },
    }
}