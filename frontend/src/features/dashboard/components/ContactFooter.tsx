import { MapPin, Phone } from 'lucide-react'

import { BrandDivider, BrandMark, BrandWordmark } from '@/components/brand/Brand'
import { business } from '@/config/business'

const mapsHref = `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(
  business.address.mapsQuery,
)}`

/** Brand footer with the centre's verified contact details. */
export function ContactFooter() {
  return (
    <footer
      aria-label="Centre contact details"
      className="overflow-hidden rounded-card border border-gold/30 bg-surface p-5 shadow-card"
    >
      <div className="flex items-center gap-3">
        <BrandMark size={36} />
        <BrandWordmark withSubBrand className="text-base" />
      </div>

      <ul className="mt-4 space-y-2.5 text-xs">
        <li>
          <a
            href={mapsHref}
            target="_blank"
            rel="noreferrer"
            className="flex items-start gap-2.5 text-muted transition hover:text-maroon"
          >
            <MapPin className="mt-0.5 size-4 shrink-0 text-gold-dark" aria-hidden="true" />
            <span>
              {business.address.line1}
              <br />
              {business.address.line2}
            </span>
          </a>
        </li>
        <li>
          <a
            href={business.phoneHref}
            className="flex items-center gap-2.5 text-muted transition hover:text-maroon"
          >
            <Phone className="size-4 shrink-0 text-gold-dark" aria-hidden="true" />
            {business.phone}
          </a>
        </li>
      </ul>

      <BrandDivider className="mt-5" />
      <p className="mt-2 text-center text-2xs text-muted">
        {business.name} · <span lang="mr">{business.subBrand}</span> — Since {business.since}
      </p>
    </footer>
  )
}
