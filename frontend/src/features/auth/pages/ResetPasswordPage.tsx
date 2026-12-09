import { ChevronLeft, CircleCheck, Lock, TriangleAlert } from 'lucide-react'
import { useEffect, useState } from 'react'
import type { FormEvent } from 'react'
import { Link, useSearchParams } from 'react-router-dom'

import loginBackground from '@/assets/images/splash-background.webp'
import { Button } from '@/components/ui/Button'
import { Spinner } from '@/components/loading/Spinner'
import { TextField } from '@/components/ui/TextField'
import { routes } from '@/config/routes'
import { authService } from '@/features/auth/services/auth.service'
import { toApiError } from '@/services/api-error'

/** Same rules as `reset-password.php`, checked here so the member sees them before submitting. */
const MIN_LENGTH = 5

function passwordProblem(password: string): string | undefined {
  if (/\s/.test(password)) return 'Password must not contain spaces'
  if (password.length < MIN_LENGTH) return `Use at least ${MIN_LENGTH} characters`
  return undefined
}

type LinkState =
  | { status: 'checking' }
  | { status: 'valid'; name: string; profileId: string }
  | { status: 'invalid'; message: string }
  | { status: 'done' }

/**
 * Reset password, opened from the emailed link (`/reset-password?token=…`).
 * The token is checked first so an expired or used link says so straight away
 * instead of after the member has typed a new password.
 */
