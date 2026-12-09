import logo from '@/assets/images/vivaah-journey-logo.webp'
import mark from '@/assets/images/vivaah-journey-mark.webp'
import { business } from '@/config/business'
import { cn } from '@/lib/cn'

/** Intrinsic aspect ratios of the exported artwork (width / height). */
const MARK_RATIO = 400 / 322
const LOGO_RATIO = 776 / 476

interface BrandMarkProps {
  /** Rendered height in pixels; width follows the artwork's aspect ratio. */
  size?: number
  className?: string
  /** Leave empty when a visible wordmark sits next to the mark. */
  alt?: string
}

/** The VJ monogram with the couple: for headers, footers and compact spots. */
export function BrandMark({ size = 36, className, alt = '' }: BrandMarkProps) {
  return (
    <img
      src={mark}
      alt={alt}
      width={Math.round(size * MARK_RATIO)}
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

/** The complete stacked logo (monogram, wordmark and lotus divider). */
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
  /** Show the Marathi sub-brand line under the wordmark. */
  withSubBrand?: boolean
  subBrandClassName?: string
}

/**
 * Live-text wordmark matching the logo: "Vivaah" in deep berry, "Journey" in
 * magenta, set in the display serif. Used where the image logo would be too
 * small to read.
 */
export function BrandWordmark({
  className,
  withSubBrand = false,
  subBrandClassName,
}: BrandWordmarkProps) {
  return (
    <span className="flex min-w-0 flex-col leading-tight">
      <span className={cn('truncate font-display font-bold tracking-tight', className)}>
        <span className="text-berry">Vivaah</span>{' '}
        <span className="text-magenta">Journey</span>
      </span>
      {withSubBrand ? (
        <span lang="mr" className={cn('truncate text-2xs text-muted', subBrandClassName)}>
          {business.subBrand}
        </span>
      ) : null}
    </span>
  )
}

interface LotusDividerProps {
  className?: string
}

/** The thin rule with a lotus at its centre, as under the logo's wordmark. */
export function LotusDivider({ className }: LotusDividerProps) {
  return (
    <div aria-hidden="true" className={cn('flex w-full items-center gap-2.5', className)}>
      <span className="h-px flex-1 bg-gradient-to-r from-transparent to-magenta/60" />
      <svg viewBox="0 0 32 20" className="h-4 w-7 shrink-0 text-magenta" fill="none">
        <g stroke="currentColor" strokeWidth="1.4" strokeLinejoin="round">
          <path d="M16 2c2.6 3 3.4 6.6 0 12.5C12.6 8.6 13.4 5 16 2Z" />
          <path d="M16 14.5c-1.6-4.2-4.8-6.5-9-6.8.6 4.4 3.8 7 9 6.8Z" />
          <path d="M16 14.5c1.6-4.2 4.8-6.5 9-6.8-.6 4.4-3.8 7-9 6.8Z" />
          <path d="M16 15.5c-3.4.4-7.6-.6-12-3.2 2.4 3.6 6.8 5.4 12 5.2 5.2.2 9.6-1.6 12-5.2-4.4 2.6-8.6 3.6-12 3.2Z" />
        </g>
      </svg>
      <span className="h-px flex-1 bg-gradient-to-l from-transparent to-magenta/60" />
    </div>
  )
}
