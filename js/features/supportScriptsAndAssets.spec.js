import { describe, it, expect, vi } from 'vitest'
import { trigger, triggerAsync } from '@/hooks'
import './supportScriptsAndAssets'

describe('Shared assets', () => {
    it.each(['load', 'error'])('waits for the same script across overlapping payloads until %s', async event => {
        let assets = { [event]: `<script src="/shared-${event}.js"></script>` }
        let selector = `script[src="/shared-${event}.js"]`
        let finished = vi.fn()
        let intercept = () => triggerAsync('payload.intercept', { assets }).then(finished)

        let first = intercept()
        let second = intercept()

        // Let both payloads reach the pending script before settling it.
        await new Promise(resolve => setImmediate(resolve))
        expect(document.head.querySelectorAll(selector)).toHaveLength(1)
        expect(finished).not.toHaveBeenCalled()

        document.head.querySelector(selector).dispatchEvent(new Event(event))
        await Promise.all([first, second])
        expect(finished).toHaveBeenCalledTimes(2)

        await intercept()
        expect(document.head.querySelectorAll(selector)).toHaveLength(1)
        document.head.querySelector(selector).remove()
    })

    it('skips assets already included in the initial HTML', async () => {
        trigger('component.init', { component: { snapshot: { memo: { assets: ['initial'] } } } })

        await triggerAsync('payload.intercept', { assets: { initial: '<link rel="stylesheet" href="/initial.css">' } })

        expect(document.head.querySelector('link[href="/initial.css"]')).toBeNull()
    })
})
