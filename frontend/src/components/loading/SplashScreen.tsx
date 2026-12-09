import splashBackground from '@/assets/images/splash-background.webp'
import { BrandDivider, BrandLogo } from '@/components/brand/Brand'
import { business } from '@/config/business'

/**
 * Branded startup screen shown while the application initialises.
 *
 * It is a full-screen composition rather than a bare spinner: the logo reveals
 * on a frosted ivory panel framed in gold, and a slim maroon-to-gold bar fills. All motion is CSS
 * driven and collapses automatically under `prefers-reduced-motion`.
 */
export function SplashScreen() {
  return (
    <div
      className="fixed inset-0 z-50 flex flex-col items-center justify-end overflow-hidden bg-ivory px-8 pt-safe pb-24"
      role="status"
      aria-live="polite"
      aria-label={`Starting ${business.name}`}
    >
      <img
        src={splashBackground}
        alt=""
        aria-hidden="true"
        fetchPriority="high"
        decoding="async"
        className="absolute inset-0 size-full object-cover"
      />
      {/* Warm gold glow behind the panel. */}
      <div
        aria-hidden="true"
        className="pointer-events-none absolute -top-24 left-1/2 size-[22rem] -translate-x-1/2 rounded-full bg-gradient-to-b from-gold/25 to-transparent blur-2xl"
      />
      <div
        aria-hidden="true"
        className="pointer-events-none absolute -bottom-32 left-1/2 size-[26rem] -translate-x-1/2 rounded-full bg-gradient-to-t from-ivory to-transparent blur-3xl"
      />

      {/* Frosted panel keeps the logo legible over the photo without dimming
          the whole background. */}
      <div className="relative flex animate-logo-reveal flex-col items-center rounded-3xl border border-gold/50 bg-ivory/92 px-6 pt-5 pb-6 shadow-lift backdrop-blur-md">
        <BrandLogo width={208} className="h-auto w-52 sm:w-60" />

        <BrandDivider className="mt-3 w-40" />
        <p className="mt-2 text-xs font-semibold tracking-[0.14em] text-maroon" lang="mr">
          {business.subBrand}
        </p>
        <p className="mt-2 max-w-xs text-center text-sm leading-relaxed text-ink" lang="mr">
          {business.tagline}
        </p>

        <div className="mt-5 h-1 w-40 overflow-hidden rounded-full bg-ivory-dark">
          <div className="h-full w-full origin-left animate-progress rounded-full bg-gradient-to-r from-maroon to-gold" />
        </div>
      </div>

      <p className="absolute bottom-10 rounded-full bg-maroon-deep/70 px-3 py-1 text-2xs tracking-wide text-ivory backdrop-blur-sm">
        {business.name} — Since {business.since}
      </p>
    </div>
  )
}
