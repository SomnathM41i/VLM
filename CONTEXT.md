# Project Context

Single-source orientation file for anyone (human or agent) working on this
repository. Read this first, then go deeper via the docs listed at the bottom.

Last reviewed: 2026-11-03

## What this is

**Vivaah Journey** — a mobile-first Progressive Web App for a
Maratha-community matrimonial matchmaking centre in Satara, running since 2013.
Live app: https://vj.digitalji.in/app/

- Tagline: `योग्य नात्यांची विश्वासार्ह सुरुवात`
- Sub-brand: `वधू वर सूचक केंद्र`
- Public business details live in `frontend/src/config/business.ts` — do not
  hardcode phone, address, email or the brand name elsewhere.

## Repository layout

```text
SVR-PAW/
├── frontend/         # React 19 + TypeScript + Vite PWA (the actual product)
├── backend/          # Laravel 12 skeleton (health check only, not used by the app)
├── webpush-backend/  # PHP files to copy onto the live server for Web Push
├── BUG_REPORT.md     # 2026-10-31 audit: 57 issues, 15 open (see "Open issues")
├── FIX_SUMMARY.md    # What the audit changed
├── TEST_REPORT.md    # How the audit tested (signed-in flows ran against a mock)
├── CONTEXT.md        # this file
├── AGENTS.md         # language convention — binding for agents (local only)
└── docs/             # architecture/api/profile notes + docs/qa test suite (local only)
```

`AGENTS.md` and `docs/` are gitignored, so a fresh clone does not have them.
This file is the tracked summary.

## Tech stack

**Frontend** (`frontend/`)

| Layer | Choice |
|---|---|
| UI | React 19.3, React Router 7.18 (`react-router-dom`), lucide-react icons |
| Language | TypeScript ~6.0.2, strict, `@/*` → `src/*` alias |
| Build | Vite 8.3 + `vite-plugin-pwa` (registerType `prompt`; `public/push-sw.js` imported into the worker) |
| Styling | Tailwind CSS v4 via `@tailwindcss/vite`, tokens in `src/styles/tokens.css` |
| HTTP | axios 1.20 (single shared client in `src/services/api.ts`) |
| State | React Context + hooks only — no external state library |
| Payments | Razorpay Checkout, loaded on first use (`features/membership/razorpay.ts`) |
| Lint / format | oxlint + Prettier (`prettier-plugin-tailwindcss`) |

**Laravel backend** (`backend/`): Laravel 12, PHP ^8.2, SQLite by default. Only
`GET /api/health` and `GET /up`. `FRONTEND_URL` drives CORS. The app does not
call it; its future (proxy layer or removal) is undecided.

**Web Push backend** (`webpush-backend/`): plain PHP for the **live legacy
server**, not for Laravel. VAPID keys, no Firebase. See its `README.md` for
setup (SQL table, key generation, `.env` keys, which folder each file goes in).

## Where the data actually comes from

The browser talks **directly to the legacy PHP API** on a separate origin:

```text
VITE_API_BASE_URL = https://vj.digitalji.in/VJ/apis
```

### Legacy API quirks (read before writing any service)

Confirmed from live integration:

1. **HTTP 200 always.** Failures also return 200; the JSON `status` field
   decides. Services raise only on a known failure token (`error`, `failed`,
   `fail`, `0`, `false`). **Exception:** `advance-search.php` answers "no
   results" as `status: "error"` with an empty `results` array.
2. **Envelope varies.** Usually `{ status, message, data }`; also `results[]`,
   `gallery[]`, `documents[]`, `settings`, or `data.profile`. Normalise inside
   the service.
3. **Requests are form-encoded POSTs** (`URLSearchParams`; `multipart` for
   uploads). Master lists are `GET`. Only CORS-safelisted headers are sent, so no
   preflight. A wrong path returns the website's HTML 404 page, not JSON.
4. **No token, no usable cookie.** Identity is the `MatriID` sent per request.
   The session lives in `sessionStorage` under `vj.session`, so closing
   the app signs the member out (BUG-027).
