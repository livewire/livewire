import { describe, it, expect, vi, afterEach } from 'vitest'
import { InterceptorRegistry } from '@/request/interceptor'
import Message from '@/request/message'
import { trigger } from '@/hooks'
import { extractDirective } from '@/directives'

// The form lock registers its interceptor once, at import time, so the registry
// must live for the whole file and only per-element interceptors are cleaned up...
let registry = new InterceptorRegistry
let cleanups = []

// Use a standalone registry (backed by the real Message and MessageInterceptor classes)
// so that interceptors fire in exactly the order they do in the browser...
vi.mock('@/request', () => ({
    interceptMessage: callback => registry.addMessageInterceptor(callback),
    interceptAction: () => {},
}))

vi.mock('@/features/supportIslands', () => ({
    closestIsland: () => null,
}))

await import('@/features/supportDisablingFormsDuringRequest')
await import('@/directives/wire-loading')

let component = { id: 'abc', parent: null }

function mountForm() {
    document.body.innerHTML = `
        <form wire:submit="save">
            <input type="text" name="title">
            <button type="submit" wire:loading.attr="disabled" wire:target="save">Save</button>
        </form>
    `

    let form = document.querySelector('form')
    let button = form.querySelector('button')

    let init = (el, name) => trigger('directive.init', {
        el, component, directive: extractDirective(el, name), cleanup: callback => cleanups.push(callback),
    })

    init(form, 'wire:submit')
    init(button, 'wire:loading.attr')
    init(button, 'wire:target')

    return { form, button }
}

function makeMessage() {
    let message = new Message(component)

    message.payload = { updates: {}, calls: [{ method: 'save', params: [] }] }
    message.setInterceptors(registry.getMessageInterceptors(message))

    return message
}

async function submit(form) {
    // Form lock listeners are registered in a setTimeout...
    await new Promise(resolve => setTimeout(resolve, 0))

    form.dispatchEvent(new Event('submit'))
}

describe('wire:loading.attr="disabled" on a submit button inside a wire:submit form', () => {
    afterEach(() => {
        cleanups.forEach(callback => callback())
        cleanups = []
        document.body.innerHTML = ''
    })

    it('re-enables the button after an error response', async () => {
        let { form, button } = mountForm()
        let message = makeMessage()

        await submit(form)
        message.invokeOnSend()
        expect(button.disabled).toBe(true)

        message.invokeOnError({ response: { status: 500 }, body: '', preventDefault() {} })

        expect(button.disabled).toBe(false)
        expect(button.hasAttribute('disabled')).toBe(false)
    })

    it('re-enables the button after a network failure', async () => {
        let { form, button } = mountForm()
        let message = makeMessage()

        await submit(form)
        message.invokeOnSend()

        message.invokeOnFailure(new Error('offline'))

        expect(button.disabled).toBe(false)
        expect(button.hasAttribute('disabled')).toBe(false)
    })

    it('re-enables the button after the request is cancelled', async () => {
        let { form, button } = mountForm()
        let message = makeMessage()

        await submit(form)
        message.invokeOnSend()

        message.invokeOnCancel()

        expect(button.disabled).toBe(false)
        expect(button.hasAttribute('disabled')).toBe(false)
    })
})
