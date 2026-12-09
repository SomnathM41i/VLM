import { ArrowRight, Heart, ShieldCheck, Users } from 'lucide-react'
import { useLocation, useNavigate } from 'react-router-dom'

import { BrandDivider, BrandLogo } from '@/components/brand/Brand'
import { Button } from '@/components/ui/Button'
import { business } from '@/config/business'
import { routes } from '@/config/routes'

export function WelcomePage() {
  const navigate = useNavigate()
  const location = useLocation()
  return (
    <div className="welcome-screen flex flex-1 flex-col px-6 pt-safe pb-safe">
      <div className="relative flex flex-1 flex-col items-center justify-center py-8 text-center">
        <div className="welcome-flower welcome-flower-top" aria-hidden="true">
          ✿
        </div>
        <h1 className="relative">
          <BrandLogo width={192} className="h-auto w-40 min-[400px]:w-48 sm:w-52" />
        </h1>
        <BrandDivider className="relative mt-3 w-48" />
        <p
          className="relative mt-2 text-2xs font-semibold tracking-[0.18em] text-maroon"
          lang="mr"
        >
          {business.subBrand}
        </p>
        <p
          className="relative mt-2 max-w-sm text-base leading-relaxed text-ink"
          lang="mr"
        >
          {business.tagline}
        </p>
        <div className="welcome-hands" aria-hidden="true" />
        <div className="mt-auto grid w-full max-w-sm grid-cols-3 gap-2 pt-5 text-center">
          {[
            { icon: ShieldCheck, label: 'Verified profiles' },
            { icon: Heart, label: 'Meaningful matches' },
            { icon: Users, label: 'Trusted community' },
          ].map(({ icon: Icon, label }) => (
            <div
              key={label}
              className="flex flex-col items-center gap-1.5 rounded-xl border border-gold/30 bg-white/90 px-2 py-3 text-2xs font-medium text-ink shadow-soft"
            >
              <Icon className="size-5 text-gold-dark" aria-hidden="true" />
              {label}
            </div>
          ))}
        </div>
      </div>
      <div className="mx-auto w-full max-w-sm space-y-3 pb-6">
        <Button
          fullWidth
          size="lg"
          trailingIcon={<ArrowRight className="size-4" aria-hidden="true" />}
          onClick={() => void navigate(routes.register)}
        >
          Create an account
        </Button>
        <Button
          fullWidth
          size="lg"
          variant="outline"
          onClick={() => void navigate(routes.login, { state: location.state })}
        >
          Log in
        </Button>
      </div>
    </div>
  )
}
