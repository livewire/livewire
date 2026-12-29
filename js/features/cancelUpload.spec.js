import { afterEach, describe, expect, it, vi } from 'vitest'
import { cancelUpload, upload } from './supportFileUploads'

describe('cancelUpload', () => {
    afterEach(() => {
        vi.restoreAllMocks()
        vi.unstubAllGlobals()
    })

    function startUpload() {
        let listeners = {}
        let component = {
            $wire: {
                $on: (event, callback) => listeners[event] = callback,
                call: vi.fn(),
            },
        }

        vi.stubGlobal('livewireScriptConfig', { csrf: 'token' })
        let send = vi.spyOn(XMLHttpRequest.prototype, 'send').mockImplementation(() => {})
        let finish = vi.fn()
        let cancel = vi.fn()

        upload(component, 'photo', new File(['photo'], 'photo.txt'), finish, undefined, undefined, cancel)
        listeners['upload:generatedSignedUrl']({ name: 'photo', url: '/upload' })

        return { component, listeners, request: send.mock.contexts[0], finish, cancel }
    }

    it('ignores cancellation while waiting for the server to finish the upload', () => {
        let { component, listeners, request, finish, cancel } = startUpload()
        let onCancel = vi.fn()

        Object.defineProperties(request, {
            readyState: { value: XMLHttpRequest.DONE },
            status: { value: 200 },
            response: { value: JSON.stringify({ paths: ['tmp-photo'] }) },
        })
        request.dispatchEvent(new Event('load'))
        expect(component.$wire.call).toHaveBeenCalledWith('_finishUpload', 'photo', ['tmp-photo'], false, false)

        cancelUpload(component, 'photo', onCancel)
        listeners['upload:finished']({ name: 'photo', tmpFilenames: ['tmp-photo'] })

        expect(cancel).not.toHaveBeenCalled()
        expect(onCancel).not.toHaveBeenCalled()
        expect(finish).toHaveBeenCalledExactlyOnceWith('tmp-photo')
    })

    it('still aborts an in-flight upload and calls both cancellation callbacks', () => {
        let { component, request, finish, cancel } = startUpload()
        let abort = vi.spyOn(request, 'abort')
        let onCancel = vi.fn()

        cancelUpload(component, 'photo', onCancel)

        expect(abort).toHaveBeenCalledOnce()
        expect(cancel).toHaveBeenCalledOnce()
        expect(onCancel).toHaveBeenCalledOnce()
        expect(finish).not.toHaveBeenCalled()
    })
})
