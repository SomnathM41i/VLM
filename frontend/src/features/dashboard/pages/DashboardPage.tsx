import { ArrowRight, Flower2, Globe, Sparkles } from 'lucide-react'
import { Link } from 'react-router-dom'

import { ErrorState } from '@/components/states/ErrorState'
import { SectionHeading } from '@/components/ui/SectionHeading'
import { routes } from '@/config/routes'
import { AnnouncementsCard } from '@/features/dashboard/components/AnnouncementsCard'
import { DashboardSkeleton } from '@/features/dashboard/components/DashboardSkeleton'
import { HeroBanner } from '@/features/dashboard/components/HeroBanner'
import { QuickAccessGrid } from '@/features/dashboard/components/QuickAccessGrid'
import { useDashboard } from '@/features/dashboard/hooks/useDashboard'
import { InfiniteProfileCarousel } from '@/features/profiles/components/InfiniteProfileCarousel'
import { useAuth } from '@/features/auth/hooks/useAuth'

export function DashboardPage() {
  const { state, reload } = useDashboard()
  const { user, isPreview } = useAuth()

  if (state.status === 'loading') {
    return <DashboardSkeleton />
  }

  if (state.status === 'error') {
    return (
      <div className="px-4 py-6">
        <ErrorState
          title="Dashboard unavailable"
          description={state.error.message}
          onRetry={reload}
        />
      </div>
    )
  }

  const { announcements } = state.data
  const firstName = (user?.name ?? 'Member').split(' ')[0]

  const sections = (state.data as any).sections ?? {}
  const rails = [
    { label: 'Brides', icon: Flower2, type: 'unmarried', gender: 'Female', key: 'unmarriedBride' },
    { label: 'Grooms', icon: Flower2, type: 'unmarried', gender: 'Male', key: 'unmarriedGroom' },
    { label: 'Remarriage Brides', icon: Sparkles, type: 'remarriage', gender: 'Female', key: 'remarriageBride' },
    { label: 'Remarriage Grooms', icon: Sparkles, type: 'remarriage', gender: 'Male', key: 'remarriageGroom' },
    { label: 'NRI Brides', icon: Globe, type: 'nri', gender: 'Female', key: 'nriBride' },
    { label: 'NRI Grooms', icon: Globe, type: 'nri', gender: 'Male', key: 'nriGroom' },
  ] as const

  return (
    <div className="pb-6">
      <HeroBanner name={firstName} />

      <section aria-label="Quick access" className="relative z-10 -mt-9 px-4">
        <QuickAccessGrid />
      </section>

      <div className="mt-6 space-y-7 px-4">
        {rails.map(({ label, icon: Icon, type, gender, key }) => (
          <section key={key} aria-label={`${label} profiles`}>
            <SectionHeading
              title={label}
              icon={<Icon className="size-5" fill="currentColor" fillOpacity={0.25} aria-hidden="true" />}
              action={
                <Link
                  to={`${routes.search}?gender=${gender}`}
                  className="inline-flex items-center gap-1 text-xs font-semibold text-maroon"
                >
                  View all
                  <ArrowRight className="size-3.5" aria-hidden="true" />
                </Link>
              }
            />
            <InfiniteProfileCarousel type={type} gender={gender} initialProfiles={sections[key]} />
          </section>
        ))}

        {announcements.length > 0 && !isPreview ? (
          <section aria-label="Notifications">
            <AnnouncementsCard announcements={announcements} />
          </section>
        ) : null}
      </div>
    </div>
  )
}
