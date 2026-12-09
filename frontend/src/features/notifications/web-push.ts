import { pushService, type PushDevice } from '@/features/notifications/services/push.service'

/**
 * Browser side of Web Push: support checks, subscribing and unsubscribing.
 * The subscription lives in the service worker registered by vite-plugin-pwa;
 * its push handler is `public/push-sw.js`.
 */

export type PushSupport =
  /** Push can be used. */
  | 'supported'
  /** iPhone or iPad in a Safari tab: push needs the app added to the Home Screen. */
  | 'needs-install'
  /** No service worker, e.g. `npm run dev`, where the PWA worker is disabled. */
  | 'no-worker'
  | 'unsupported'

function isIos(): boolean {
  return (
    /iPad|iPhone|iPod/.test(navigator.userAgent) ||
    (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1)
  )
}

function isStandalone(): boolean {
  return (
    window.matchMedia('(display-mode: standalone)').matches ||
    (navigator as Navigator & { standalone?: boolean }).standalone === true
  )
}

export function pushSupport(): PushSupport {
  const hasApis = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window
  if (isIos() && !isStandalone()) return 'needs-install'
  return hasApis ? 'supported' : 'unsupported'
}

/** The active service worker registration, or null if none appears within a few seconds. */
async function registration(): Promise<ServiceWorkerRegistration | null> {
  if (!('serviceWorker' in navigator)) return null
  if (!(await navigator.serviceWorker.getRegistration())) {
    // Not registered at all (development build); `ready` would wait forever.
    if (import.meta.env.DEV) return null
  }
  return Promise.race([
    navigator.serviceWorker.ready,
    new Promise<null>((resolve) => setTimeout(() => resolve(null), 5000)),
  ])
}

function base64UrlToBytes(value: string): Uint8Array<ArrayBuffer> {
  const base64 = (value + '='.repeat((4 - (value.length % 4)) % 4)).replace(/-/g, '+').replace(/_/g, '/')
  const raw = atob(base64)
  const bytes = new Uint8Array(new ArrayBuffer(raw.length))
  for (let i = 0; i < raw.length; i++) bytes[i] = raw.charCodeAt(i)
  return bytes
}

function sameKey(a: ArrayBuffer | null | undefined, b: Uint8Array): boolean {
  if (!a || a.byteLength !== b.length) return false
  const view = new Uint8Array(a)
  return view.every((byte, i) => byte === b[i])
}

function toDevice(subscription: PushSubscription): PushDevice {
  const json = subscription.toJSON()
  return { endpoint: subscription.endpoint, p256dh: json.keys?.p256dh ?? '', auth: json.keys?.auth ?? '' }
}

/** This browser's current subscription, if notifications are on. */
export async function currentSubscription(): Promise<PushSubscription | null> {
  const reg = await registration()
  return reg ? reg.pushManager.getSubscription() : null
}

/** True when the service worker needed for push is available. */
export async function hasWorker(): Promise<boolean> {
  return (await registration()) !== null
}

/** Fired on `window` whenever this device's notification state changes. */
export const PUSH_CHANGED_EVENT = 'svr:push-changed'

let enabling: Promise<NotificationPermission> | null = null

/**
 * Asks for permission, subscribes this browser and saves it for the member.
 * Must be called straight from a tap: Safari only shows the prompt for one.
 * Resolves with the permission the member chose. Concurrent calls share one
 * prompt, so the automatic prompt and the card's button cannot both open one.
 */
export function enablePush(matriId: string): Promise<NotificationPermission> {
  enabling ??= subscribe(matriId).finally(() => {
    enabling = null
    window.dispatchEvent(new Event(PUSH_CHANGED_EVENT))
  })
  return enabling
}

async function subscribe(matriId: string): Promise<NotificationPermission> {
  // First, before any other await, so the browser still sees the tap.
  const permission = await Notification.requestPermission()
  if (permission !== 'granted') return permission

  const reg = await registration()
  if (!reg) throw new Error('Notifications need the installed app. Reload and try again.')

  const key = base64UrlToBytes(await pushService.fetchPublicKey())
  let subscription = await reg.pushManager.getSubscription()
  // A subscription made with an old server key cannot receive messages any more.
  if (subscription && !sameKey(subscription.options.applicationServerKey, key)) {
    await subscription.unsubscribe()
    subscription = null
  }
  subscription ??= await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: key })

  await pushService.save(matriId, toDevice(subscription))
  return permission
}

/** Turns notifications off on this browser and tells the server to forget it. */
export async function disablePush(matriId: string): Promise<void> {
  const subscription = await currentSubscription()
  if (!subscription) return
  await pushService.remove(matriId, subscription.endpoint)
  await subscription.unsubscribe()
  window.dispatchEvent(new Event(PUSH_CHANGED_EVENT))
}

/**
 * Re-saves an existing subscription, so the server keeps it linked to whoever
 * is signed in on this device. Silent: failures are ignored.
 */
export async function syncPush(matriId: string): Promise<void> {
  try {
    if (pushSupport() !== 'supported' || Notification.permission !== 'granted') return
    const subscription = await currentSubscription()
    if (subscription) await pushService.save(matriId, toDevice(subscription))
  } catch {
    // Next app start will try again.
  }
}

/**
 * On logout: stop notifications for this device so the next person to use it
 * does not receive them. Never blocks logout for more than a few seconds.
 */
export async function stopPushOnLogout(matriId: string): Promise<void> {
  if (pushSupport() !== 'supported') return
  await Promise.race([
    (async () => {
      const subscription = await currentSubscription()
      if (!subscription) return
      await pushService.remove(matriId, subscription.endpoint).catch(() => undefined)
      await subscription.unsubscribe().catch(() => false)
    })().catch(() => undefined),
    new Promise<void>((resolve) => setTimeout(resolve, 3000)),
  ])
}
