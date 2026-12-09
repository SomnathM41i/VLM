import { ArrowRight } from 'lucide-react'
import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'

import { routes } from '@/config/routes'

const slides = [
  {
    src: `${import.meta.env.BASE_URL}images/wedding-hero-generated.webp`,
    alt: 'A bride and groom in red wedding attire sharing a smile',
  },
  {
    src: `${import.meta.env.BASE_URL}images/wedding-hero-generated-2.webp`,
    alt: 'Hands joined in a Maharashtrian wedding ritual, the bride wearing green bangles',
  },
  {
    src: `${import.meta.env.BASE_URL}images/wedding-hero-generated-3.webp`,
    alt: "A bride's hands decorated with intricate mehndi",
  },
]

interface HeroBannerProps {
  name: string
}

/** Decorative mandala, drawn in thin gold strokes behind the headline. */
function Mandala({ className }: { className?: string }) {
  const petals = Array.from({ length: 16 }, (_, i) => i * 22.5)
  return (
    <svg viewBox="0 0 200 200" aria-hidden="true" className={className} fill="none">
      <g stroke="currentColor" strokeWidth="1">
        <circle cx="100" cy="100" r="22" />
        <circle cx="100" cy="100" r="40" />
        <circle cx="100" cy="100" r="78" strokeDasharray="2 5" />
        {petals.map((deg) => (
          <path
            key={deg}
            d="M100 60c9 14 9 26 0 38-9-12-9-24 0-38Z"
            transform={`rotate(${deg} 100 100)`}
          />
        ))}
        {petals.map((deg) => (
          <path
            key={`o${deg}`}
            d="M100 22c12 16 12 30 0 40-12-10-12-24 0-40Z"
            transform={`rotate(${deg + 11.25} 100 100)`}
          />
        ))}
      </g>
    </svg>
  )
}

/**
 * Dashboard hero: a berry banner with the brand call to action on the left
 * and the wedding photos crossfading inside an arch on the right.
 */
export function HeroBanner({ name }: HeroBannerProps) {
  const [activeSlide, setActiveSlide] = useState(0)

  useEffect(() => {
    const timer = window.setInterval(() => {
      setActiveSlide((current) => (current + 1) % slides.length)
    }, 4000)
    return () => window.clearInterval(timer)
  }, [])

  return (
    <section
      aria-label="Welcome"
      className="relative overflow-hidden rounded-b-[2rem] bg-gradient-to-b from-berry-dark via-berry to-berry-deep px-5 pt-6 pb-14 text-white"
    >
      <Mandala className="pointer-events-none absolute -top-10 -left-14 size-56 text-gold/25" />
      <span
        aria-hidden="true"
        className="pointer-events-none absolute -right-16 -bottom-20 size-64 rounded-full bg-magenta/30 blur-3xl"
      />

      <div className="relative flex items-center gap-3">
        <div className="min-w-0 flex-1">
          <p className="text-xs font-medium text-white/75">Welcome, {name}</p>
          <h1 className="mt-1 font-display text-[1.65rem] leading-[1.15] font-bold">
            Start Your
            <span className="block text-gold italic">Vivaah Journey</span>
          </h1>

          <div aria-hidden="true" className="mt-2.5 flex items-center gap-1.5 text-gold/80">
            <span className="h-px w-8 bg-current" />
            <span className="size-1.5 rotate-45 bg-current" />
            <span className="h-px w-8 bg-current" />
          </div>

          <p className="mt-2.5 max-w-[11rem] text-xs leading-relaxed text-white/85">
            Meet verified and compatible matrimonial profiles.
          </p>

          <Link
            to={routes.matches}
            className="mt-4 inline-flex h-10 items-center gap-1.5 rounded-full bg-gradient-to-r from-gold-light to-gold px-5 text-sm font-semibold text-berry-deep shadow-[0_6px_18px_rgba(0,0,0,0.2)] transition active:scale-95"
          >
            Find Matches
            <ArrowRight className="size-4" aria-hidden="true" />
          </Link>
        </div>

        {/* Arch-framed photo carousel. */}
        <div
          aria-roledescription="carousel"
          aria-label="Wedding inspiration"
          className="relative h-52 w-[42%] max-w-44 shrink-0 overflow-hidden rounded-t-full border-[3px] border-gold/70 bg-berry-deep shadow-lift"
        >
          {slides.map((slide, index) => (
            <img
              key={slide.src}
              src={slide.src}
              alt={index === activeSlide ? slide.alt : ''}
              aria-hidden={index !== activeSlide}
              className={`absolute inset-0 size-full object-cover transition-opacity duration-700 ${index === activeSlide ? 'opacity-100' : 'opacity-0'}`}
              fetchPriority={index === 0 ? 'high' : 'auto'}
              loading={index === 0 ? 'eager' : 'lazy'}
            />
          ))}
          <div className="absolute inset-x-0 bottom-2 flex justify-center gap-1.5">
            {slides.map((slide, index) => (
              <button
                key={slide.src}
                type="button"
                aria-label={`Show slide ${index + 1}`}
                aria-current={index === activeSlide}
                onClick={() => setActiveSlide(index)}
                className={`h-1.5 rounded-full transition-all ${index === activeSlide ? 'w-4 bg-white' : 'w-1.5 bg-white/55'}`}
              />
            ))}
          </div>
        </div>
      </div>
    </section>
  )
}
