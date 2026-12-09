import { Bookmark, Check, MapPin } from 'lucide-react'
import { Link } from 'react-router-dom'

import { Avatar } from '@/components/ui/Avatar'
import { profilePath } from '@/config/routes'
import type { ProfilePreview } from '@/features/profiles/types'
import { useShortlist } from '@/features/shortlist/hooks/useShortlist'
import { cn } from '@/lib/cn'

interface ProfileCardProps {
  profile: ProfilePreview
  className?: string
}

/**
 * Full-bleed match card: the photo covers the whole card and the profile
 * summary sits on a gradient scrim at the bottom, over the image.
 *
 * List screens show one card per row; the dashboard rails give it a fixed
 * width. The whole card navigates to the profile; the bookmark control sits
 * above the link overlay so tapping it shortlists without leaving the list.
 */
export function ProfileCard({ profile, className }: ProfileCardProps) {
  const { isShortlisted, toggle } = useShortlist()
  const saved = isShortlisted(profile.id)

  return (
    <article
      className={cn(
        'group relative h-64 w-full overflow-hidden rounded-2xl bg-surface shadow-card ring-1 ring-line transition duration-150 active:scale-[0.98]',
        className,
      )}
    >
      <div className="absolute inset-0 bg-gradient-to-br from-rose to-rose-dark">
        {profile.photoUrl ? (
          <img
            src={profile.photoUrl}
            alt=""
            loading="lazy"
            decoding="async"
            className="size-full object-cover object-top"
          />
        ) : (
          <div className="flex size-full items-center justify-center">
            <Avatar name={profile.name} size="xl" />
          </div>
        )}
      </div>

      {profile.isNew ? (
        <span className="absolute top-2 left-2 rounded-full bg-gradient-to-r from-berry to-magenta px-2 py-0.5 text-2xs font-bold text-white shadow-sm">
          New
        </span>
      ) : null}

      {/* A plain button: IconButton's `relative` and variant colours would override these. */}
      <button
        type="button"
        aria-label={saved ? 'Remove from shortlist' : 'Add to shortlist'}
        title={saved ? 'Remove from shortlist' : 'Add to shortlist'}
        aria-pressed={saved}
        onClick={() => toggle(profile)}
        className={cn(
          'absolute top-2 right-2 z-10 inline-flex size-9 items-center justify-center rounded-xl shadow-soft transition duration-200 active:scale-95',
          saved
            ? 'bg-magenta text-white hover:bg-berry'
            : 'bg-white/95 text-magenta hover:bg-rose',
        )}
      >
        <Bookmark
          className="size-[18px]"
          fill={saved ? 'currentColor' : 'none'}
          aria-hidden="true"
        />
      </button>

      <div className="pointer-events-none absolute inset-x-0 bottom-0 bg-gradient-to-t from-berry-deep/95 via-berry-deep/55 to-transparent p-3 pt-14">
        <div className="flex items-center gap-1.5">
          <h3 className="truncate text-base font-semibold text-white drop-shadow-sm">
            {profile.name}
          </h3>
          {profile.isVerified === true ? (
            <span
              role="img"
              aria-label="Verified profile"
              className="flex size-4 shrink-0 items-center justify-center rounded-full bg-magenta ring-2 ring-white"
            >
              <Check className="size-2.5 text-white" strokeWidth={3.5} aria-hidden="true" />
            </span>
          ) : null}
        </div>

        <p className="mt-0.5 truncate text-xs font-medium text-white/90">
          {profile.age > 0 ? `${profile.age} Yrs` : 'Age not specified'}
          {(profile.education ?? profile.occupation)
            ? ` | ${profile.education ?? profile.occupation}`
            : ''}
        </p>

        <p className="mt-0.5 flex items-center gap-1 text-xs text-white/80">
          <MapPin className="size-3 shrink-0" aria-hidden="true" />
          <span className="truncate">{profile.location}</span>
        </p>
      </div>

      <Link
        to={profilePath(profile.id)}
        state={{ profile }}
        aria-label={`View ${profile.name}'s profile`}
        className="absolute inset-0 rounded-2xl focus-visible:outline-2 focus-visible:outline-offset-2"
      />
    </article>
  )
}
