import { Bell, Menu, X } from 'lucide-react'
import { useEffect, useState } from 'react'
import { Link, NavLink } from 'react-router-dom'

import { BrandMark, BrandWordmark } from '@/components/brand/Brand'
import { IconLink } from '@/components/ui/IconButton'
import { routes, legalRoutes } from '@/config/routes'
import { cn } from '@/lib/cn'

const desktopNavItems = [
  { label: 'Home', to: routes.home, end: true },
  { label: 'Matches', to: routes.matches, end: false },
  { label: 'Search', to: routes.search, end: false },
  { label: 'Shortlist', to: routes.shortlist, end: false },
]

export function AppHeader() {
  const [scrolled, setScrolled] = useState(false)
  const [menuOpen, setMenuOpen] = useState(false)
  useEffect(() => {
    const onScroll = () => setScrolled(window.scrollY > 4)
    onScroll()
    window.addEventListener('scroll', onScroll, { passive: true })
    return () => window.removeEventListener('scroll', onScroll)
  }, [])

  return (
    <header
      className={cn(
        'sticky top-0 z-30 border-b border-gold/40 bg-maroon pt-safe text-white transition-shadow duration-200',
        scrolled ? 'shadow-bar' : 'shadow-none',
      )}
    >
      <div className="relative mx-auto flex h-[var(--app-main-header-height)] max-w-lg items-center justify-between gap-2 px-3 md:max-w-2xl md:px-4">
        <button
          aria-label={menuOpen ? 'Close menu' : 'Open menu'}
          aria-expanded={menuOpen}
          onClick={() => setMenuOpen(!menuOpen)}
          className="flex size-9 items-center justify-center rounded-full text-white transition hover:bg-white/10 md:hidden"
        >
          {menuOpen ? <X className="size-5" /> : <Menu className="size-5" />}
        </button>
        <Link
          to={routes.home}
          aria-label="Home"
          className="absolute left-1/2 flex max-w-[calc(100%-6.5rem)] min-w-0 -translate-x-1/2 items-center gap-2 transition-transform active:scale-95 md:static md:max-w-none md:translate-x-0"
        >
          <span className="flex size-10 shrink-0 items-center justify-center rounded-full bg-ivory shadow-soft ring-2 ring-gold/70">
            <BrandMark variant="sun" size={26} />
          </span>
          <BrandWordmark onDark className="text-[16px]" />
        </Link>
        <nav aria-label="Primary" className="hidden items-center gap-1 md:flex">
          {desktopNavItems.map(({ label, to, end }) => (
            <NavLink
              key={to}
              to={to}
              end={end}
              className={({ isActive }) =>
                cn(
                  'rounded-full px-3 py-1.5 text-xs font-semibold transition',
                  isActive
                    ? 'bg-gold text-maroon-deep'
                    : 'text-white/80 hover:bg-white/10 hover:text-gold-light',
                )
              }
            >
              {label}
            </NavLink>
          ))}
        </nav>
        <div className="flex shrink-0 items-center gap-1.5">
          <IconLink
            label="Notifications"
            to={routes.notifications}
            size="sm"
            variant="plain"
            className="text-white! hover:bg-white/10!"
          >
            <Bell className="size-4.5" aria-hidden="true" />
          </IconLink>
        </div>
        {menuOpen ? (
          <nav
            aria-label="Mobile menu"
            className="absolute top-full left-2 z-50 mt-2 flex max-h-[calc(100dvh-6rem)] w-64 flex-col overflow-y-auto rounded-2xl border border-gold/40 bg-white p-2 shadow-lift md:hidden"
          >
            {[
              ...desktopNavItems,
              { label: 'Interests', to: routes.interests, end: false },
              { label: 'Profile views', to: routes.profileViews, end: false },
              { label: 'Viewed contacts', to: routes.viewedContacts, end: false },
              { label: 'My profile', to: routes.profile, end: false },
              { label: 'Membership plans', to: routes.membership, end: false },
              { label: 'Privacy Policy', to: legalRoutes.privacyPolicy, end: false },
              { label: 'Terms and Conditions', to: legalRoutes.termsConditions, end: false },
              { label: 'Disclaimer', to: legalRoutes.disclaimer, end: false },
            ].map(({ label, to }) => (
              <Link
                key={to}
                to={to}
                onClick={() => setMenuOpen(false)}
                className="rounded-xl px-3 py-2.5 text-sm font-medium text-ink transition hover:bg-ivory hover:text-maroon"
              >
                {label}
              </Link>
            ))}
          </nav>
        ) : null}
      </div>
    </header>
  )
}
