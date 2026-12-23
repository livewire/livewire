import { afterEach, expect, it } from 'vitest'
import Alpine from 'alpinejs'
import Morph from '@alpinejs/morph'
import { on } from './hooks'
import { morph, morphFragment } from './morph'

Alpine.plugin(Morph)

afterEach(() => {
    document.body.replaceChildren()
})

it.each(['component', 'island'])('detaches the parsed %s response after morphing responsive images', async type => {
    document.body.innerHTML = '<div><!--start--><p>Before</p><!--end--></div>'

    let el = document.body.firstElementChild
    let component = { el: type === 'component' ? el.firstElementChild : el, effects: {}, snapshotEncoded: '{}' }
    let html = '<p>After<img srcset="/image.jpg 1x"></p>'

    let response
    let off = on('morph.updating', ({ toEl }) => {
        if (toEl.tagName === 'P') response = toEl
    })

    try {
        if (type === 'component') {
            await morph(component, component.el, html)
        } else {
            await morphFragment(component, el.firstChild, el.lastChild, html)
        }
    } finally {
        off()
    }

    expect(el.textContent).toBe('After')
    expect(el.querySelector('img').getAttribute('srcset')).toBe('/image.jpg 1x')
    expect(response.parentNode).toBeNull()
})
