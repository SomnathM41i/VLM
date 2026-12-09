import splashBackground from '@/assets/images/splash-background.webp'
import { BrandLogo } from '@/components/brand/Brand'
import { business } from '@/config/business'

/**
 * Branded startup screen shown while the application initialises.
 *
 * It is a full-screen composition rather than a bare spinner: the logo reveals
 * on a frosted panel and a slim berry-to-magenta bar fills. All motion is CSS
 * driven and collapses automatically under `prefers-reduced-motion`.
 */
export function SplashScreen() {
  return (
    <div
      className="fixed inset-0 z-50 flex flex-col items-center justify-end overflow-hidden bg-cream px-8 pt-safe pb-24"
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
      {/* Blush brand glow behind the panel. */}
      <div
        aria-hidden="true"
        className="pointer-events-none absolute -top-24 left-1/2 size-[22rem] -translate-x-1/2 rounded-full bg-gradient-to-b from-magenta/15 to-transparent blur-2xl"
      />
      <div
        aria-hidden="true"
        className="pointer-events-none absolute -bottom-32 left-1/2 size-[26rem] -translate-x-1/2 rounded-full bg-gradient-to-t from-rose to-transparent blur-3xl"
      />

      {/* Frosted panel keeps the logo legible over the photo without dimming
          the whole background. */}
      <div className="relative flex animate-logo-reveal flex-col items-center rounded-3xl border border-white/70 bg-white/88 px-6 pt-5 pb-6 shadow-card backdrop-blur-md">
        <BrandLogo width={208} className="h-auto w-52 sm:w-60" />

        <p className="mt-3 text-xs font-semibold tracking-[0.14em] text-berry/80" lang="mr">
          {business.subBrand}
        </p>
        <p className="mt-2 max-w-xs text-center text-sm leading-relaxed text-ink" lang="mr">
          {business.tagline}
        </p>

        <div className="mt-5 h-1 w-40 overflow-hidden rounded-full bg-rose">
          <div className="h-full w-full origin-left animate-progress rounded-full bg-gradient-to-r from-berry to-magenta" />
        </div>
      </div>

      <p className="absolute bottom-10 text-2xs tracking-wide text-berry [text-shadow:0_1px_3px_rgba(255,250,252,0.95)]">
        {business.name} — Since {business.since}
      </p>
    </div>
  )
}
