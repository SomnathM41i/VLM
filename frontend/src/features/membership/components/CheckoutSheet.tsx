import { useEffect, useRef, useState } from 'react'
import {
  CheckCircle2,
  Clock,
  CreditCard,
  Landmark,
  Lock,
  ShieldCheck,
  Smartphone,
  X,
} from 'lucide-react'

import { Spinner } from '@/components/loading/Spinner'
import { Badge } from '@/components/ui/Badge'
import { Button } from '@/components/ui/Button'
import { business } from '@/config/business'
import { useAuth } from '@/features/auth/hooks/useAuth'
import { formatAmount, planMeta, planTitle } from '@/features/membership/format'
import { loadRazorpay } from '@/features/membership/razorpay'
import type { MembershipPlanOffer } from '@/features/membership/services/membership.service'
import {
  demoMembershipPaymentService,
  membershipPaymentService,
  type MembershipActivation,
  type MembershipPaymentResult,
  type RazorpayHandlerResponse,
  type RazorpayOrder,
} from '@/features/membership/services/membership-payment.service'
import { toApiError } from '@/services/api-error'

interface CheckoutSheetProps {
  plan: MembershipPlanOffer
  /** Simulated checkout for UI review; no money moves. */
  demo: boolean
  onClose: () => void
}

/**
 * `unconfirmed`: Razorpay took the payment but our server has not confirmed
 * it yet. It must never be shown as a failure, or the member may pay twice.
 */
type CheckoutStatus = 'idle' | 'processing' | 'success' | 'unconfirmed' | 'error'

/** Brand maroon (--color-maroon), for Razorpay's own window, which cannot read our CSS tokens. */
const RAZORPAY_THEME = '#8B0015'

/**
 * Membership checkout sheet.
 *
 * Live: the server creates the Razorpay order, Razorpay Checkout takes the
 * payment, and the server verifies the signature and activates the plan. No
 * key secret ever reaches this component. Demo mode simulates the round trip.
 */
