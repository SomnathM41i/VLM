import { Heart, HeartHandshake, Home, Search, UserRound, type LucideIcon } from 'lucide-react'
import { NavLink } from 'react-router-dom'

import { routes } from '@/config/routes'
import { cn } from '@/lib/cn'

interface NavItem {
  label: string
  to: string
  icon: LucideIcon
}

const leftItems: NavItem[] = [
  { label: 'Home', to: routes.home, icon: Home },
  { label: 'Matches', to: routes.matches, icon: HeartHandshake },
]

const rightItems: NavItem[] = [
  { label: 'Interests', to: routes.interests, icon: Heart },
  { label: 'Profile', to: routes.profile, icon: UserRound },
]

function TabLink({ label, to, icon: Icon }: NavItem) {
  return (
    <li className="flex-1">
      <NavLink
        to={to}
        end={to === routes.home}
        className={({ isActive }) =>
          cn(
            'flex h-[var(--app-bottom-nav-height)] flex-col items-center justify-center gap-1 transition active:opacity-60',
            isActive ? 'text-gold-light' : 'text-white/70 hover:text-white',
          )
        }
      >
        {({ isActive }) => (
          <>
            <Icon
              className="size-5"
              strokeWidth={isActive ? 2.3 : 1.8}
              fill={isActive ? 'currentColor' : 'none'}
              fillOpacity={isActive ? 0.18 : 0}
              aria-hidden="true"
            />
            <span className={cn('text-2xs', isActive ? 'font-bold' : 'font-medium')}>{label}</span>
            <span
              aria-hidden="true"
              className={cn('h-0.5 w-5 rounded-full bg-saffron transition', isActive ? 'opacity-100' : 'opacity-0')}
            />
          </>
        )}
      </NavLink>
    </li>
  )
}

/**
 * Persistent mobile tab bar: a maroon bar with a gold top rule and a raised
 * centre Search button.
 *
 * Hidden from the `md` breakpoint, where the header carries navigation instead.
 */
export function BottomNavigation() {
  return (
    <nav
      aria-label="Primary"
      className="fixed inset-x-0 bottom-0 z-40 rounded-t-3xl border-t-2 border-gold/60 bg-maroon pb-safe shadow-nav md:hidden"
    >
      <ul className="mx-auto flex max-w-lg items-stretch px-1">
        {leftItems.map((item) => (
          <TabLink key={item.to} {...item} />
        ))}

        <li className="flex flex-1 justify-center">
          <NavLink
            to={routes.search}
            aria-label="Search"
            className="flex flex-col items-center gap-1 transition active:scale-95"
          >
            {({ isActive }) => (
              <>
                <span
                  className={cn(
                    '-mt-6 flex size-14 items-center justify-center rounded-full border-4 border-ivory shadow-brand ring-1 ring-gold/60',
                    isActive
                      ? 'bg-gold text-maroon-deep'
                      : 'bg-maroon-dark text-gold-light',
                  )}
                >
                  <Search className="size-6" strokeWidth={2.2} aria-hidden="true" />
                </span>
                <span className="text-2xs font-semibold text-white">Search</span>
              </>
            )}
          </NavLink>
        </li>

        {rightItems.map((item) => (
          <TabLink key={item.to} {...item} />
        ))}
      </ul>
    </nav>
  )
}
