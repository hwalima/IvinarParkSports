# 02 — Architecture

## 1. Two places the same code runs

One Laravel application, one codebase, two deployments. Code must work in both (`CLAUDE.md`, hard rule 1).

|                         | **Venue server** (meet days)                                   | **Online copy** (`sports.ivinarpark.academy`)                                 |
| ----------------------- | -------------------------------------------------------------- | ----------------------------------------------------------------------------- |
| Where                   | Mini PC / small server in the arena, UPS-backed                | Shared cPanel hosting                                                         |
| Used for                | Scoring, timing, gates, LED screen, cameras on the day         | Setup before the meet, entries, public results for people away from the venue |
| PHP                     | 8.3+, Octane on FrankenPHP (planned)                           | `ea-php83` under PHP-FPM; no long-running processes                           |
| Database                | MySQL 8.4 in Docker                                            | MySQL on `localhost` (`ivinarp1_sports`)                                      |
| Cache / queue / session | Redis                                                          | `database` drivers; queue run by cron every minute                            |
| Live updates            | Reverb websockets, polling fallback                            | Polling only (`BROADCAST_CONNECTION=log`, no Reverb key)                      |
| Video                   | MediaMTX + FFmpeg                                              | None                                                                          |
| Internet                | Optional (3 × Starlink); everything on the field works without | Always online                                                                 |

How data moves between the two is an open decision (`10-decisions.md`, D1). Until it is settled, do not build anything that assumes either copy can see the other.

### Why a server at the venue

- Score entry to LED screen on a local network takes tens of milliseconds; through a cloud server over Starlink it is 100–300 ms on a good minute and nothing during an outage.
- Professional camera feeds are 8–15 Mbps each. Recording four or five locally is easy; uploading them would use the Starlink capacity the live stream needs.
- Gates and the LED screen must keep working through any outage.
- Starlink uses CGNAT, so nothing outside can connect in. Everything the venue does with the internet is **outbound**: pushing results, streaming, remote support (Tailscale or Cloudflare Tunnel).

### Big picture (venue)

```
                         ┌───────────── INTERNET (optional) ─────────────┐
                         │ sports.ivinarpark.academy (online copy)        │
                         │ YouTube / Facebook Live ← programme feed      │
                         └───────────────────▲───────────────────────────┘
                                             │ outbound only: 3 × Starlink via multi-WAN gateway
┌──────────────────────── VENUE ─────────────┴──────────────────────────────────────────┐
│ VENUE SERVER: Caddy/FrankenPHP → Laravel ─ MySQL ─ Redis · Reverb · queue workers ·   │
│               MediaMTX + FFmpeg                                                       │
│        ▲ LAN / Wi-Fi (separate VLANs, see ops/venue-setup.md)                         │
│ Judges' and timekeepers' phones · gate phones · camera encoders (SRT) ·               │
│ Screen Player PC ──HDMI──► LED processor ──► OUTDOOR LED SCREEN · announcer · vMix/OBS │
└───────────────────────────────────────────────────────────────────────────────────────┘
```

## 2. Stack

### Built

| Layer                                    | Choice                                                                         |
| ---------------------------------------- | ------------------------------------------------------------------------------ |
| Language / framework                     | PHP 8.3, Laravel 13                                                            |
| Database                                 | MySQL 8.4 (InnoDB); SQLite in memory for tests                                 |
| Front end                                | Inertia v3, Vue 3 + TypeScript (Composition API), reka-ui, Tailwind v4         |
| Build / lint / format / test (front end) | Vite+ (`vp`), vue-tsc                                                          |
| Routes in TypeScript                     | Laravel Wayfinder                                                              |
| Auth                                     | Laravel Fortify (with two-factor)                                              |
| Roles / audit                            | spatie/laravel-permission, spatie/laravel-activitylog                          |
| Spreadsheets / PDF                       | openspout, barryvdh/laravel-dompdf                                             |
| Offline storage                          | Dexie (IndexedDB outbox)                                                       |
| Live updates                             | Laravel Reverb + laravel-echo / pusher-js (optional; pages poll without a key) |
| Quality                                  | PHPUnit, Pint, Larastan, pre-push hook                                         |

### Planned (add when the task needs it)

