import { api } from '@/services/api'
import { ApiError } from '@/services/api-error'

/**
 * The member's notification list (`get_notifications.php`, 10 per page) and
 * marking one as read (`update-notification-status.php`). Both are form POSTs
 * with `MatriID`. Rows are written by `notifyMember()` on the server.
 */

interface NotificationRow {
  NotificationID?: string | number
  Title?: string
  Message?: string
  Type?: string
  MatchingID?: string | null
  Timestamp?: string
  TimeAgo?: string
  notification_status?: string | number
}

interface NotificationsResponse {
  status?: unknown
  message?: string
  pagination?: { current_page?: number; total_pages?: number; total_records?: number }
  data?: NotificationRow[]
}

export interface AppNotification {
  id: string
  title: string
  message: string
  type: string
  /** The other member involved, if any. */
  matchingId: string | null
  timeAgo: string
  seen: boolean
}

export interface NotificationsPage {
  items: AppNotification[]
  page: number
  totalPages: number
}

function isSuccess(status: unknown): boolean {
  return String(status ?? '').trim().toLowerCase() === 'success'
}

function mapRow(row: NotificationRow): AppNotification | null {
  const id = String(row.NotificationID ?? '').trim()
  if (!id) return null
  return {
    id,
    title: row.Title?.trim() || 'Notification',
    message: row.Message?.trim() || '',
    type: row.Type?.trim() || 'GENERAL',
    matchingId: row.MatchingID?.trim() || null,
    timeAgo: row.TimeAgo?.trim() || '',
    seen: String(row.notification_status ?? '0') === '1',
  }
}

export const notificationsService = {
  async list(matriId: string, page = 1): Promise<NotificationsPage> {
    const { data } = await api.post<NotificationsResponse>(
      '/get_notifications.php',
      new URLSearchParams({ MatriID: matriId, page: String(page) }),
    )

    if (typeof data !== 'object' || data === null || !isSuccess(data.status)) {
      throw new ApiError({ message: data?.message || 'Could not load notifications.' })
    }

    const items = (Array.isArray(data.data) ? data.data : [])
      .map(mapRow)
      .filter((item): item is AppNotification => item !== null)

    return {
      items,
      page: Number(data.pagination?.current_page) || page,
      // An empty page is always the last one.
      totalPages: items.length ? Number(data.pagination?.total_pages) || page : page,
    }
  },

  /** Marks one notification as read. The server answers an error if it already was. */
  async markSeen(matriId: string, notificationId: string): Promise<void> {
    await api.post(
      '/update-notification-status.php',
      new URLSearchParams({ MatriID: matriId, NotificationID: notificationId }),
    )
  },
}