export function ResetPasswordPage() {
  const [params] = useSearchParams()
  const token = params.get('token')?.trim() ?? ''

  const [link, setLink] = useState<LinkState>(
    token ? { status: 'checking' } : { status: 'invalid', message: 'This reset link is incomplete. Please request a new one.' },
  )
  const [retryNonce, setRetryNonce] = useState(0)
  const [password, setPassword] = useState('')
  const [confirm, setConfirm] = useState('')
  const [submitting, setSubmitting] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [checkFailed, setCheckFailed] = useState(false)

  useEffect(() => {
    if (!token) return
    let cancelled = false
    authService
      .verifyResetToken(token)
      .then((member) => {
        if (!cancelled) setLink({ status: 'valid', ...member })
      })
      .catch((err: unknown) => {
        if (cancelled) return
        const apiError = toApiError(err)
        // A network or server fault is not proof the link is bad; let the member retry.
        setCheckFailed(
          apiError.isNetworkError || apiError.status !== null || apiError.code === 'bad_response',
        )
        setLink({ status: 'invalid', message: apiError.message })
      })
    return () => {
      cancelled = true
    }
  }, [token, retryNonce])

  const problem = password ? passwordProblem(password) : undefined
  const mismatch = confirm.length > 0 && confirm !== password
  const canSubmit = !submitting && !!password && !problem && confirm === password

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (!canSubmit) return
    setSubmitting(true)
    setError(null)

    try {
      await authService.resetPassword(token, password, confirm)
      setLink({ status: 'done' })
    } catch (err) {
      setError(toApiError(err).message)
    } finally {
      setSubmitting(false)
    }
  }

  function retryCheck() {
    setCheckFailed(false)
    setLink({ status: 'checking' })
    setRetryNonce((value) => value + 1)
  }

  return (
    <div className="relative flex flex-1 flex-col px-6 pt-safe pb-safe">
      <img
        src={loginBackground}
        alt=""
        aria-hidden="true"
        decoding="async"
        className="absolute inset-0 size-full object-cover"
      />

      <header className="relative flex h-14 items-center">
        <Link
          to={routes.login}
          aria-label="Back to login"
          className="-ml-2 flex size-9 items-center justify-center rounded-full border border-gold/40 bg-white/85 text-maroon shadow-sm backdrop-blur-sm transition hover:bg-white"
        >
          <ChevronLeft className="size-5" aria-hidden="true" />
        </Link>
      </header>

      <div className="relative flex flex-1 flex-col justify-end pt-6 pb-8">
        <div className="rounded-3xl border border-gold/40 bg-white/92 p-6 shadow-lift backdrop-blur-md">
          {link.status === 'checking' ? (
            <div role="status" className="flex items-center gap-3 py-6 text-sm text-muted">
              <Spinner className="size-5 text-maroon" />
              Checking your reset link…
            </div>
          ) : link.status === 'invalid' ? (
            <div role="alert">
              <span className="flex size-11 items-center justify-center rounded-full bg-blush text-maroon ring-1 ring-gold/40">
                <TriangleAlert className="size-5" aria-hidden="true" />
              </span>
              <h1 className="mt-4 font-display text-2xl font-bold text-maroon">
                {checkFailed ? 'Could not check the link' : 'Link not valid'}
              </h1>
              <p className="mt-1.5 text-sm text-muted">{link.message}</p>

              {checkFailed ? (
                <Button fullWidth size="lg" className="mt-6" onClick={retryCheck}>
                  Try again
                </Button>
              ) : (
                <Link
                  to={routes.forgotPassword}
                  className="mt-6 flex h-12 items-center justify-center rounded-full bg-maroon text-sm font-semibold text-white shadow-brand transition hover:bg-maroon-dark"
                >
                  Request a new link
                </Link>
              )}
              <Link
                to={routes.login}
                className="mt-4 block text-center text-sm font-semibold text-maroon"
              >
                Back to login
              </Link>
            </div>
          ) : link.status === 'done' ? (
            <div role="status">
              <span className="flex size-11 items-center justify-center rounded-full bg-blush text-maroon ring-1 ring-gold/40">
                <CircleCheck className="size-5" aria-hidden="true" />
              </span>
              <h1 className="mt-4 font-display text-2xl font-bold text-maroon">Password changed</h1>
              <p className="mt-1.5 text-sm text-muted">
                Log in with your new password. This reset link no longer works.
              </p>
              <Link
                to={routes.login}
                replace
                className="mt-6 flex h-12 items-center justify-center rounded-full bg-maroon text-sm font-semibold text-white shadow-brand transition hover:bg-maroon-dark"
              >
                Log in
              </Link>
            </div>
          ) : (
            <>
              <h1 className="font-display text-2xl font-bold text-maroon">Set a new password</h1>
              <p className="mt-1.5 text-sm text-muted">
                {link.name ? `${link.name}, choose` : 'Choose'} a new password for{' '}
                {link.profileId ? <span className="font-semibold text-ink">{link.profileId}</span> : 'your account'}.
              </p>

              <form className="mt-6 space-y-4" onSubmit={handleSubmit} noValidate>
                {/* Lets password managers save the new password against the right account. */}
                <input
                  type="text"
                  name="username"
                  autoComplete="username"
                  value={link.profileId}
                  readOnly
                  hidden
                />
                <TextField
                  label="New password"
                  name="new-password"
                  type="password"
                  autoComplete="new-password"
                  leadingIcon={<Lock className="size-4" />}
                  value={password}
                  onChange={(event) => setPassword(event.target.value)}
                  hint={`At least ${MIN_LENGTH} characters, no spaces`}
                  error={problem}
                  required
                />
                <TextField
                  label="Confirm new password"
                  name="confirm-password"
                  type="password"
                  autoComplete="new-password"
                  leadingIcon={<Lock className="size-4" />}
                  value={confirm}
                  onChange={(event) => setConfirm(event.target.value)}
                  error={mismatch ? 'Passwords do not match' : undefined}
                  required
                />

                {error ? (
                  <p role="alert" className="text-sm text-danger">
                    {error}{' '}
                    {/expired|invalid/i.test(error) ? (
                      <Link to={routes.forgotPassword} className="font-semibold underline">
                        Request a new link
                      </Link>
                    ) : null}
                  </p>
                ) : null}

                <Button
                  type="submit"
                  fullWidth
                  size="lg"
                  disabled={!canSubmit}
                  leadingIcon={submitting ? <Spinner className="size-4" /> : undefined}
                >
                  {submitting ? 'Saving…' : 'Change password'}
                </Button>
              </form>
            </>
          )}
        </div>
      </div>
    </div>
  )
}
