/**
 * Single place where build-time configuration is read.
 *
 * Nothing else in the app should touch `import.meta.env` directly, so that the
 * environment surface stays small and easy to audit.
 */

function readBoolean(value: string | undefined): boolean {
  return value === 'true' || value === '1'
}

function readNumber(value: string | undefined, fallback: number): number {
  const parsed = Number(value)
  return Number.isFinite(parsed) && parsed > 0 ? parsed : fallback
}

/**
 * Normalises and validates the API base URL.
 *
 * A missing or malformed value is reported in development rather than silently
 * shipping requests to the wrong origin. The value is trimmed and any trailing
 * slash removed so path joins stay predictable.
 */
function readApiBaseUrl(value: string | undefined): string {
  const trimmed = value?.trim() ?? ''
  if (!trimmed) {
    if (import.meta.env.DEV) {
      console.warn('VITE_API_BASE_URL is not set; API requests will fail.')
    }
    return ''
  }

  try {
    const parsed = new URL(trimmed)
    return parsed.toString().replace(/\/$/, '')
  } catch {
    if (import.meta.env.DEV) {
      console.warn(`VITE_API_BASE_URL is not a valid URL: "${trimmed}"`)
    }
    return trimmed.replace(/\/$/, '')
  }
}

/**
 * Host that serves uploaded media (profile photos, documents). Defaults to the
 * API base without its trailing `/apis` segment, which is where the legacy PHP
 * app keeps `/gallary` and `/documents`.
 */
function readMediaBaseUrl(value: string | undefined, apiBaseUrl: string): string {
  const trimmed = value?.trim().replace(/\/$/, '') ?? ''
  if (trimmed) return trimmed
  return apiBaseUrl.replace(/\/apis$/i, '')
}

const apiBaseUrl = readApiBaseUrl(import.meta.env.VITE_API_BASE_URL)

export const env = {
  isDevelopment: import.meta.env.DEV,
  isProduction: import.meta.env.PROD,

  apiBaseUrl,
  mediaBaseUrl: readMediaBaseUrl(import.meta.env.VITE_MEDIA_BASE_URL, apiBaseUrl),
  apiTimeout: readNumber(import.meta.env.VITE_API_TIMEOUT, 15_000),

  /**
   * Preview of the authenticated experience, driven purely by
   * `VITE_ENABLE_DEV_PREVIEW`.
   *
   * The API collection has not been integrated yet, so there is no real session
   * to restore. When this flag is on we render the dashboard with clearly
   * labelled placeholder data instead of pretending authentication works.
   *
   * It defaults to off (the committed `.env.production` sets it false), so a real
   * release never shows placeholder data. A demo deployment opts in explicitly via
   * `.env.production.local`, which is gitignored.
   */
  devPreview: readBoolean(import.meta.env.VITE_ENABLE_DEV_PREVIEW),

  /**
   * Simulated membership checkout, for reviewing the UI without moving money.
   * Off by default, in development too; real payments go through Razorpay.
   * Must stay off in production.
   */
  paymentDemo: readBoolean(import.meta.env.VITE_ENABLE_PAYMENT_DEMO),
} as const
