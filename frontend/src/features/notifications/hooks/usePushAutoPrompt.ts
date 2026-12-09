import { useEffect } from 'react'

import { useAuth } from '@/features/auth/hooks/useAuth'
import { currentSubscription, enablePush, hasWorker, pushSupport } from '@/features/notifications/web-push'
import { useToast } from '@/hooks/useToast'

const ASKED_KEY = 'svr.push.autoAsked'

function askedThisLaunch(): boolean {
  try {
    return sessionStorage.getItem(ASKED_KEY) === '1'
  } catch {
    return false
  }
}

function markAsked(): void {
  try {
    sessionStorage.setItem(ASKED_KEY, '1')
  } catch {
    // Without storage the prompt may come once more on this launch; harmless.
  }
}

/**
 * Turns notifications on when the app opens, without a trip to the
 * Notifications screen.
 *
 * - Permission already granted but this device not subscribed (for example
 *   after a logout): subscribes silently.
 * - Permission not decided yet: asks on the member's first tap. Browsers only
 *   show the prompt for a tap (Safari ignores it otherwise, and Chrome blocks
 *   sites that ask on load), so this is as automatic as the platform allows.
 *   Asked at most once per app launch.
 * - Blocked, unsupported, or an iPhone Safari tab: does nothing; the
 *   Notifications screen explains what to do.
 */
export function usePushAutoPrompt(): void {
  const { user } = useAuth()
  const toast = useToast()
  const matriId = user?.profileId

  useEffect(() => {
    if (!matriId || pushSupport() !== 'supported') return

    let cancelled = false
    let listening = false

    function onFirstTap() {
      stopListening()
      markAsked()
      enablePush(matriId!)
        .then((permission) => {
          if (permission === 'granted') toast.success('Notifications turned on')
        })
        .catch(() => {
          // The Notifications screen offers the manual route and shows the reason.
        })
    }

    function stopListening() {
      if (!listening) return
      listening = false
      document.removeEventListener('click', onFirstTap, true)
    }

    void (async () => {
      if (!(await hasWorker()) || cancelled) return

      if (Notification.permission === 'granted') {
        if (!(await currentSubscription()) && !cancelled) {
          await enablePush(matriId).catch(() => undefined)
        }
        return
      }

      if (Notification.permission === 'default' && !askedThisLaunch() && !cancelled) {
        listening = true
        document.addEventListener('click', onFirstTap, true)
      }
    })()

    return () => {
      cancelled = true
      stopListening()
    }
  }, [matriId, toast])
}
