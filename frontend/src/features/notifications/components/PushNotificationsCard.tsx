import { Bell, BellOff, BellRing, Smartphone } from 'lucide-react'
import { useCallback, useEffect, useState } from 'react'
import type { ReactNode } from 'react'

import { Spinner } from '@/components/loading/Spinner'
import { Button } from '@/components/ui/Button'
import { Card } from '@/components/ui/Card'
import { useAuth } from '@/features/auth/hooks/useAuth'
import { pushService } from '@/features/notifications/services/push.service'
import {
  currentSubscription,
  disablePush,
  enablePush,
  hasWorker,
  PUSH_CHANGED_EVENT,
  pushSupport,
  syncPush,
} from '@/features/notifications/web-push'
import { useToast } from '@/hooks/useToast'
import { toApiError } from '@/services/api-error'

type CardState = 'checking' | 'unsupported' | 'needs-install' | 'no-worker' | 'denied' | 'off' | 'on'

/** Works out what this device can do and whether notifications are on. */
async function detect(): Promise<CardState> {
  const support = pushSupport()
  if (support !== 'supported') return support
  if (Notification.permission === 'denied') return 'denied'
  if (!(await hasWorker())) return 'no-worker'
  return (await currentSubscription()) && Notification.permission === 'granted' ? 'on' : 'off'
}

function Shell({ icon, title, children }: { icon: ReactNode; title: string; children: ReactNode }) {
  return (
    <Card>
      <div className="flex items-start gap-3">
        <span className="flex size-10 shrink-0 items-center justify-center rounded-full bg-blush text-maroon ring-1 ring-gold/40">
          {icon}
        </span>
        <div className="min-w-0 flex-1">
          <h2 className="text-sm font-semibold text-ink">{title}</h2>
          <div className="mt-1 text-sm text-muted">{children}</div>
        </div>
      </div>
    </Card>
  )
}

/** Lets a member turn push notifications on or off for this device. */
export function PushNotificationsCard() {
  const { user } = useAuth()
  const matriId = user?.profileId ?? ''
  const toast = useToast()
  const [state, setState] = useState<CardState>('checking')
  const [busy, setBusy] = useState<'enable' | 'disable' | 'test' | null>(null)

  const refresh = useCallback(async () => setState(await detect()), [])

  useEffect(() => {
    let cancelled = false
    const update = () => {
      detect().then((next) => {
        if (!cancelled) setState(next)
      })
    }
    update()
    // The automatic prompt can turn notifications on while this card is open.
    window.addEventListener(PUSH_CHANGED_EVENT, update)
    return () => {
      cancelled = true
      window.removeEventListener(PUSH_CHANGED_EVENT, update)
    }
  }, [])

  useEffect(() => {
    if (state === 'on' && matriId) void syncPush(matriId)
  }, [state, matriId])

  async function handleEnable() {
    if (!matriId || busy) return
    setBusy('enable')
    try {
      const permission = await enablePush(matriId)
      if (permission === 'granted') {
        setState('on')
        toast.success('Notifications turned on')
      } else {
        setState(permission === 'denied' ? 'denied' : 'off')
      }
    } catch (error) {
      toast.error('Could not turn on notifications', { description: toApiError(error).message })
      void refresh()
    } finally {
      setBusy(null)
    }
  }

  async function handleDisable() {
    if (!matriId || busy) return
    setBusy('disable')
    try {
      await disablePush(matriId)
      setState('off')
      toast.success('Notifications turned off')
    } catch (error) {
      toast.error('Could not turn off notifications', { description: toApiError(error).message })
    } finally {
      setBusy(null)
    }
  }

  async function handleTest() {
    if (!matriId || busy) return
    setBusy('test')
    try {
      const subscription = await currentSubscription()
      if (!subscription) {
        setState('off')
        return
      }
      await pushService.sendTest(matriId, subscription.endpoint)
      toast.success('Test notification sent', { description: 'It should arrive in a few seconds.' })
    } catch (error) {
      toast.error('Test notification failed', { description: toApiError(error).message })
      void refresh()
    } finally {
      setBusy(null)
    }
  }

  switch (state) {
    case 'checking':
      return (
        <Shell icon={<Spinner className="size-4" />} title="Push notifications">
          Checking this device…
        </Shell>
      )
    case 'unsupported':
      return (
        <Shell icon={<BellOff className="size-5" aria-hidden="true" />} title="Push notifications">
          This browser cannot show notifications. Try Chrome, Edge, Firefox or Safari.
        </Shell>
      )
    case 'needs-install':
      return (
        <Shell icon={<Smartphone className="size-5" aria-hidden="true" />} title="Add the app to your Home Screen">
          On iPhone and iPad, notifications work only in the installed app. Tap Share, then
          Add to Home Screen, and open the app from there.
        </Shell>
      )
    case 'no-worker':
      return (
        <Shell icon={<BellOff className="size-5" aria-hidden="true" />} title="Push notifications">
          Notifications are not available in this build. Reload the page and try again.
        </Shell>
      )
    case 'denied':
      return (
        <Shell icon={<BellOff className="size-5" aria-hidden="true" />} title="Notifications are blocked">
          Allow notifications for this site in your browser settings, then come back here.
        </Shell>
      )
    case 'off':
      return (
        <Shell icon={<Bell className="size-5" aria-hidden="true" />} title="Get notified">
          <p>Know as soon as someone accepts your interest, even when the app is closed.</p>
          <Button
            size="sm"
            className="mt-3"
            onClick={handleEnable}
            disabled={busy !== null}
            leadingIcon={busy === 'enable' ? <Spinner className="size-4" /> : undefined}
          >
            {busy === 'enable' ? 'Turning on…' : 'Turn on notifications'}
          </Button>
        </Shell>
      )
    case 'on':
      return (
        <Shell icon={<BellRing className="size-5" aria-hidden="true" />} title="Notifications are on">
          <p>You will be notified on this device.</p>
          <div className="mt-3 flex flex-wrap gap-2">
            <Button
              size="sm"
              variant="secondary"
              onClick={handleTest}
              disabled={busy !== null}
              leadingIcon={busy === 'test' ? <Spinner className="size-4" /> : undefined}
            >
              Send test notification
            </Button>
            <Button
              size="sm"
              variant="ghost"
              onClick={handleDisable}
              disabled={busy !== null}
              leadingIcon={busy === 'disable' ? <Spinner className="size-4" /> : undefined}
            >
              Turn off
            </Button>
          </div>
        </Shell>
      )
  }
}
