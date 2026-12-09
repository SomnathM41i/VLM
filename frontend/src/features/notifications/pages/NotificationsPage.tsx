import { useEffect, useState } from 'react'
import { Bell, ChevronRight } from 'lucide-react'
import { useNavigate } from 'react-router-dom'

import { Spinner } from '@/components/loading/Spinner'
import { EmptyState } from '@/components/states/EmptyState'
import { ErrorState } from '@/components/states/ErrorState'
import { Card } from '@/components/ui/Card'
import { Page } from '@/components/ui/Page'
import { profilePath, routes } from '@/config/routes'
import { useAuth } from '@/features/auth/hooks/useAuth'
import { PushNotificationsCard } from '@/features/notifications/components/PushNotificationsCard'
import {
  notificationsService,
  type AppNotification,
} from '@/features/notifications/services/notifications.service'
import { cn } from '@/lib/cn'

/**
 * Where tapping a notification goes. Contact views stay anonymous, so they
 * never link to the viewer even though the API returns their id.
 */
function targetOf(item: AppNotification): string | null {
  switch (item.type) {
    case 'INTEREST_NOTIFICATION':
      return routes.interests
    case 'INTEREST_ACCEPTED':
      return item.matchingId ? profilePath(item.matchingId) : routes.interests
    case 'MEMBERSHIP_ACTIVATED':
      return routes.profileMembership
    default:
      return null
  }
}

function errorMessage(err: unknown): string {
  return err instanceof Error ? err.message : 'Could not load notifications.'
}

/** Push settings for this device, then the member's notifications, newest first. */
export function NotificationsPage() {
  const { user } = useAuth()
  const matriId = user?.profileId
  const navigate = useNavigate()

  const [items, setItems] = useState<AppNotification[] | null>(null)
  const [page, setPage] = useState(0)
  const [totalPages, setTotalPages] = useState(0)
  const [error, setError] = useState<string | null>(null)
  const [pendingMore, setPendingMore] = useState(false)
  const [moreError, setMoreError] = useState<string | null>(null)
  const [nonce, setNonce] = useState(0)

  useEffect(() => {
    if (!matriId) return
    let cancelled = false

    notificationsService
      .list(matriId, 1)
      .then((result) => {
        if (cancelled) return
        setItems(result.items)
        setPage(result.page)
        setTotalPages(result.totalPages)
      })
      .catch((err: unknown) => {
        if (!cancelled) setError(errorMessage(err))
      })

    return () => {
      cancelled = true
    }
  }, [matriId, nonce])

  function retry() {
    setItems(null)
    setError(null)
    setNonce((value) => value + 1)
  }

  function loadMore() {
    if (!matriId || pendingMore) return
    setPendingMore(true)
    setMoreError(null)

    notificationsService
      .list(matriId, page + 1)
      .then((result) => {
        setItems((current) => {
          const existing = current ?? []
          const seen = new Set(existing.map((item) => item.id))
          return [...existing, ...result.items.filter((item) => !seen.has(item.id))]
        })
        setPage(result.page)
        setTotalPages(result.totalPages)
      })
      .catch((err: unknown) => setMoreError(errorMessage(err)))
      .finally(() => setPendingMore(false))
  }

  function open(item: AppNotification) {
    if (!item.seen && matriId) {
      setItems((current) =>
        current?.map((entry) => (entry.id === item.id ? { ...entry, seen: true } : entry)) ?? current,
      )
      // Best effort: a failure only means it shows as unread next time.
      void notificationsService.markSeen(matriId, item.id).catch(() => undefined)
    }
    const target = targetOf(item)
    if (target) void navigate(target)
  }

  function renderList() {
    if (error) return <ErrorState description={error} onRetry={retry} />

    if (items === null) {
      return (
        <div className="flex items-center justify-center gap-2 py-10 text-sm text-muted">
          <Spinner className="size-5" />
          Loading notifications…
        </div>
      )
    }

    if (!items.length) {
      return (
        <EmptyState
          icon={<Bell className="size-5" aria-hidden="true" />}
          title="No notifications yet"
          description="Interests, accepted interests, contact views and membership updates will appear here."
        />
      )
    }

    return (
      <>
        <Card flush>
          <ul className="divide-y divide-line">
            {items.map((item) => {
              const linked = targetOf(item) !== null
              return (
                <li key={item.id}>
                  <button
                    type="button"
                    onClick={() => open(item)}
                    className={cn(
                      'flex w-full items-start gap-3 px-[var(--card-padding)] py-3.5 text-left transition hover:bg-blush/60',
                      !item.seen && 'bg-blush/40',
                    )}
                  >
                    <span
                      aria-hidden="true"
                      className={cn(
                        'mt-1.5 size-2 shrink-0 rounded-full',
                        item.seen ? 'bg-transparent' : 'bg-maroon',
                      )}
                    />
                    <span className="min-w-0 flex-1">
                      <span className="flex items-baseline justify-between gap-3">
                        <span
                          className={cn('text-sm text-ink', item.seen ? 'font-medium' : 'font-semibold')}
                        >
                          {item.title}
                        </span>
                        <span className="shrink-0 text-2xs text-muted">{item.timeAgo}</span>
                      </span>
                      {item.message ? (
                        <span className="mt-0.5 block text-xs leading-relaxed whitespace-pre-line text-muted">
                          {item.message}
                        </span>
                      ) : null}
                      <span className="sr-only">{item.seen ? 'Read' : 'Unread'}</span>
                    </span>
                    {linked ? (
                      <ChevronRight className="mt-1 size-4 shrink-0 text-muted/50" aria-hidden="true" />
                    ) : null}
                  </button>
                </li>
              )
            })}
          </ul>
        </Card>

        {page < totalPages ? (
          <div className="flex flex-col items-center gap-2 py-3">
            {moreError ? (
              <p role="alert" className="text-xs text-danger">
                {moreError}
              </p>
            ) : null}
            <button
              type="button"
              disabled={pendingMore}
              onClick={loadMore}
              className="inline-flex items-center gap-2 rounded-full border border-line-strong px-6 py-2.5 text-sm font-semibold text-maroon hover:bg-blush disabled:opacity-55"
            >
              {pendingMore ? <Spinner className="size-3.5" label="Loading more" /> : null}
              {pendingMore ? 'Loading…' : moreError ? 'Retry' : 'Load more'}
            </button>
          </div>
        ) : null}
      </>
    )
  }

  return (
    <Page title="Notifications" subtitle="Updates about your account and profiles.">
      <PushNotificationsCard />
      <section aria-label="Your notifications">{renderList()}</section>
    </Page>
  )
}
