import { toggleBooleanStateDirective } from './shared'
import { directive, getDirectives } from "@/directives"
import { closestIsland } from '@/features/supportIslands'
import { onNavigationStart } from '@/plugins/navigate/navigation'
import { interceptMessage } from '@/request'
import { listen } from '@/utils'

directive('loading', ({ el, directive, component, cleanup }) => {
    let { targets, inverted } = getTargets(el)

    let [delay, abortDelay] = applyDelay(directive)

    let restoreLoadingState = () => toggleBooleanStateDirective(el, directive, false)
    let activeLoadingCount = 0

    let startLoading = () => {
        if (activeLoadingCount === 0) {
            if (directive.modifiers.includes('class')) {
                let classes = directive.expression.split(' ').filter(String)
                let classStates = classes.map(className => [className, el.classList.contains(className)])

                restoreLoadingState = () => classStates.forEach(([className, wasPresent]) => {
                    el.classList.toggle(className, wasPresent)
                })
            } else if (directive.modifiers.includes('attr')) {
                let attribute = directive.expression
                let value = el.getAttribute(attribute)

                restoreLoadingState = value === null
                    ? () => el.removeAttribute(attribute)
                    : () => el.setAttribute(attribute, value)
            }

            delay(() => toggleBooleanStateDirective(el, directive, true))
        }

        activeLoadingCount++
    }

    let endLoading = () => {
        if (activeLoadingCount === 0) return

        activeLoadingCount--

        if (activeLoadingCount === 0) abortDelay(restoreLoadingState)
    }

    let cleanupA = whenTargetsArePartOfRequest(component, el, targets, inverted, [
        startLoading,
        endLoading,
    ])

    let cleanupB = whenTargetsArePartOfFileUpload(component, targets, [
        startLoading,
        endLoading,
    ])

    cleanup(() => {
        cleanupA()
        cleanupB()
    })
})

function applyDelay(directive) {
    if (! directive.modifiers.includes('delay') || directive.modifiers.includes('none')) return [i => i(), i => i()]

    let duration = 200

    let delayModifiers = {
        'shortest': 50,
        'shorter': 100,
        'short': 150,
        'default': 200,
        'long': 300,
        'longer': 500,
        'longest': 1000,
    }

    Object.keys(delayModifiers).some(key => {
        if (directive.modifiers.includes(key)) {
            duration = delayModifiers[key]

            return true
        }
    })

    let timeout
    let started = false

    return [
        (callback) => { // Initiate delay...
            timeout = setTimeout(() => {
                callback()

                started = true
            }, duration)
        },
        async (callback) => { // Execute or abort...
            if (started) {
                await callback()
                started = false
            } else {
                clearTimeout(timeout)
            }
        },
    ]
}

function whenTargetsArePartOfRequest(component, el, targets, inverted, [ startLoading, endLoading ]) {
    return interceptMessage(({ message, onSend, onSuccess, onCancel, onError, onFailure, onFinish }) => {
        if (component !== message.component) return

        // When explicit targets are set via wire:target, skip island scope filtering
        // and let the target matching handle scoping. This allows wire:loading to
        // respond to any request containing the target, regardless of island boundaries...
        if (targets.length === 0) {
            let island = closestIsland(el)

            // If an island is found, see if the message has an action for the island and return if not...
            if (island && ! message.hasActionForIsland(island)) {
                return
            }

            // If no island is found, see if the message has an action for the component and return if not...
            if (! island && ! message.hasActionForComponent()) {
                return
            }
        }

        let matches = true
        let cleared = false
        let navigationWasStarted = false
        let stopWaitingForNavigation = () => {}

        let finishLoading = () => {
            if (! matches || cleared) return

            stopWaitingForNavigation()

            endLoading()
            cleared = true
        }

        onSend(({ payload }) => {
            if (targets.length > 0 && containsTargets(payload, targets) === inverted) {
                matches = false
            }

            if (! matches) return

            startLoading()
        })

        // Clear loading before morph on success
        onSuccess(({ onEffect }) => {
            // Effects are processed before onEffect runs, so watch this window for a navigation...
            stopWaitingForNavigation = onNavigationStart(navigation => {
                navigationWasStarted = true

                navigation.onDestinationSettled(finishLoading)
            })

            onEffect(() => {
                stopWaitingForNavigation()

                if (navigationWasStarted) return

                finishLoading()
            })
        })

        // Clear loading as soon as a request is cancelled, errors or fails. This must happen
        // before any interceptor's onFinish runs (like the one that re-enables a form locked
        // by wire:submit), otherwise the attribute we restore here would be the stale,
        // already-disabled state captured when loading started and would be re-applied
        // after the form was unlocked...
        let clearOnUnsuccessful = () => {
            stopWaitingForNavigation()

            finishLoading()
        }

        onCancel(clearOnUnsuccessful)
        onError(clearOnUnsuccessful)
        onFailure(clearOnUnsuccessful)

        onFinish(() => {
            stopWaitingForNavigation()

            if (navigationWasStarted) return

            finishLoading()
        })
    })
}

function whenTargetsArePartOfFileUpload(component, targets, [ startLoading, endLoading ]) {
    let eventMismatch = e => {
        let { id, property } = e.detail

        if (id !== component.id) return true
        if (targets.length > 0 && ! targets.map(i => i.target).includes(property)) return true

        return false
    }

    let cleanupA = listen(window, 'livewire-upload-start', e => {
        if (eventMismatch(e)) return

        startLoading()
    })

    let cleanupB = listen(window, 'livewire-upload-finish', e => {
        if (eventMismatch(e)) return

        endLoading()
    })

    let cleanupC = listen(window, 'livewire-upload-error', e => {
        if (eventMismatch(e)) return

        endLoading()
    })

    return () => {
        cleanupA()
        cleanupB()
        cleanupC()
    }
}

function containsTargets(payload, targets) {
    let { updates, calls } = payload

    return targets.some(({ target, params }) => {
        if (params) {
            return calls.some(({ method, params: methodParams }) => {
                return target === method
                    && params === quickHash(JSON.stringify(methodParams))
            })
        }

        let hasMatchingUpdate = Object.keys(updates).some(property => {
            // If the property is nested, like `foo.bar`, we need to check if the root `foo` is the target.
            if (property.includes('.')) {
                let propertyRoot = property.split('.')[0]

                if (propertyRoot === target) return true
            }

            return property === target
        })

        if (hasMatchingUpdate) return true

        if (calls.map(i => i.method).includes(target)) return true
    })
}

function getTargets(el) {
    let directives = getDirectives(el)

    let targets = []

    let inverted = false

    if (directives.has('target')) {
        let directive = directives.get('target')

        if (directive.modifiers.includes("except")) inverted = true

        directive.methods.forEach(({ method, params }) => {
            targets.push({
                target: method,
                params: params && params.length > 0 ? quickHash(JSON.stringify(params)) : undefined
            })
        })
    } else {
        // If there is no wire:target, let's check for the existance of a wire:click="foo" or something,
        // and automatically scope this loading directive to that action.
        let nonActionOrModelLivewireDirectives = [ 'init', 'dirty', 'offline', 'navigate', 'target', 'loading', 'poll', 'ignore', 'key', 'id' ]

        directives
            .all()
            .filter(i => ! nonActionOrModelLivewireDirectives.includes(i.value))
            .map(i => i.expression.split('(')[0])
            .forEach(target => targets.push({ target }))
    }

    return { targets, inverted }
}

function quickHash(subject) {
    return btoa(encodeURIComponent(subject))
}
