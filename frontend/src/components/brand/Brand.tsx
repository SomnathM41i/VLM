import logo from '@/assets/images/brand-logo.png'
import mark from '@/assets/images/brand-mark.png'
import sun from '@/assets/images/brand-sun.png'
import { business } from '@/config/business'
import { cn } from '@/lib/cn'

/** Intrinsic aspect ratios of the exported artwork (width / height). */
const MARK_RATIO = 240 / 122
const SUN_RATIO = 160 / 137
const LOGO_RATIO = 480 / 511

interface BrandMarkProps {
  /** Rendered height in pixels; width follows the artwork's aspect ratio. */
  size?: number
  className?: string
  /** Leave empty when a visible wordmark sits next to the mark. */
  alt?: string
  /**
   * `full`: the golden sun with the saffron flag.
   * `sun`: the sun alone, for round badges and other compact spots.
   */
  variant?: 'full' | 'sun'
}

/** The emblem: the golden sun with the vibhuti mark (and the saffron flag). */
export function BrandMark({ size = 36, className, alt = '', variant = 'full' }: BrandMarkProps) {
  const isSun = variant === 'sun'
  return (
    <img
      src={isSun ? sun : mark}
      alt={alt}
      width={Math.round(size * (isSun ? SUN_RATIO : MARK_RATIO))}
      height={size}
      decoding="async"
      className={cn('shrink-0 object-contain', className)}
    />
  )
}

interface BrandLogoProps {
  /** Rendered width in pixels; height follows the artwork's aspect ratio. */
  width?: number
  className?: string
}

/** The complete stacked logo (emblem, wordmark and Matrimony ribbon). */
export function BrandLogo({ width = 240, className }: BrandLogoProps) {
  return (
    <img
      src={logo}
      alt={business.name}
      width={width}
      height={Math.round(width / LOGO_RATIO)}
      decoding="async"
      className={cn('object-contain', className)}
    />
  )
}

interface BrandWordmarkProps {
  className?: string
  /** Render for a maroon background (ivory and gold instead of maroon). */
  onDark?: boolean
  /** Show the Marathi sub-brand line under the wordmark. */
  withSubBrand?: boolean
  subBrandClassName?: string
}

/**
 * Live-text wordmark matching the logo: "Veershaiv Lingayat" in the display
 * serif over a small, letter-spaced gold "Matrimony". Used where the image
 * logo would be too small to read.
 */
export function BrandWordmark({
  className,
  onDark = false,
  withSubBrand = false,
  subBrandClassName,
}: BrandWordmarkProps) {
  return (
    <span className="flex min-w-0 flex-col leading-tight">
      <span
        className={cn(
          'truncate font-display font-bold tracking-tight',
          onDark ? 'text-white' : 'text-maroon',
          className,
        )}
      >
        {business.wordmark.primary}
      </span>
      <span
        className={cn(
          'truncate text-[0.625rem] font-semibold tracking-[0.28em] uppercase',
          onDark ? 'text-gold' : 'text-gold-dark',
        )}
      >
        {business.wordmark.secondary}
      </span>
      {withSubBrand ? (
        <span
          lang="mr"
          className={cn(
            'mt-0.5 truncate text-2xs',
            onDark ? 'text-white/75' : 'text-muted',
            subBrandClassName,
          )}
        >
          {business.subBrand}
        </span>
      ) : null}
    </span>
  )
}

interface BrandDividerProps {
  className?: string
}

/**
 * A fine gold rule with the logo's four-petal ornament at its centre, as on
 * either side of the "Matrimony" ribbon.
 */
export function BrandDivider({ className }: BrandDividerProps) {
  return (
    <div aria-hidden="true" className={cn('flex w-full items-center gap-2.5', className)}>
      <span className="h-px flex-1 bg-gradient-to-r from-transparent to-gold/70" />
      <svg viewBox="0 0 24 24" className="size-4 shrink-0 text-gold" fill="currentColor">
        <path d="M12 1.5c.9 4.6 2.9 7.6 6 9-3.1 1.4-5.1 4.4-6 9-.9-4.6-2.9-7.6-6-9 3.1-1.4 5.1-4.4 6-9Z" />
        <circle cx="3" cy="10.5" r="1.3" />
        <circle cx="21" cy="10.5" r="1.3" />
      </svg>
      <span className="h-px flex-1 bg-gradient-to-l from-transparent to-gold/70" />
    </div>
  )
}
