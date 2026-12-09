import { api } from '@/services/api'
import { ApiError } from '@/services/api-error'

/**
 * Web Push endpoints (webpush-backend/apis). Same conventions as the rest of the
 * PHP API: form-encoded POST, HTTP 200 for errors, success decided by `status`.
 */

interface Envelope {
  status?: unknown
  message?: unknown
  data?: unknown
}

/** The parts of a browser PushSubscription the server stores. */
export interface PushDevice {
  endpoint: string
  p256dh: string
  auth: string
}

async function post(path: string, fields: Record<string, string>, fallback: string): Promise<Envelope> {
  const { data } = await api.post<Envelope>(path, new URLSearchParams(fields))
  if (typeof data !== 'object' || data === null) {
    throw new ApiError({ message: 'The server returned an unexpected response. Please try again.' })
  }
  if (String(data.status).trim().toLowerCase() !== 'success') {
    const message = typeof data.message === 'string' && data.message.trim() ? data.message.trim() : fallback
    throw new ApiError({ message })
  }
  return data
}

export const pushService = {
  /** The server's VAPID public key (base64url). */
  async fetchPublicKey(): Promise<string> {
    const data = await post('/vapid-public-key.php', {}, 'Notifications are not available right now.')
    const key = (data.data as { PublicKey?: unknown } | undefined)?.PublicKey
    if (typeof key !== 'string' || !key.trim()) {
      throw new ApiError({ message: 'Notifications are not set up on the server yet.' })
    }
    return key.trim()
  },

  async save(matriId: string, device: PushDevice): Promise<void> {
    await post(
      '/save-push-subscription.php',
      {
        MatriID: matriId,
        Endpoint: device.endpoint,
        P256dh: device.p256dh,
        Auth: device.auth,
        UserAgent: navigator.userAgent.slice(0, 255),
      },
      'Could not turn on notifications. Please try again.',
    )
  },

  async remove(matriId: string, endpoint: string): Promise<void> {
    await post(
      '/remove-push-subscription.php',
      { MatriID: matriId, Endpoint: endpoint },
      'Could not turn off notifications. Please try again.',
    )
  },

  async sendTest(matriId: string, endpoint: string): Promise<void> {
    await post(
      '/send-test-push.php',
      { MatriID: matriId, Endpoint: endpoint },
      'Could not send the test notification. Please try again.',
    )
  },
}
