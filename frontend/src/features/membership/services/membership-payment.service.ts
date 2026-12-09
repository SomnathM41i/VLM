import { business } from '@/config/business'
import type { MembershipPlanOffer } from '@/features/membership/services/membership.service'
import { api } from '@/services/api'
import { ApiError } from '@/services/api-error'

/**
 * Payment boundary for the membership checkout.
 *
 * Live payments use three legacy endpoints. The Razorpay Key Secret lives only
 * on the server, which creates the order from the plan price in its database
 * and verifies the payment signature before activating the plan:
 *
 *   POST /create-payment-order.php  { MatriID, PlanID }
 *   POST /verify-payment.php        { MatriID, local_order_id, razorpay_* }
 *   POST /payment-failed.php        { MatriID, local_order_id, error }
 *
 * `demoMembershipPaymentService` simulates the round trip for UI review. It
 * never moves money and is only used while `env.paymentDemo` is on.
 */
export interface MembershipOrder {
  id: string
  /** Amount in paise, as Razorpay expects. */
  amount: number
  currency: 'INR'
}

export interface MembershipPaymentResult {
  status: 'success'
  paymentId: string
  orderId: string
}

function delay(ms: number): Promise<void> {
  return new Promise((resolve) => setTimeout(resolve, ms))
}

function demoId(prefix: string): string {
  return `${prefix}_demo_${Date.now().toString(36)}${Math.random()
    .toString(36)
    .slice(2, 8)}`
}

export const demoMembershipPaymentService = {
  async createOrder(plan: MembershipPlanOffer): Promise<MembershipOrder> {
    await delay(700)
    return { id: demoId('order'), amount: plan.amount * 100, currency: 'INR' }
  },

  async completePayment(order: MembershipOrder): Promise<MembershipPaymentResult> {
    await delay(1200)
    return { status: 'success', paymentId: demoId('pay'), orderId: order.id }
  },
}

/* ── Live Razorpay flow ─────────────────────────────────────────────────── */

/** What `create-payment-order.php` returns to open Razorpay Checkout. */
export interface RazorpayOrder {
  key: string
  rzpOrderId: string
  /** Our `MAT…` order id; verification and failure reports send it back. */
  localOrderId: string
  amount: number
  amountInPaise: number
  currency: string
  name: string
  description: string
  image: string | null
  prefill: { name?: string; email?: string; contact?: string }
  notes: Record<string, string>
}

/** The fields Razorpay passes to the checkout `handler` after a payment. */
export interface RazorpayHandlerResponse {
  razorpay_payment_id: string
  razorpay_order_id: string
  razorpay_signature: string
}

/** The plan as activated by `verify-payment.php`. */
export interface MembershipActivation {
  paymentId: string
  orderId: string
  amount: number
  plan: string
  durationDays: number | null
  contacts: number | null
  activatedOn: string | null
  expiryDate: string | null
}

interface PaymentEnvelope {
  status?: unknown
  message?: unknown
  data?: Record<string, unknown>
}

function isFailure(status: unknown): boolean {
  if (status === 0 || status === false) return true
  if (typeof status !== 'string') return false
  return ['error', 'failed', 'fail', '0'].includes(status.trim().toLowerCase())
}

function text(value: unknown): string | null {
  if (typeof value === 'number') return String(value)
  return typeof value === 'string' && value.trim() ? value.trim() : null
}

function numberOrNull(value: unknown): number | null {
  if (value === null || value === undefined || value === '') return null
  const parsed = Number(value)
  return Number.isFinite(parsed) ? parsed : null
}

async function post(
  path: string,
  fields: Record<string, string>,
  fallback: string,
): Promise<Record<string, unknown>> {
  const { data } = await api.post<PaymentEnvelope>(path, new URLSearchParams(fields))
  if (typeof data !== 'object' || data === null || Array.isArray(data)) {
    throw new ApiError({
      message: 'The server returned an unexpected response. Please try again.',
    })
  }
  if (isFailure(data.status)) {
    throw new ApiError({ message: text(data.message) ?? fallback })
  }
  return data.data ?? {}
}

export const membershipPaymentService = {
  async createOrder(matriId: string, planId: string): Promise<RazorpayOrder> {
    const d = await post(
      '/create-payment-order.php',
      { MatriID: matriId, PlanID: planId },
      'Could not start the payment. Please try again.',
    )
    const key = text(d.key)
    const rzpOrderId = text(d.rzp_order_id)
    const localOrderId = text(d.local_order_id)
    const amountInPaise = numberOrNull(d.amount_in_paise)
    if (!key || !rzpOrderId || !localOrderId || !amountInPaise) {
      throw new ApiError({ message: 'The payment could not be started. Please try again.' })
    }
    const prefill = (d.prefill ?? {}) as Record<string, unknown>
    const image = text(d.image)
    return {
      key,
      rzpOrderId,
      localOrderId,
      amount: numberOrNull(d.amount) ?? amountInPaise / 100,
      amountInPaise,
      currency: text(d.currency) ?? 'INR',
      name: text(d.name) ?? business.name,
      description: text(d.description) ?? '',
      // Razorpay renders the image in its own window, so it must be absolute.
      image: image && /^https?:\/\//.test(image) ? image : null,
      prefill: {
        name: text(prefill.name) ?? undefined,
        email: text(prefill.email) ?? undefined,
        contact: text(prefill.contact) ?? undefined,
      },
      notes: Object.fromEntries(
        Object.entries((d.notes ?? {}) as Record<string, unknown>).map(([k, v]) => [
          k,
          String(v ?? ''),
        ]),
      ),
    }
  },

  async verify(
    matriId: string,
    localOrderId: string,
    response: RazorpayHandlerResponse,
  ): Promise<MembershipActivation> {
    const d = await post(
      '/verify-payment.php',
      { MatriID: matriId, local_order_id: localOrderId, ...response },
      'Your payment could not be confirmed.',
    )
    return {
      paymentId: text(d.payment_id) ?? response.razorpay_payment_id,
      orderId: text(d.order_id) ?? localOrderId,
      amount: numberOrNull(d.amount) ?? 0,
      plan: text(d.plan) ?? '',
      durationDays: numberOrNull(d.duration),
      contacts: numberOrNull(d.contacts),
      activatedOn: text(d.activated_on),
      expiryDate: text(d.expiry_date),
    }
  },

  /** Records a failed attempt; the member may still retry in the same window. */
  async reportFailure(matriId: string, localOrderId: string, error: string): Promise<void> {
    await post(
      '/payment-failed.php',
      { MatriID: matriId, local_order_id: localOrderId, error },
      'Could not record the failed payment.',
    )
  },
}