| Need                                   | Choice                                                        | When                  |
| -------------------------------------- | ------------------------------------------------------------- | --------------------- |
| Installable pads, offline shell        | vite-plugin-pwa                                               | Week 6–7              |
| QR codes                               | chillerlan/php-qrcode; signatures with PHP `sodium` (Ed25519) | Accreditation, week 7 |
| QR scanning / verifying in the browser | `BarcodeDetector` with zxing-wasm fallback; `@noble/ed25519`  | Gate app, week 7      |
| Scoreboard effects                     | GSAP                                                          | Sponsors              |
| App server                             | Octane on FrankenPHP (venue server only)                      | Before load test      |
| Queue dashboard / monitoring           | Horizon, Pulse (venue server only)                            | Phase 2 video jobs    |
| Video playback                         | Native `<video>`, WHEP for live, hls.js for recordings        | Phase 2               |

Why Inertia + Vue and not Livewire: scoreboards, camera pages and offline judge pads need full client-side control (offline queues, WebRTC, frame stepping).

Check before adding a package that needs a PHP extension: the cPanel host must have it for `ea-php83`.

## 3. Code layout (as built)

```
app/
  Enums/                 # every status, kind, type, role, permission
  Results/               # rules and state: rankings, orders, hand timing,
                         #   FieldResults/TrackResults (writes), UnitLifecycle
  Services/
    Competition/         # HeatBuilder
    Entries/             # EntryRules, EntryImporter, BibAllocator
    Registry/            # AthleteImporter
    Venue/               # BookingClashes
  Live/                  # LiveFeed, PublicUnit: what screens and /live show
  Events/                # UnitUpdated, DisplayUpdated broadcasts
  Http/Controllers/
    Admin/ Competition/ Events/ Live/ Registry/ Settings/ Setup/
  Models/
  Support/               # Marks (parse/format marks), presenters
routes/                  # web, admin, setup, registry, competition, live, channels, settings
resources/js/
  pages/<area>/          # Inertia pages
  lib/judge/             # outbox, clock sync, ranking and timing (with tests)
  lib/live/              # Echo, useLive (socket or polling), race clock, pager
tests/
  Unit/ Feature/<area>/ fixtures/{ranking,timing}/
deploy/                  # build-production.sh, cpanel-deploy.sh, index.php
```

New areas follow the same pattern: `app/Services/<Area>/`, `app/Http/Controllers/<Area>/`, `routes/<area>.php`, `resources/js/pages/<area>/`. Planned areas: `Access` (credentials, gates, headcount), `Announcements`, `Sponsors`, `Media`, `Ticketing`, `Football`.

## 4. Performance targets

| Measure                                   | Target (venue LAN)                                           |
| ----------------------------------------- | ------------------------------------------------------------ |
| Score entered → visible on scoreboard     | < 500 ms p95 (Reverb); < poll interval + 500 ms when polling |
| Gate scan → ✓/✗ shown (offline verify)    | < 300 ms                                                     |
| API write latency                         | < 100 ms p95                                                 |
| Public results page on a 3G-class phone   | < 2 s first load; < 0.5 s repeat (PWA cache)                 |
| Replay clip ready after MARK              | < 10 s                                                       |
| Photo-finish composite ready after upload | < 30 s                                                       |
| Scoreboard animation                      | 60 fps on a mid-range mini PC                                |

How: eager loading and `Model::preventLazyLoading()` in development; proper indexes; a ready-made JSON snapshot per unit so screens never trigger heavy queries; `seq` deltas instead of full reloads; code-splitting per app (judge, gate, scoreboard, admin) so the scoreboard bundle stays small; hashed immutable assets. Load test with k6 at peak × 3 before the District meet.

Expected peak: ~1,500 people, 4 field units + 1 track unit at once, ~10–20 writes per second including gate scans, a few hundred screens and phones listening. One venue server handles this easily.

## 5. Security and data protection

- **Learners are minors.** Store only what is needed. ID numbers use the `encrypted` cast. Photos are visible only to accreditation and gate staff. Public pages show name, school and results.
- Follow Zimbabwe's **Cyber and Data Protection Act** (2021): purpose limitation; consent from schools and parents for photos and streaming; a named data controller at IPA; delete photos and ID numbers 12 months after the last meet.
- HTTPS everywhere, including on the venue LAN (a real certificate for `arena.ivinarpark.academy` with local DNS, or a local CA on official devices).
- Personal accounts for officials; devices registered and revocable; short sessions on shared devices.
- Rate limits on login and public endpoints. Guest Wi-Fi fully isolated from operations.
- Backups: nightly encrypted off-site; hourly MySQL dumps to a second disk during a meet; a warm-standby replica on a second box.
- The GitHub repository is **public**. Never commit secrets, hostnames, IPs, or anything from `.env`. Keep commercial details (sponsor terms, prices, budgets) out of the repo.