export function CheckoutSheet({ plan, demo, onClose }: CheckoutSheetProps) {
  const { user } = useAuth()
  const matriId = user?.profileId ?? ''
  const [status, setStatus] = useState<CheckoutStatus>('idle')
  const [payment, setPayment] = useState<MembershipPaymentResult | null>(null)
  const [activation, setActivation] = useState<MembershipActivation | null>(null)
  const [error, setError] = useState<string | null>(null)
  /** A paid order awaiting confirmation, kept so verification can be retried. */
  const paidRef = useRef<{ order: RazorpayOrder; response: RazorpayHandlerResponse } | null>(
    null,
  )
  const lastFailureRef = useRef<string | null>(null)
  /** Payment id of a paid-but-unconfirmed order, for display. */
  const [paidPaymentId, setPaidPaymentId] = useState<string | null>(null)

  // The sheet stays put while money is moving or a payment is unconfirmed.
  const locked = status === 'processing' || status === 'unconfirmed'

  useEffect(() => {
    const onKey = (event: KeyboardEvent) => {
      if (event.key === 'Escape' && !locked) onClose()
    }
    window.addEventListener('keydown', onKey)

    const previousOverflow = document.body.style.overflow
    document.body.style.overflow = 'hidden'

    return () => {
      window.removeEventListener('keydown', onKey)
      document.body.style.overflow = previousOverflow
    }
  }, [onClose, locked])

  async function handleDemoPay() {
    setStatus('processing')
    setError(null)

    try {
      const order = await demoMembershipPaymentService.createOrder(plan)
      const result = await demoMembershipPaymentService.completePayment(order)
      setPayment(result)
      setStatus('success')
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Payment could not be completed.')
      setStatus('error')
    }
  }

  async function confirmPayment() {
    const paid = paidRef.current
    if (!paid) return
    setStatus('processing')
    setError(null)
    try {
      setActivation(
        await membershipPaymentService.verify(matriId, paid.order.localOrderId, paid.response),
      )
      setStatus('success')
    } catch (err) {
      setError(toApiError(err).message)
      setStatus('unconfirmed')
    }
  }

  async function handleLivePay() {
    if (!matriId || status === 'processing') return
    setStatus('processing')
    setError(null)
    lastFailureRef.current = null

    let order: RazorpayOrder
    try {
      await loadRazorpay()
      order = await membershipPaymentService.createOrder(matriId, String(plan.id))
    } catch (err) {
      setError(toApiError(err).message)
      setStatus('error')
      return
    }

    const Razorpay = window.Razorpay
    if (!Razorpay) {
      setError('Could not open the payment window. Please try again.')
      setStatus('error')
      return
    }

    const checkout = new Razorpay({
      key: order.key,
      amount: order.amountInPaise,
      currency: order.currency,
      name: order.name,
      description: order.description,
      image: order.image ?? undefined,
      order_id: order.rzpOrderId,
      prefill: order.prefill,
      notes: order.notes,
      theme: { color: RAZORPAY_THEME },
      handler: (response) => {
        paidRef.current = { order, response }
        setPaidPaymentId(response.razorpay_payment_id)
        void confirmPayment()
      },
      modal: {
        ondismiss: () => {
          if (paidRef.current) return
          // Closing after a failed attempt keeps that reason; a plain close
          // means no attempt succeeded, so nothing was charged.
          setError(
            lastFailureRef.current ?? 'Payment cancelled. You have not been charged.',
          )
          setStatus(lastFailureRef.current ? 'error' : 'idle')
        },
      },
    })

    // Razorpay keeps its window open after a failed attempt so the member can
    // try another method; the failure is recorded and shown if they close it.
    checkout.on('payment.failed', (response) => {
      const reason = response.error?.description || 'The payment failed.'
      lastFailureRef.current = reason
      membershipPaymentService
        .reportFailure(matriId, order.localOrderId, reason)
        .catch(() => {
          // Bookkeeping only; the member's next step does not depend on it.
        })
    })

    checkout.open()
  }

  const title = planTitle(plan.name)

  return (
    <div
      className="fixed inset-0 z-50 flex items-end justify-center bg-black/55 backdrop-blur-[2px]"
      onClick={() => {
        if (!locked) onClose()
      }}
    >
      <div
        role="dialog"
        aria-modal="true"
        aria-labelledby="checkout-title"
        onClick={(event) => event.stopPropagation()}
        className="max-h-[92dvh] w-full max-w-lg overflow-y-auto rounded-t-3xl bg-white px-5 pt-3 pb-[calc(1.25rem+env(safe-area-inset-bottom,0px))] shadow-lift md:max-w-xl"
      >
        <div className="mx-auto h-1.5 w-10 rounded-full bg-line-strong" />

        {status === 'success' && (payment || activation) ? (
          <div className="py-6 text-center">
            <span className="mx-auto flex size-16 items-center justify-center rounded-full bg-success-soft text-success">
              <CheckCircle2 className="size-8" aria-hidden="true" />
            </span>
            <h2 id="checkout-title" className="mt-4 text-lg font-semibold text-ink">
              {demo ? 'Demo payment completed' : 'Membership activated'}
            </h2>
            {demo ? (
              <Badge tone="warning" className="mt-2">
                Demo — no money was charged
              </Badge>
            ) : null}
            <p className="mt-3 text-sm text-muted">
              {activation?.plan ? planTitle(activation.plan) : title} ·{' '}
              {formatAmount(activation?.amount || plan.amount)}
            </p>
            {activation?.expiryDate ? (
              <p className="mt-1 text-sm font-semibold text-ink">
                Valid till {activation.expiryDate}
              </p>
            ) : null}
            {activation?.contacts ? (
              <p className="mt-0.5 text-xs text-muted">
                {activation.contacts} contact views available
              </p>
            ) : null}
            <p className="mt-2 text-2xs text-muted">
              Payment ID: {activation?.paymentId ?? payment?.paymentId}
            </p>
            {demo ? (
              <p className="mx-auto mt-4 max-w-xs text-xs leading-relaxed text-muted">
                This is a UI preview. Turn the demo flag off to take real payments.
              </p>
            ) : null}
            <Button fullWidth size="lg" className="mt-5" onClick={onClose}>
              Done
            </Button>
          </div>
        ) : status === 'unconfirmed' && paidPaymentId ? (
          <div className="py-6 text-center">
            <span className="mx-auto flex size-16 items-center justify-center rounded-full bg-warning-soft text-warning">
              <Clock className="size-8" aria-hidden="true" />
            </span>
            <h2 id="checkout-title" className="mt-4 text-lg font-semibold text-ink">
              Payment received, activation pending
            </h2>
            <p className="mx-auto mt-2 max-w-xs text-sm leading-relaxed text-muted">
              Razorpay has taken your payment, but we could not confirm it yet. Do not
              pay again. Try confirming now, or contact the centre with this payment ID.
            </p>
            <p className="mt-3 text-xs font-semibold text-ink">
              Payment ID: {paidPaymentId}
            </p>
            {error ? (
              <p role="alert" className="mt-2 text-xs text-danger">
                {error}
              </p>
            ) : null}
            <Button fullWidth size="lg" className="mt-5" onClick={() => void confirmPayment()}>
              Confirm payment
            </Button>
            <a
              href={business.phoneHref}
              className="mt-3 inline-block text-sm font-semibold text-maroon"
            >
              Call {business.phone}
            </a>
          </div>
        ) : (
          <>
            <div className="mt-4 flex items-start justify-between gap-3">
              <div className="min-w-0">
                <p className="text-2xs font-semibold tracking-wide text-muted uppercase">
                  Secure checkout
                </p>
                <h2 id="checkout-title" className="text-lg font-semibold text-ink">
                  Complete your payment
                </h2>
              </div>
              <button
                type="button"
                aria-label="Close checkout"
                onClick={onClose}
                disabled={locked}
                className="inline-flex size-9 shrink-0 items-center justify-center rounded-full border border-line text-muted transition hover:bg-ivory disabled:opacity-50"
              >
                <X className="size-4.5" aria-hidden="true" />
              </button>
            </div>

            <div className="mt-4 rounded-2xl border border-line bg-white p-4">
              <div className="flex items-start justify-between gap-3">
                <div className="min-w-0">
                  <p className="text-sm font-semibold text-maroon">{title}</p>
                  <p className="mt-0.5 text-xs text-muted">{planMeta(plan)}</p>
                </div>
                <p className="shrink-0 text-xl font-bold tracking-tight text-ink">
                  {formatAmount(plan.amount)}
                </p>
              </div>
              <div className="mt-3 flex items-center justify-between border-t border-line pt-3 text-xs">
                <span className="text-muted">Total payable</span>
                <span className="font-semibold text-ink">
                  {formatAmount(plan.amount)}
                </span>
              </div>
            </div>

            {user ? (
              <div className="mt-3 flex items-center justify-between gap-3 rounded-xl border border-line bg-ivory/60 px-3 py-2.5 text-xs">
                <span className="shrink-0 text-muted">Paying as</span>
                <span className="min-w-0 truncate font-semibold text-ink">
                  {user.name}
                  {user.profileId ? ` · ${user.profileId}` : ''}
                </span>
              </div>
            ) : null}

            {demo ? (
              <div className="mt-3 rounded-xl border border-warning/25 bg-warning-soft/60 p-3">
                <div className="flex items-center gap-2">
                  <Badge tone="warning">Demo</Badge>
                  <p className="text-xs font-semibold text-ink">
                    No money will be charged
                  </p>
                </div>
                <p className="mt-1.5 text-xs leading-relaxed text-muted">
                  This simulates the Razorpay checkout for review.
                </p>
              </div>
            ) : null}

            {error && status !== 'processing' ? (
              <p
                role="alert"
                className="mt-3 rounded-xl border border-danger/25 bg-danger-soft/60 px-3 py-2.5 text-xs text-danger"
              >
                {error}
              </p>
            ) : null}

            <div className="mt-4">
              <div className="mb-3 flex items-center justify-center gap-3 text-2xs text-muted">
                <span className="inline-flex items-center gap-1">
                  <Smartphone className="size-3.5" aria-hidden="true" /> UPI
                </span>
                <span className="inline-flex items-center gap-1">
                  <CreditCard className="size-3.5" aria-hidden="true" /> Cards
                </span>
                <span className="inline-flex items-center gap-1">
                  <Landmark className="size-3.5" aria-hidden="true" /> Net banking
                </span>
              </div>
              <Button
                fullWidth
                size="lg"
                onClick={() => void (demo ? handleDemoPay() : handleLivePay())}
                disabled={status === 'processing' || (!demo && !matriId)}
                leadingIcon={
                  status === 'processing' ? (
                    <Spinner className="size-4" />
                  ) : (
                    <Lock className="size-4" aria-hidden="true" />
                  )
                }
              >
                {status === 'processing'
                  ? 'Processing payment…'
                  : demo
                    ? `Simulate payment · ${formatAmount(plan.amount)}`
                    : `Pay ${formatAmount(plan.amount)}`}
              </Button>
            </div>

            <p className="mt-3 flex items-center justify-center gap-1.5 text-2xs text-muted">
              <ShieldCheck className="size-3.5 text-success" aria-hidden="true" />
              Payments are processed securely by Razorpay
            </p>
            <p className="mt-2 text-center text-2xs text-muted">
              Prefer to pay at the centre?{' '}
              <a href={business.phoneHref} className="font-semibold text-maroon">
                Call {business.phone}
              </a>
            </p>
          </>
        )}
      </div>
    </div>
  )
}
