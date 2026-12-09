/*
 * Web Push handlers, loaded into the generated service worker through
 * `workbox.importScripts` in vite.config.ts. The server sends
 * { title, body, url, type } (webpush-backend/webpush/webpush_functions.php).
 */

// The app lives under the service worker's scope (https://vj.digitalji.in/app/),
// so icons and notification targets resolve against it, not the site root.
const SCOPE = self.registration.scope
const FALLBACK_URL = '/notifications'
const ICON = new URL('icons/pwa-192.png', SCOPE).href

/** Turns an app route such as `/profiles/SM1` into a URL inside the app scope. */
function inScope(path) {
  return new URL(path.replace(/^\//, ''), SCOPE).href
}

/** Only same-site paths may be opened, so a notification never leads off the app. */
function safePath(value) {
  return typeof value === 'string' && value.startsWith('/') && !value.startsWith('//')
    ? value
    : FALLBACK_URL
}

self.addEventListener('push', (event) => {
  let data = {}
  try {
    data = event.data ? event.data.json() : {}
  } catch {
    data = { body: event.data ? event.data.text() : '' }
  }

  event.waitUntil(
    self.registration.showNotification(data.title || 'Veershaiv Lingayat Matrimony', {
      body: data.body || '',
      icon: ICON,
      badge: ICON,
      lang: 'en',
      data: { url: safePath(data.url) },
    }),
  )
})

self.addEventListener('notificationclick', (event) => {
  event.notification.close()
  const target = inScope(safePath(event.notification.data && event.notification.data.url))

  event.waitUntil(
    (async () => {
      const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true })
      for (const client of windows) {
        if (new URL(client.url).origin !== self.location.origin) continue
        await client.focus()
        if ('navigate' in client) {
          try {
            await client.navigate(target)
            return
          } catch {
            // An uncontrolled window cannot be navigated; open a new one below.
          }
        }
      }
      await self.clients.openWindow(target)
    })(),
  )
})
