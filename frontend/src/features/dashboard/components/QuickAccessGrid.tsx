import { Link } from 'react-router-dom'

import { shortcutTiles } from '@/features/dashboard/config/banners'

/** Shortcut icons into the core matrimonial flows, on a floating white card. */
export function QuickAccessGrid() {
  return (
    <nav
      aria-label="Quick access"
      className="rounded-3xl border border-gold/30 bg-surface px-2 py-3.5 shadow-lift"
    >
      <ul className="grid grid-cols-5 gap-1">
        {shortcutTiles.map(({ label, to, icon: Icon }) => (
          <li key={to}>
            <Link
              to={to}
              className="group flex flex-col items-center gap-1.5 rounded-2xl px-0.5 py-1 text-center transition active:scale-95"
            >
              <span className="flex size-12 items-center justify-center rounded-full border border-gold/50 bg-ivory text-maroon transition group-hover:bg-blush">
                <Icon className="size-[22px]" strokeWidth={1.8} aria-hidden="true" />
              </span>
              <span className="w-full truncate text-2xs leading-tight font-semibold text-ink">
                {label}
              </span>
            </Link>
          </li>
        ))}
      </ul>
    </nav>
  )
}