5. **Relative media URLs.** `/gallary/...` and `/photoprocess.php?...` resolve
   against `VITE_MEDIA_BASE_URL` (https://vj.digitalji.in/VJ) via `features/profiles/media.ts`.
   `photoprocess.php?…&square=N` returns an N×N image **padded with black bars**,
   not cropped. `nophoto.jpg` is the placeholder (`isPlaceholderPhoto`).
6. **CORS is `Access-Control-Allow-Origin: *`**, so `withCredentials` stays off.
7. **Values must match master data exactly.** E.g. caste is `96 Kuli Maratha`
   (plain `Maratha` matches nothing); income filters use the numeric `value`.

### Integrated endpoints

All under `VITE_API_BASE_URL`. The service file is the source of truth.

| Feature | Endpoints | Service |
|---|---|---|
| Auth | `login.php`, `forgot-password.php` (`email`), `verify-reset-token.php`, `reset-password.php` | `auth/services/auth.service.ts` |
| Registration writes | `register.php`, `update-{basic,contact,education_occupation,family,horoscope,partner-preference,nri}-details.php` | `registration/` |
| Own profile reads | `get-{basic,contact,education_occupation,family,horoscope,partner-preference}-details.php`, `get-photo-gallery.php`, `get-document.php`, `get-biodata.php`, `get-My-Settings.php`, `getMyMembershipPlanDetails.php` | `profiles/services/profile.service.ts` |
| Uploads | `upload-profile.php`, `upload-photos-gallery.php`, `upload-biodata.php`, `upload-document.php` | `profiles/services/profile-upload.service.ts` |
| Public profiles | `get_profile_details.php`, `get_{unmarried,remarriage,nri}_profiles.php` + section reads | `profiles/services/public-profile.service.ts` |
| Matches | `get-mutual-matches.php` | `matches/` |
| Interests | `getMyReceivedInterestList.php`, `getMyPendingInterestList.php`, `send-interest.php`, `accept-interest.php`, `decline-Interest.php`, `mark-not-interested.php` | `interests/` |
| Shortlist | `get-list-MyShortlistedProfiles.php`, `get-list-WhoShortlistedMyProfile.php`, `shortlist-user-profile.php`, `remove-user-from-shortlist.php` | `shortlist/` |
| Profile views | `get-list-WhoViewedMyProfile.php`, `get-list-MyViewedProfiles.php`, `update-ProfileViewCount.php` | `profile-views/` |
| Contact details | `ViewUserContactDetails.php`, `get-list-MyViewedContactDetails.php` | `contact-details/` |
| Search | `advance-search.php` | `search/` |
| Membership | `getMembershipPlanDetails.php`, `create-payment-order.php`, `verify-payment.php`, `payment-failed.php` | `membership/services/` |
| Web Push | `vapid-public-key.php`, `save-push-subscription.php`, `remove-push-subscription.php`, `send-test-push.php` | `notifications/services/push.service.ts` |
| Master data | ~40 `get-*-list.php` GETs | `registration/services/master-data.service.ts` |

Known but **not integrated**: `send-otp.php`, `verify-otp.php`,
`get-list-WhoViewedMyContactDetails.php`.

### Contracts confirmed live (2026-10-29 → 31, test member `SM50745`)

**Profile views**
- Lists take `MatriID`, `page`; 8 per page. A page past the end is `success`
  with an empty `data`.
- Rows carry only `MatriID, Education, Occupation, Age, Height, ViewedOn`
  (`DD-MM-YYYY`) and a photo: `Photo` (bare filename, needs `/gallary/`) on
  "who viewed me", `photo_url` on "my viewed". Names, gender and location come
  from `publicProfileService.fetchSummary` (details endpoint only, cached).
- `update-ProfileViewCount.php` takes `ViewerID`, `ProfileID` (not `MatriID`).
  The server keeps one row per pair with the first-view date. The app records
  once per session per pair, never for the member's own profile.

**Contact details**
- `ViewUserContactDetails.php` (`MatriID`, `ProfileID`): the **first unlock of a
  profile costs one `remaining_contacts`; repeats are free.**
- `get-list-MyViewedContactDetails.php` (`MatriID`, `page`; 8 per page) embeds
  full `ContactDetails` in each row. The profile page checks this list first so
  an unlocked profile never spends a credit.
- The app gates the unlock button by plan (no plan / expired / 0 left).
  **Whether the server enforces the same rules is unverified.**
- Contact data is held in memory only, never in browser storage.

**Advanced search** (full notes in `features/search/types.ts`)
- Only `logged_user` is required; **omit blank filters** (a blank is not "Any").
- List filters accept several values as repeated `key[]` fields (OR within a
  filter, AND across filters). A comma-joined value matches nothing.
- `StartHeight`/`EndHeight` use height codes 1–37 (no master endpoint; see
  `registration/constants.ts`). `with_photo=Yes`. `taluka` and
  `workinglocation` work; `city` does not (profiles store `Not Set`).
- 24 rows per page. Rows include full `Name` and `is_blurred`; blurred photos are
  hidden in the app.

**Forgot password**: `forgot-password.php` takes lowercase `email`; an unknown
address returns `No account found with that email.` (reveals registration).
The emailed link opens `/reset-password?token=…`.

## Frontend architecture rules

- Feature-oriented: `src/features/<feature>/{pages,components,services,hooks,types}`.
  Shared primitives in `src/components/ui`.
- **Pages never call axios.** Every call goes through a feature service that
  maps responses to typed domain objects.
- Errors leave the API layer only as `ApiError` (via `toApiError`);
  `ApiNotIntegratedError` marks a deliberately unwired feature.
- Route paths live in `src/config/routes.ts`; never inline them.
  `returnPath()` sends a member back to where the guard stopped them.
- Build-time config is read only in `src/config/env.ts`.
- Session restoration runs once in `useAppInitialization`.
- Guards: `RequireAuth` / `RedirectIfAuthenticated` in `src/app/guards.tsx`.
- Styling consumes design tokens (brand maroon `#990D32`, DM Sans / Noto Sans
  Devanagari / Playfair Display).
- **`cn()` only joins classes; it does not resolve conflicts.** Passing
  `absolute` or a background colour to `IconButton` loses to its built-in
  `relative`/variant classes. Use a plain `<button>` (as `ProfileCard` does) or a
  wrapper element.
- Profile photos use `object-cover object-top` so tall portraits keep the head.
- Layout chrome is decided by pathname in `layouts/AppLayout.tsx`:
  full-screen routes hide the header and tab bar; tab screens (`/interests`,
  `/profile`) keep the tab bar. New screens must be added there.

## Current state (maturity matrix)

| Area | Status |
|---|---|
| Splash, startup lifecycle, PWA install/update | ✅ Real |
| Auth: login, restore, logout, forgot + reset password | ✅ Real |
| Registration wizard (account → NRI → basic … → review) | ⚠️ Implemented; several `update-*` writes still need controlled live tests |
| Dashboard rails (6 public lists) | ✅ Real; announcements have no endpoint and stay empty |
| Dashboard quick access | ✅ Profile views, Viewed contacts, Shortlist, Matches, My profile (scrolls sideways) |
| Public profile detail | ✅ Real; hides contact-only fields; contact section plan-gated |
| My Profile overview + 11 section screens, photos, documents, biodata | ✅ Real (read + uploads) |
| Matches, Interests, Shortlist | ✅ Real |
| Profile views (`/profile-views`) | ✅ Real |
| Viewed contacts (`/viewed-contacts`) | ✅ Real |
| Advanced search (`/search`) | ✅ Real; multi-select sheets from master data |
| Membership plans + Razorpay checkout | ✅ Real in code; demo mode behind `VITE_ENABLE_PAYMENT_DEMO` |
| Push notifications | ⚠️ App side done; needs `webpush-backend/` deployed. Only accept-interest sends a push so far |
| Notifications list | ⛔ Placeholder (`ComingSoon`) — no endpoint |
| Browse, success stories | ⛔ Placeholder (`ComingSoon`) |
| Chat | 🚫 Hidden — entry points removed, `/chat` redirects home, chat plan benefits filtered out; code kept in `features/chat` |
| Laravel backend | ⛔ Unused |

## Registration flow

Read before changing `frontend/src/features/registration/`.

- Step order: **account → nri (only for `profile_location_type=NRI`) → basic →
  contact → education → family → horoscope → partner → review**. Shell:
  `RegistrationWizardPage.tsx`; sections share `SectionStepPage.tsx`; review
  reads back and does not submit anything.
- Draft in `sessionStorage` (`vj.registration`), password stripped.
  Editors submit only fields known from the API or changed by the user, so blank
  values never overwrite data the read endpoints do not expose.
- No NRI read endpoint; the NRI form is write-only.

Account contract corrections (from live failures):
- `dob` is the day of month (`"01"`); month `dobMonth` (1–12), year `dobYear`.
- `countrycode` is the **country ID** (India `99`), not the dial code.
- `Profilecreatedby` is the relation label; `Relation_id` its id (`Self` → `0`).
- `maritalstatus` values use the API spelling (Unmarried, Divorced, Widower,
  Widowed, Awaiting Divorce, Seperated).
- `child_acceptance` is sent only by `register.php` (default `Do Not Accept
  Children`); basic editing must **not** send it.
- `middle_name` letters only, omitted when blank. Children fields only when not
  `Unmarried`. Religion → caste → subcaste reload on change.

NRI contract: `nri_type` NRI/OCI/PIO/Foreign Citizen; `nri_residency_status`
Resident/Non-Resident; `nri_visa_type` Work/Student/Dependent/Business/Other/Not
Applicable (expiry required unless Not Applicable); relocate Yes/No/Depends;
settlement India/Abroad/Undecided. BUG-053: these values are unverified.

Pending: live-test the remaining `update-*` writes (basic, contact, education,
partner, register; horoscope file upload; family array fields); confirm
replace-vs-merge semantics; decide on a completion API and on OTP; remove the
unused `auth/pages/RegisterPage.tsx`.

### Master data

`master-data.service.ts` caches `MasterOption { value, label, id? }` loaders.
Live-verified keys:

| Loader | Endpoint | Row |
|---|---|---|
| `countries()` | `get-country-list.php` | `{ id, phonecode, nicename }` |
| `relations()` | `get-profile-created_by-relations.php` | `{ id, relation }` |
| `maritalStatuses()` | `get-maritial_status-list.php` | `{ id, status, category_id }` |
| `religions()` | `get-religion-list.php` | `{ id, religion }` — only `Hindu` today |
| `castes(religion)` | `get-caste-list.php?religion=` | `{ id, caste, religion }` — only `96 Kuli Maratha` |
| `subcastes(caste)` | `get-subcaste-list.php?caste=` | `{ id, subcast, caste, religion }` |
| `years()` | `get-year-list.php` | `{ id, year }` |
| `residencies()` | `get-residency-list.php` | `{ id, residency_status }` |
| `states(country)` | `get-state-list.php?country=` | `{ id, state }` |
| `districts(state)` | `get-district-list.php?state=` | `{ id, dist }` (46 for Maharashtra) |
| `talukas(district)` | `get-taluka-list.php?district=` | `{ id, taluka }` |
| `cities(district)` | `get-city-list.php?district=` | `{ id, city }` — often empty |
| `allCities()` | `get-all-city-list.php` | 11 rows only (no Pune) |
| `fromAges()` / `toAges()` | `get-fromage-list.php` / `get-toage-list.php` | `{ id, fromage }` / `{ id, toage }` |
| `educations()` | `get-education-list.php` | `{ id, edu }`; `----…----` group headers filtered out |
| `occupations()` | `get-occupations-list.php` | `{ id, occu }`; 4 values have stray spaces |
| `incomes()` | `get-income-list.php` | `{ id, value, income }` |
| `brothers()`, `familyWealth()` | … | `{ id, number }`, `{ id, wealth }` |

Query-parameter endpoints need the `.php` suffix. Treat any loader not in this
table as unverified.

## Configuration

**Frontend env** (read only through `src/config/env.ts`):

| Variable | Purpose | Dev | Prod |
|---|---|---|---|
| `VITE_API_BASE_URL` | API origin | `https://vj.digitalji.in/VJ/apis` | same |
| `VITE_API_TIMEOUT` | Request timeout ms | `15000` | `15000` |
| `VITE_ENABLE_DEV_PREVIEW` | Placeholder signed-in UI | `true` | `false` |
| `VITE_ENABLE_PAYMENT_DEMO` | Simulated checkout, no money moves | `false` | must be `false` |

`.env.development`/`.env.production` are committed; `*.local` files are
gitignored. **`frontend/.env.production.local` on the main dev machine sets
`VITE_ENABLE_DEV_PREVIEW=true` (BUG-010)** — fix before any real release build.

**Live server `.env`** (for Web Push): `VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY`,
`VAPID_SUBJECT`. The private key must never enter the React app or Git.

## Commands and local environment

```bash
cd frontend
npm run dev          # Vite dev server
npm run build        # tsc -b && vite build
npm run typecheck
npm run lint         # oxlint
npm run format:write
```

Gotchas on the main dev machine (Windows + WSL):
- `node_modules` has **Linux** native bindings: run npm from WSL with nvm's
  Node (`~/.nvm/versions/node/v24.20.0/bin`). WSL's default PATH finds the
  Windows npm first, which fails with "Cannot find native binding".
- Vite running in WSL on `/mnt/c` **does not see file changes made from
  Windows**. Restart the dev server (`r` + Enter) after edits, or add
  `server.watch.usePolling`.
- Port 5173 is often taken by another local project (`Desktop/test`), so this
  app may be on **5174**. Check the page title before testing.
- Push and the service worker do not run under `npm run dev`
  (`devOptions.enabled: false`); use `npm run build && npm run preview`.

Current verification (2026-11-03): typecheck, lint and build pass. Lint has 7
known warnings (`InfiniteProfileCarousel.tsx` ×4, `ProfileDetailPage.tsx`,
`ProfilePhotoProvider.tsx`, `MatchesPage.tsx`, all `set-state-in-effect`). The
build warns that one chunk is over 500 kB.

`docs/qa/` (local only) holds the audit's Playwright suite and API mock; see
`TEST_REPORT.md`. Its signed-in tests ran against the mock, not the live API.

## Open issues and decisions

Security and data (highest first):
1. **BUG-002 (Critical):** the legacy API trusts any `MatriID`, so anyone can
   read another member's private sections or act as them. Needs a server-side
   session or token. The same weakness lets anyone trigger push notifications
   for any member.
2. **BUG-009 (High):** `C:tempsvr-test.mjs` in the repo root holds a plaintext
   password (untracked). Delete it, rotate the password, and check production
   for `svrtest` accounts.
3. Contact unlock: confirm the server refuses members with no plan, an expired
   plan or no credits; the app's gating alone is not enough.
4. BUG-029 (unverified): some list rows may expose photos that approval should
   hide. `is_blurred` is respected in search; profile-view and viewed-contact
   cards take photos from the details endpoint for the same reason.
5. `forgot-password.php` reveals whether an email is registered.

Product and UX:
- BUG-010 preview flag (above); BUG-027 sign-out on app close; BUG-053 NRI
  values. Full list in `BUG_REPORT.md`.
- `ScreenHeader`'s back button passes `absolute` to `IconButton` and is overridden
  by `relative` (see the `cn()` rule), so it may not sit at the far left.
- Cards using `square=500` photos show black side bars on tall photos; dropping
  `square` fixes it at the cost of full-size downloads.
- Plans still advertise chat on the server; the app hides those lines.
- Notifications list needs a backend table and APIs; more push triggers
  (send-interest, contact view, payment) need adding server-side.
- No announcements endpoint for the dashboard; no profile-fetch for Browse.
- The Postman collection export is no longer in Downloads; re-export it into
  `docs/` (local only) before relying on it.

## Conventions

- **Language**: English for all UI chrome and developer text; Marathi only for
  genuine content (brand, names, places, announcements). Binding — `AGENTS.md`.
- Toasts: `toast.success/error/warning/info/loading` with English messages.
- Commits: English, conventional prefix (`feat:`, `fix:`, `chore:`, `docs:`).
- No invented endpoints, response shapes or master values. Probe live (read-only
  where possible) or fail loudly with `ApiNotIntegratedError`.
- Live writes cost real credits or change real members' data. Use a pair that
  is already unlocked or viewed when testing, and never use real members' emails
  for password-reset tests.

## Docs index

| File | Contents |
|---|---|
| `BUG_REPORT.md`, `FIX_SUMMARY.md`, `TEST_REPORT.md` | 2026-10-31 audit (tracked) |
| `webpush-backend/README.md` | Web Push server setup and API reference |
| `features/search/types.ts` | Advanced search contract |
| `features/contact-details/types.ts` | Contact unlock contract |
| `AGENTS.md` | Language convention (local only) |
| `docs/architecture.md`, `docs/api-integration.md` | Older notes, partly stale (local only) |
| `docs/profile-plan.md` | Profile section field inventory (local only) |
| `README.md` | Getting started |
