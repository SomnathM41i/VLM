import type { RazorpayHandlerResponse } from '@/features/membership/services/membership-payment.service'

/** The part of Razorpay Checkout this app uses. */
export interface RazorpayCheckout {
  open: () => void
  on: (
    event: 'payment.failed',
    handler: (response: { error?: { description?: string } }) => void,
  ) => void
}

export interface RazorpayOptions {
  key: string
  amount: number
  currency: string
  name: string
  description: string
  image?: string
  order_id: string
  prefill: { name?: string; email?: string; contact?: string }
  notes: Record<string, string>
  theme: { color: string }
  handler: (response: RazorpayHandlerResponse) => void
  modal: { ondismiss: () => void }
}

declare global {
  interface Window {
    Razorpay?: new (options: RazorpayOptions) => RazorpayCheckout
  }
}

const CHECKOUT_SCRIPT = 'https://checkout.razorpay.com/v1/checkout.js'
let loading: Promise<void> | null = null

/**
 * Loads Razorpay Checkout on first use, so members who never pay never
 * download it. A failed load can be retried.
 */
export function loadRazorpay(): Promise<void> {
  if (window.Razorpay) return Promise.resolve()
  loading ??= new Promise<void>((resolve, reject) => {
    const script = document.createElement('script')
    script.src = CHECKOUT_SCRIPT
    script.async = true
    script.onload = () => (window.Razorpay ? resolve() : reject(new Error('missing')))
    script.onerror = () => reject(new Error('blocked'))
    document.head.appendChild(script)
  }).catch(() => {
    loading = null
    document.querySelector(`script[src="${CHECKOUT_SCRIPT}"]`)?.remove()
    throw new Error('Could not open the payment window. Check your connection and try again.')
  })
  return loading
}
