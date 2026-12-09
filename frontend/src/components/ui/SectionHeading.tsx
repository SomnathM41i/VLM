import type { ReactNode } from 'react'

import { cn } from '@/lib/cn'

interface SectionHeadingProps {
  title: string
  subtitle?: string
  /** Small decorative icon shown before the title, e.g. a crown. */
  icon?: ReactNode
  action?: ReactNode
  className?: string
}

export function SectionHeading({
  title,
  subtitle,
  icon,
  action,
  className,
}: SectionHeadingProps) {
  return (
    <div className={cn('mb-3 flex items-end justify-between gap-3', className)}>
      <div className="flex min-w-0 items-center gap-2">
        {icon ? <span className="shrink-0 text-gold-dark">{icon}</span> : null}
        <div className="min-w-0">
          <h2 className="truncate font-display text-lg font-bold text-ink">{title}</h2>
          {subtitle ? <p className="mt-0.5 text-xs text-muted">{subtitle}</p> : null}
        </div>
      </div>
      {action ? <div className="shrink-0">{action}</div> : null}
    </div>
  )
}
