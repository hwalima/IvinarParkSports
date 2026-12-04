# Ivinar Park Sports Arena — Venue and Event Management System

**Technical Blueprint v1.3**
Codename: **ARENA**
Owner: Ivinar Park Academy (Trukumb Holdings) · Prepared: 29 November 2026
Status: Build guide for the 2027 NASH District, Provincial and National Athletics Competitions, and for every other kind of event the arena hosts afterwards
Revision 1.1: outdoor LED media screen, 3 × Starlink multi-WAN internet, professional event cameras (phone for development only)
Revision 1.2 (4 December 2026): photo-finish frame-scrub view with finish-line overlay, AWAITING_PHOTO_FINISH unit state, recording retention rules, why footage is stored server-side; stack updated to Laravel 13 as built
Revision 1.3 (4 December 2026): ARENA becomes a **multi-event platform**. The core record is an **Event** with a _kind_ (athletics meet, football tournament, venue hire, ticketed show, general); athletics is the first module, not the whole system (§1.3). New modules for venue hire and bookings (§7.17), ticketing (§7.18) and football (§7.19); data model, roles, delivery plan and decisions updated to match

---

## 0. How to read this document

| Section | For whom                  | What it settles                                       |
| ------- | ------------------------- | ----------------------------------------------------- |
| 1–3     | Management, sponsor, NASH | What the system does and why it is built this way     |
| 4–6     | Developers                | Stack, architecture, venue network                    |
| 7       | Developers, officials     | The modules, one by one                               |
| 8–10    | Developers                | Data model, real-time design, concurrency rules       |
| 11–12   | Developers, camera crew   | Video, replay and photo finish                        |
| 13      | Designers                 | Brand, colours, scoreboard design                     |
| 14–17   | Everyone                  | Security, performance targets, testing, delivery plan |

Where this document says **MUST**, it is a requirement for the February 2027 District meet. **SHOULD** is wanted for Provincial. **COULD** is wanted for National or later.

---

## 1. Purpose and context

Ivinar Park Academy (IPA) will host the NASH Insiza **District** athletics competition (~1,500 attendees, 2 days), the **Provincial** competition (1,800–2,000, 2 days) and possibly the **National** competition (~3,000, 2–3 days) in February–March 2027.

For these events the venue is branded **Ivinar Park Sports Arena**. IPA is also a school and may enter athletes, so the system keeps two identities completely separate:

| Identity                     | Role in the system                                                                                 |
| ---------------------------- | -------------------------------------------------------------------------------------------------- |
| **Ivinar Park Sports Arena** | The _venue_ and the _host/operator_. Owns the system, the scoreboards, the gates and the sponsors. |
| **Ivinar Park Academy**      | A _competing school_, treated exactly like every other school. No special access to results.       |

This separation is a design rule, not just a label (see §7.14 Integrity and §14). A host school whose athletes win must be able to show that no IPA staff member could change a result without leaving a trace.

The NASH meets come first, but they are not the only use. After them the arena will host **football competitions**, be **hired out** for meetings, church gatherings and functions, and run **ticketed shows** such as concerts. ARENA is therefore built as one platform for every event at the venue, with athletics as its first module (§1.3).

### 1.1 What the system must do

1. Run many athletics events **at the same time**: a triple jump flight being scored while a 100 m heat is timed, a high jump running in parallel, and the call room checking in the next race.
2. Record results quickly and correctly, rank them by the rules, and publish them to **scoreboards, phones and the announcer** within a second.
3. Control **gates, accreditation tags and attendance** for athletes, officials, staff, vendors and spectators.
4. Take **multiple camera feeds**, record them, and give **replays at real speed and in slow motion**, plus a **camera-based photo finish**. Events use **professional cameras**; during development a phone stands in as the camera (§11).
5. Drive the **outdoor LED media screen** at the arena with scoreboards, replays, announcements and sponsor content (§7.8).
6. Run **announcements** (PA script, screens, phones).
7. Show **sponsor branding** in a controlled, measurable way, e.g. _"Results brought to you by CBZ"_, and report impressions back to the sponsor.
8. Use the arena-wide **Starlink internet** for live broadcast and public results, while still working if the internet drops.
9. Be **mobile-first** and **very fast**.
10. Serve **other kinds of event** at the same venue (football, venue hire, ticketed shows) with the same gates, screens, accreditation, sponsors and reports, without forking the code (§1.3).

### 1.2 Out of scope for v1

- Certified fully automatic timing (FAT) hardware. The design leaves a clean upgrade path (§12.5).
- Accommodation booking (NASH arranges its own accommodation, per the MOU).
- Full Expo/vendor marketplace (the Events Booklet). A light version is Phase 3 (§17).
- Football, venue hire and ticketing are **not** needed for the District meet. Phase 1 only lays the shared foundation they need (§1.3, §17).

### 1.3 One platform, many kinds of event

The centre of the data model is an **Event**: anything that happens at the venue, with a start, an end, the spaces it uses and the people it lets in. Each event has a **kind**, and the kind switches on the modules it needs. Everything in the left column is built once and used by every kind.

| Shared platform (every event)                                          | Kind-specific modules                                                                     |
| ---------------------------------------------------------------------- | ----------------------------------------------------------------------------------------- |
| Venue, **spaces** and **bookings** with clash detection                | **Athletics meet:** age groups, disciplines, entries, heats and flights, results, records |
| Dates, sessions, schedule, status                                      | **Football tournament:** teams, squads, fixtures, groups/knockouts, match events, tables  |
| Organisations, people, users, roles                                    | **Venue hire:** client, quote, deposit, contract, setup and teardown windows              |
| Accreditation, signed QR tags, gates, zones, headcount, staff check-in | **Ticketed show:** ticket types, sales, QR tickets, general admission or seating          |
| LED screen and displays, announcements, sponsors, public portal        | **General:** schedule, spaces, guests and accreditation only                              |
| Reports, audit log, cloud mirror                                       |                                                                                           |

| Kind                  | Example                               | Modules switched on                                               |
| --------------------- | ------------------------------------- | ----------------------------------------------------------------- |
| `athletics_meet`      | NASH Insiza District Athletics 2027   | Athletics, accreditation, gates, screen, sponsors, public results |
| `football_tournament` | Inter-schools U15 football cup        | Football, accreditation, gates, screen, sponsors, tickets         |
| `venue_hire`          | Church conference in the hall, 2 days | Bookings, quote and contract, guests, gates                       |
| `ticketed_show`       | Saturday concert on the main field    | Ticketing, gates and headcount, screen, sponsors                  |
| `general`             | Board meeting in the VIP lounge       | Schedule and spaces only                                          |

Rules that follow from this:

- **Words.** "Event" always means the whole occasion. An athletics 100 m is a **discipline** in the catalogue and a **programme item** inside a meet. A football game is a **fixture**. "Meet" remains the everyday word for an athletics event.
- **Gates do not care why you are there.** An athlete's accreditation, a fan's ticket and a hire guest's pass are all signed QR credentials checked by the same gate app (§7.10, §7.18).
- **Spaces are booked, never assumed.** Every event books the spaces it uses for a time window, so a concert cannot be scheduled on the field during a meet (§7.17).
- **Screens show what is on.** The LED screen and the public portal pick their layouts by kind: athletics scoreboards, a football score bug and timer, or a show's line-up and sponsor loop.
- **Settings, not forks.** Age groups, scoring tables and ticket types are configuration on the event. New sports are new modules on the same core, not new apps.

---

## 2. Guiding principles

| #   | Principle                           | What it means in practice                                                                                                                                                                                                                                                                                                                    |
| --- | ----------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| P1  | **Venue-first, cloud-second**       | The system runs on a server **at the venue**, on the venue's own network. The arena has good internet (3 × Starlink, §6), and that is used for broadcast, the public results mirror and payments, but **scoring, timing, gates and the LED screen never depend on it**. Starlink can drop in heavy rain, and February–March is rainy season. |
| P2  | **Offline-tolerant devices**        | Every official's phone keeps working through a Wi-Fi drop and syncs when the signal returns. No result is ever lost because a tap failed.                                                                                                                                                                                                    |
| P3  | **One writer per thing**            | Each event has exactly one device allowed to write each kind of data at a time. This is how parallel events stay consistent (§10).                                                                                                                                                                                                           |
| P4  | **Append-only results**             | Results are never overwritten. Corrections are new entries that point to the old one, with who, when and why.                                                                                                                                                                                                                                |
| P5  | **Real-time by push**               | Screens never poll. The server pushes small changes over WebSockets.                                                                                                                                                                                                                                                                         |
| P6  | **Rules in code, settings in data** | Ranking rules (best mark, count-back, tie-breaks) are coded and tested. Age groups, points tables, entry limits and lane counts are configuration.                                                                                                                                                                                           |
| P7  | **Honest about timing**             | Camera-based timing (not certified FAT) is labelled for what it is. The system never shows "photo finish" accuracy it cannot deliver (§12).                                                                                                                                                                                                  |

---

## 3. Users and roles

| Role                                       | Typical device                             | What they do                                                |
| ------------------------------------------ | ------------------------------------------ | ----------------------------------------------------------- |
| Super Admin                                | Laptop                                     | System settings, users, devices                             |
| Meet Director                              | Laptop / tablet                            | Owns the meet; approves schedule; final say on operations   |
| Technical Delegate / Competition Secretary | Laptop                                     | Entries, seeding, start lists, results office, publishing   |
| Track Referee                              | Tablet                                     | Confirms track results, rules on DQs and false starts       |
| Field Referee                              | Tablet                                     | Confirms field results                                      |
| Field Judge (lead / recorder)              | Phone / tablet                             | Enters attempts for **one assigned** field event            |
| Starter / Starter's Assistant              | Phone                                      | Signals start, records false starts, confirms lanes present |
| Timekeeper                                 | Phone                                      | Hand times for an assigned lane (or place judge)            |
| Photo-Finish Judge                         | Laptop                                     | Reads the finish image, sets times and places               |
| Call Room Steward                          | Tablet                                     | Checks athletes in, verifies bibs and spikes                |
| Announcer                                  | Tablet / laptop                            | Announcements, PA script, screen messages                   |
| Camera Operator                            | Professional camera (phone in development) | Runs a camera position                                      |
| Production Operator                        | Production PC (vMix/OBS)                   | Programme feed to the LED screen and live stream            |
| Replay Operator                            | Laptop                                     | Marks clips, plays replays on the big screen                |
| Gate Steward                               | Phone                                      | Scans tags at a gate                                        |
| Team Manager (School)                      | Phone                                      | Enters athletes, views start lists, receives notices        |
| Jury of Appeal                             | Tablet                                     | Rules on protests                                           |
| Sponsor (e.g. CBZ)                         | Browser                                    | Views sponsor impression reports only                       |
| Public / Media                             | Phone                                      | Live results, schedule, replays (where allowed)             |
| Venue Manager                              | Laptop                                     | Spaces, bookings, hire quotes and contracts, venue calendar |
| Event Organiser (hirer)                    | Phone / laptop                             | Sees and manages **their own** hired event, guests, passes  |
| Box Office                                 | Phone / tablet                             | Sells and refunds tickets at the gate, cashes up            |
| Match Official (football)                  | Phone / tablet                             | Records goals, cards and substitutions for one fixture      |

Permissions are assigned **per role and per event**. A field judge assigned to _Girls U17 Triple Jump_ can write to that event only. Roles are managed with `spatie/laravel-permission`, with an extra `event_assignments` table for event-scoped rights.

---

## 4. Technology stack

You know Laravel and MySQL well, so the core is Laravel and MySQL. Everything else was chosen to make the real-time and video parts fast without leaving the PHP ecosystem for business logic.

### 4.1 Core

| Layer                  | Choice                                                                                  | Why                                                                                                                 |
| ---------------------- | --------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------- |
| Language / framework   | **PHP 8.3+, Laravel 13**                                                                | Your strength; mature; first-party real-time and queue tools                                                        |
| App server             | **Laravel Octane on FrankenPHP**                                                        | Keeps the app in memory. Typically 3–10× faster responses than PHP-FPM. Single binary, HTTP/2 and HTTP/3.           |
| Database               | **MySQL 8.4 LTS** (InnoDB)                                                              | Your strength. Row locking and unique keys give the concurrency guarantees in §10.                                  |
| Cache / queues / locks | **Redis 7**                                                                             | Cache, queues, atomic locks, rate limits, scoreboard snapshots                                                      |
| Real-time              | **Laravel Reverb** (first-party WebSocket server)                                       | Runs on our own server, so no internet dependency. Speaks the Pusher protocol, so **Laravel Echo** works unchanged. |
| Queue dashboard        | **Laravel Horizon**                                                                     | Monitors video jobs, sync jobs, PDF jobs                                                                            |
| Monitoring             | **Laravel Pulse** + Telescope (local only)                                              | Slow queries, slow jobs, exceptions during the meet                                                                 |
| Auth                   | **Laravel Sanctum** (SPA cookies + device tokens)                                       | Officials' devices get a long-lived device token, bound to the device                                               |
| Permissions / audit    | `spatie/laravel-permission`, `spatie/laravel-activitylog`                               | Roles, plus a full audit trail                                                                                      |
| Imports / exports      | `maatwebsite/excel`, `barryvdh/laravel-dompdf` (or `spatie/browsershot` for nicer PDFs) | Entry imports, start lists, result sheets                                                                           |
| QR codes               | `chillerlan/php-qrcode` or `simplesoftwareio/simple-qrcode`                             | Accreditation tags and tickets                                                                                      |

### 4.2 Front end

| Layer            | Choice                                                                | Why                                                                                                |
| ---------------- | --------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------- |
| Bridge           | **Inertia.js v2**                                                     | Laravel routes and controllers, with a modern SPA feel. No separate API project for the staff app. |
| UI framework     | **Vue 3 + TypeScript** (Composition API)                              | Quick to learn coming from Blade; Laravel's official starter kit supports it                       |
| Styling          | **Tailwind CSS v4** with brand tokens (§13)                           | Small CSS, consistent design                                                                       |
| State            | **Pinia**                                                             | Simple stores per screen                                                                           |
| Real-time client | **Laravel Echo** + `pusher-js` → Reverb                               |                                                                                                    |
| Offline storage  | **Dexie.js** (IndexedDB)                                              | The outbox of unsent results (§10.4)                                                               |
| PWA              | **vite-plugin-pwa** (Workbox)                                         | Installable on phones, offline app shell, fast loads                                               |
| QR scanning      | Native `BarcodeDetector` with **`zxing-wasm`** as fallback            | Fast scanning on Android Chrome; works on iOS too                                                  |
| Animation        | **GSAP** for scoreboard effects; CSS transitions elsewhere            | Smooth 60 fps sponsor and result animations                                                        |
| Video playback   | Native `<video>`, **WHEP** (WebRTC) for live, **hls.js** for recorded | Sub-second live view, frame-accurate replay                                                        |

> **Why not Livewire?** Livewire is excellent for admin screens, but scoreboards, camera pages and offline judge pads need full client-side control (offline queues, WebRTC, frame-stepping video). Inertia + Vue gives that and still feels like Laravel. Livewire/Filament **could** be used for back-office CRUD if you prefer; it can live alongside Inertia.

### 4.3 Video and media

| Component                  | Choice                                                                                                           | Role                                                                                                                                       |
| -------------------------- | ---------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------ |
| Media server               | **MediaMTX** (open source, single binary)                                                                        | Receives camera streams over **SRT**, **RTMP** or **WebRTC (WHIP)**; serves **WebRTC (WHEP)** and **HLS**; records to disk in segments     |
| Processing                 | **FFmpeg** (called from Laravel queue jobs)                                                                      | Cuts replay clips, extracts frames, builds the photo-finish composite, makes thumbnails, pushes the broadcast stream                       |
| Event cameras (production) | **Professional cameras** → hardware encoders (SDI/HDMI → SRT) and/or a production switcher                       | See §11. ARENA treats every camera as "a stream URL", so cameras can be swapped without code changes                                       |
| Development cameras        | Your phone: ARENA's `/camera` page (WHIP from the browser) or an encoder app such as **Larix Broadcaster** (SRT) | Stands in for a professional camera while building and testing. Same ingest path, so what works with the phone works with the real cameras |
| Production layer (SHOULD)  | **vMix** (Windows) or **OBS Studio**, optionally with a **Blackmagic ATEM** hardware switcher                    | Mixes cameras, replays and ARENA graphics into one programme feed for the LED screen and the live stream (§7.8.1)                          |

### 4.4 Tooling

- **Docker Compose** for the whole stack (same setup on a developer laptop, the venue server and the cloud mirror).
- **Pest** (PHP tests), **Vitest** (front-end units), **Playwright** (end-to-end, including a multi-device simulation).
- **Laravel Pint**, **Larastan** level 6+, **ESLint** + **Prettier**.
- **GitHub Actions** for CI; tagged releases deployed to the venue server.

---

## 5. System architecture

### 5.1 Big picture

```
                          ┌──────────────────── CLOUD (optional mirror) ───────────────────┐
                          │  results.ivinarpark.academy  (read-only public results/replays) │
                          │  Laravel + MySQL replica ← pushed by Sync Agent when online      │
                          │  YouTube / Facebook Live  ← programme feed (SRT/RTMP)            │
                          └───────────────▲─────────────────────────────────────────────────┘
                                          │ outbound only — 3 × Starlink Standard
                                          │ via multi-WAN gateway (failover + policy routing, §6.1)
┌─────────────────────────────── VENUE: Ivinar Park Sports Arena ───────────────────────────────┐
│                                                                                                │
│   EDGE SERVER (mini PC / small server, UPS-backed)                                             │
│   ┌──────────────────────────────────────────────────────────────────────────────────────┐   │
│   │ Caddy/FrankenPHP (TLS, HTTP/3)                                                       │   │
│   │   ├── Laravel Octane  ── MySQL 8.4 ── Redis 7                                        │   │
│   │   ├── Laravel Reverb (WebSockets)                                                    │   │
│   │   ├── Horizon workers (video, PDF, sync, notifications)                              │   │
│   │   └── MediaMTX (WHIP/SRT in → WHEP/HLS out, recording) + FFmpeg                      │   │
│   └──────────────────────────────────────────────────────────────────────────────────────┘   │
│                ▲ LAN / Wi-Fi (separate SSIDs / VLANs, see §6)                                  │
│   ┌────────────┼──────────────┬──────────────────┬──────────────────┬──────────────────┐      │
│   Judges'   Timekeepers'   Gate scanners    Pro cameras →      Production PC       Announcer   │
│   phones     phones         (PWA)           SRT encoders       (vMix/OBS) ──HDMI──► LED        │
│                                             (phone in dev)     + Screen Player PC   processor  │
│                                                                                     ──► OUTDOOR│
│                                                                                     LED SCREEN │
└────────────────────────────────────────────────────────────────────────────────────────────────┘
```

### 5.2 Why an edge server at the venue

The arena will have good internet, so this is a deliberate choice, not a workaround:

- Score entry → LED screen latency on a local network is **tens of milliseconds**. Through a cloud server and back over Starlink it is typically 100–300 ms on a good minute, and nothing during an outage.
- Professional camera feeds are 8–15 Mbps each at 1080p. Recording and replaying four or five cameras locally is easy; sending them all up to the cloud would use most of the Starlink upload capacity that the live stream needs.
- Gates must keep scanning, and the LED screen must keep showing results, through any internet outage.
- Starlink uses **CGNAT** (no inbound connections), so a cloud server could not reach venue devices anyway. ARENA's design only ever connects **outbound**: the venue pushes results to the cloud mirror and the stream to YouTube/Facebook.
- Remote support for the developer during the meet goes through an outbound tunnel (**Tailscale** or **Cloudflare Tunnel**), not open ports.

### 5.3 Suggested edge server

| Item    | Minimum           | Recommended                                                       |
| ------- | ----------------- | ----------------------------------------------------------------- |
| CPU     | 6-core modern x86 | 8+ cores (FFmpeg benefits)                                        |
| RAM     | 16 GB             | 32 GB                                                             |
| Storage | 1 TB NVMe         | 2 TB NVMe (video) + external backup disk                          |
| GPU     | —                 | Intel iGPU with Quick Sync, for hardware video encoding in FFmpeg |
| Power   | UPS (≥30 min)     | UPS + generator feed                                              |
| Spare   | —                 | Second identical box with a MySQL replica (warm standby)          |

### 5.4 Application structure

A single Laravel application, organised by **domain** so modules stay independent:

```
app/
  Domain/
    Events/          # events of every kind, sessions, schedule, status
    Venue/           # venue, spaces, bookings, clash detection, hire
    Ticketing/       # ticket types, orders, payments, QR tickets
    Football/        # teams, squads, fixtures, match events, standings
    Registry/        # schools, athletes, officials, age groups
    Entries/         # entries, entry limits, imports
    Competition/     # events, rounds, heats/flights, start lists, seeding
    Results/         # performances, attempts, ranking engines, records
    Timing/          # clock sync, start signals, hand times, photo finish
    Scoring/         # team points, medal tables, qualifiers
    Access/          # accreditation, tags, gates, zones, attendance, tickets
    Media/           # cameras, recordings, clips, replays
    Broadcast/       # scoreboards, display layouts, overlays
    Announcements/
    Sponsors/        # sponsor assets, placements, impressions
    Integrity/       # protests, audit, conflict-of-interest
    Sync/            # cloud mirror outbox
  Http/              # controllers (thin), requests, resources
  Events/            # broadcastable Laravel events
resources/js/
  pages/             # Inertia pages, grouped by role
  apps/
    judge/           # offline-capable judge pad
    gate/            # gate scanner
    camera/          # camera publisher
    scoreboard/      # display client (also used as OBS overlay)
```

---

## 6. Venue network plan

The 6-hectare site needs **outdoor Wi-Fi** that is planned, not improvised.

| SSID / VLAN              | Users                                            | Security                                                                                       | Notes                                                                                             |
| ------------------------ | ------------------------------------------------ | ---------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------- |
| `ARENA-OPS`              | Officials, judges, timekeepers, gates, announcer | WPA2/3-Enterprise or WPA2-PSK, **hidden**, MAC allow-list for registered devices               | Priority QoS                                                                                      |
| `ARENA-CAM` (VLAN)       | Camera encoders, production PC                   | **Wired** (Ethernet or fibre); 5 GHz Wi-Fi only for the dev phone and wireless/roaming cameras | Video must never share airtime with spectators                                                    |
| `ARENA-DISPLAY` (VLAN)   | Screen Player PC, LED processor, TVs             | **Wired only**                                                                                 | The LED screen must never depend on Wi-Fi                                                         |
| `ARENA-BROADCAST` (VLAN) | Streaming encoder / production PC uplink         | Wired                                                                                          | Routed to its own Starlink WAN (§6.1)                                                             |
| `IvinarPark-Guest`       | Spectators, vendors                              | Captive portal                                                                                 | Splash page can carry sponsor message (Booklet §6.3); rate-limited; isolated from all other VLANs |

- **Hardware:** a managed PoE switch plus 4–6 outdoor access points (e.g. Ubiquiti UniFi or TP-Link Omada outdoor range) on poles at the track bends, the finish line, field event areas and the gate.
- **Backhaul:** fibre or a point-to-point wireless link between the finish-line tower and the server room.
- **Time:** the edge server runs an **NTP** service (chrony) so every device can sync to the same clock (§12.1).
- **Test day:** a full network load test with phones, cameras, the LED screen and the live stream at the venue **before** the District meet (§17).

### 6.1 Internet: 3 × Starlink Standard with multi-WAN

The plan is three Starlink Standard kits feeding one cloud-managed device with multiple WAN ports, giving internet across the whole arena.

**Check the device type.** Combining several internet connections (load balancing, failover, policy routing) is done by a **router/gateway**, not by a switch. Many "cloud-managed" product lines sell both (e.g. UniFi Cloud Gateway, TP-Link Omada multi-WAN routers, Peplink Balance, MikroTik). Make sure the device with the three WAN ports is a gateway; the managed **switch** then sits behind it carrying the VLANs above.

**Know what multi-WAN does and doesn't do.** Normal multi-WAN load balancing spreads _separate connections_ across the links. It does **not** add the three uploads together for _one_ connection. A single live stream to YouTube will use one Starlink's upload, which is typically **5–20+ Mbps** and varies through the day. That is enough for one 1080p stream at 6–8 Mbps, with care. Only **bonding** (e.g. Peplink SpeedFusion, which needs a paid cloud hub or a second Peplink device) combines links for a single stream.

**Recommended policy routing (no bonding needed):**

| WAN        | Primary traffic                                                      | Fails over to                              |
| ---------- | -------------------------------------------------------------------- | ------------------------------------------ |
| Starlink 1 | **Live broadcast stream** only (`ARENA-BROADCAST` VLAN)              | Starlink 2                                 |
| Starlink 2 | ARENA cloud sync, payments, notifications, remote support, officials | Starlink 1 / 3                             |
| Starlink 3 | **Guest Wi-Fi** (spectators, vendors), rate-limited per user         | Starlink 2 (guest capped hard on failover) |

- Use a **dedicated** link for the stream so spectators' phones can never starve the broadcast.
- Cap guest bandwidth per device (e.g. 2–3 Mbps) and block large downloads/streaming services on guest if needed.
- ARENA's Sync Agent and the stream encoder both **buffer and retry** on a link drop, so a short outage loses nothing: the stream resumes and the cloud mirror catches up.
- Mount the three dishes with a **clear view of the sky**, apart from each other and away from the LED screen structure; check them in the Starlink app for obstructions. Heavy rain can still cut all three at once, which is why scoring never depends on them.

**What the internet enables (moved earlier in the plan, §17):** live streaming with ARENA graphics, a real-time public results mirror, Paynow ticket payments, SMS/WhatsApp notices to team managers, and remote support during the meet.

---

## 7. Modules

Each module lists its key features, priority (MUST / SHOULD / COULD), and the main screens.

### 7.1 Event and Meet Setup and Scheduling — MUST

- Create an **event** of any kind (§1.3). For an athletics meet (e.g. _NASH Insiza District Athletics 2027_): level (District / Provincial / National), dates, sessions, venue.
- Venue model: **Ivinar Park Sports Arena**, with its facilities: track (**lane count configurable**, 8 or 10), field areas (LJ/TJ runways and pits, HJ fan, shot/discus/javelin sectors), call room, gates and zones.
- Age groups and gender categories are configurable (e.g. U14, U17, U20 Boys/Girls — confirm NASH's categories), with DOB cut-off rules.
- **Discipline catalogue** (athletics): sprints, middle/long distance, hurdles, relays, steeplechase, jumps (LJ, TJ, HJ, PV), throws (SP, DT, JT, HT), combined events (later).
- **Meet programme:** the disciplines a meet runs, per age group and gender, each placed in a session and a space. Entries, heats and start lists hang off programme items.
- **Timetable builder** with clash detection: same athlete in two events at overlapping times, two events in the same area, or officials double-booked.
- Copy a meet as a template (District → Provincial → National).

### 7.2 Registry (Schools, Athletes, Officials) — MUST

- Schools, grouped by cluster/district/province, with logos and colours.
- Athletes: name, gender, DOB, school, photo (optional), birth-certificate/ID number (stored encrypted), unique athlete ID that follows them from District to National.
- Officials and volunteers with qualifications and roles.
- Duplicate detection (same name + DOB + school).

### 7.3 Entries — MUST

- Team Managers enter athletes per event, online or by **Excel template import**.
- Rules enforced: age eligibility, entries per school per event, events per athlete, relay squad sizes.
- Entry deadline and lock; late changes need Technical Delegate approval.
- **Qualifier import:** Provincial entries are created automatically from District qualifiers (§7.9), and National entries from Provincial.
- Bib number generation and printing (bib + accreditation can be the same tag, §7.10).

### 7.4 Competition Management (Seeding, Heats, Start Lists) — MUST

- Rounds: heats → semi-finals → final, with qualification by place (Q) and time (q).
- Seeding by entry mark, with **serpentine** distribution into heats and **lane draws** by the configured rules (best-ranked athletes drawn into the middle lanes; with a 10-lane track, the configuration decides which lanes are used).
- Field events: flights and competition order; **top-8 rule** for the final three attempts in horizontal jumps and throws (reverse order of ranking after round 3). Number of attempts configurable for school level.
- Vertical jumps: starting height and progression table.
- Start lists in PDF and on screen; pushed to call room, announcer and scoreboards.

**Event state machine** (every heat/flight goes through it):

```
SCHEDULED → CALL_ROOM_OPEN → CALL_ROOM_CLOSED → IN_PROGRESS
   → AWAITING_PHOTO_FINISH (track only, when a photo finish is being read; skipped otherwise)
   → PROVISIONAL (results entered, referee not yet signed)
   → OFFICIAL    (referee signed; protest window open, default 30 min, configurable)
   → FINAL       (window closed, no open protests)  → PUBLISHED
           ↘ UNDER_PROTEST → (Jury decision) → OFFICIAL/FINAL
```

Each transition is recorded with the user, device and time. Screens show the state clearly ("PROVISIONAL" in a badge) so no one confuses an unofficial result with a final one.

**AWAITING_PHOTO_FINISH** is entered automatically when the Photo-Finish Judge opens the unit's finish (or by the Track Referee calling for one). While in it, scoreboards show the heat's line-up (lanes and names, no places or times) with an "Awaiting photo finish" badge, and the announcer console shows the same, so the crowd sees why results are not up yet rather than a screen that looks stuck. Saving the reads moves the unit to PROVISIONAL.

### 7.5 Track Results and Timing — MUST

- **Starter pad:** big START button (records server-synced start time), false start (yellow/black-and-white card or DQ, per the rule set chosen), DNS marking.
- **Hand timing pad:** each timekeeper is assigned a lane (or a place). One large STOP button per lane; times recorded locally to the millisecond against the synced clock (§12.1), then rounded per the rule set.
- **Hand-timing rule engine:** with three watches per lane, if two agree that time is used; if all three differ, the middle time is used; times are rounded **up** to the next 1/10 s, as World Athletics hand-timing rules require. The engine is configurable in case NASH uses fewer timekeepers.
- **Place judges:** record finishing order as a check against times.
- **Photo-finish input** (SHOULD, §12): times and places from the photo-finish judge override hand times when available.
- **Wind** entry for 100 m, 200 m, 100/110 m hurdles; "wind-assisted" flag above +2.0 m/s.
- Codes: DNS, DNF, DQ (with rule reference), FS.
- Relays: squad, running order, changeover infringements.
- Distance races: lap counter and bell, lapped-runner tracking (SHOULD).
- Chief Timekeeper confirms → Track Referee signs.

### 7.6 Field Results — MUST

**Horizontal jumps and throws (LJ, TJ, SP, DT, JT, HT):**

- Judge pad shows the competition order; current athlete highlighted, next athlete "on deck".
- Per attempt: mark (e.g. `12.47`), foul `X`, pass `–`, retired `r`; **wind** for LJ and TJ.
- Large number pad, input check (marks out of a sensible range for the age group trigger a confirm).
- Ranking: best mark; ties broken by second-best, then third-best, and so on.
- Automatic top-8 re-ordering after round 3.

**Vertical jumps (HJ, PV):**

- Height grid; per height `O` (clear), `X` (fail), `–` (pass); three consecutive failures eliminate.
- Ranking by **count-back**: fewest failures at the last cleared height, then fewest total failures, then jump-off decision for first place (per rule set).
- Bar raise suggestions from the progression table.

**Every attempt** is sent to the server the moment it is entered (or queued offline) and pushed to scoreboards and the announcer.

### 7.7 Results Engine and Records — MUST

- Ranking engines per event type, **pure PHP classes with full unit test coverage** (track, horizontal field, vertical field, relays; combined events later).
- Records: meet record, district/provincial/national school records, personal bests if history exists. A new record raises a **"MR"/"NR" flag** that triggers scoreboard effects and an announcement suggestion.
- Corrections create a new version with a reason; the old version stays visible in the audit log.
- Result sheets in PDF, signed by the referee in the app.

### 7.8 Scoreboards and Displays — MUST

- Display clients are **browser pages in kiosk mode** on TVs, projectors or LED controllers (any device with Chrome: mini PC, Android TV box, laptop over HDMI).
- Each display is registered as a **Display Device** and assigned a **layout**, controlled remotely from the Broadcast console:

| Layout               | Shows                                                   |
| -------------------- | ------------------------------------------------------- |
| Track live           | Start list → running clock → finishing order with times |
| Field live           | Current athlete, attempt, mark, live standings          |
| Results rotator      | Latest official results, cycling                        |
| Medal / points table | By school, district                                     |
| Schedule / next up   | Next events and call room times                         |
| Replay               | Replay clips from §11                                   |
| Announcement         | Full-screen message (overrides others)                  |
| Sponsor              | Sponsor full-screen slot (§7.12)                        |

- The same pages work as **OBS browser sources** for a live stream (transparent background option).
- The display client keeps the last known state locally, so a network blip never blanks a screen.

#### 7.8.1 The outdoor LED media screen

The main display is an **outdoor LED screen**. LED screens behave differently from TVs, and the scoreboard layouts are designed for that.

**Signal chain.** An LED screen is driven by an **LED processor / sending card** (e.g. Novastar, Colorlight, Linsn) that takes an HDMI or DVI input. Two ways to feed it:

| Mode                     | Chain                                                                                                                                    | When                                                        |
| ------------------------ | ---------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------- |
| **A. Direct** (MUST)     | **Screen Player PC** (mini PC, Chrome in kiosk mode, ARENA display page) → HDMI → LED processor                                          | District meet. Simple, few moving parts, no operator needed |
| **B. Produced** (SHOULD) | Cameras + replays + ARENA graphics → **vMix/OBS** (and/or ATEM) → HDMI → LED processor. Same programme feed also goes to the live stream | Provincial/National, once there is a production operator    |

In mode B, ARENA's scoreboard and lower-third pages are added to vMix/OBS as **browser inputs** with transparent backgrounds, so results, clocks and sponsor badges sit over live camera pictures. Keep a mode-A Screen Player PC wired in as a **backup input** on the LED processor: if the production PC fails, switch inputs and results keep showing.

**Resolution and layout.**

- LED screens often have **non-standard pixel sizes** (e.g. 1536 × 768, 960 × 480, 1280 × 640), set by the number of cabinets and the pixel pitch. The display page renders to a **configurable canvas** (width × height in pixels, from the Broadcast console) and scales all layouts to it, so a layout designed once fits whatever screen is installed.
- Typical outdoor pixel pitch is **P6–P10**, so the screen has far fewer pixels than a TV of the same size. Design rules for LED layouts:
    - Text no smaller than about **1/20 of screen height**; names and times much larger.
    - **Bold, condensed** typefaces; no thin weights; no small icons.
    - **Pure black background (#0a0a0a)**: on LED, black is "pixels off", which gives the best contrast in sunlight and saves power. Avoid large white areas; they glare and run hot.
    - Show at most **8 result rows** at once; rotate pages rather than shrinking text.
    - Safe margins of ~3% on all edges (some screens have masked or uneven edge cabinets).
- **Brightness schedule:** high in daytime sun, lower at dusk. Most LED processors do this with a light sensor or schedule; ARENA only needs a "night mode" layout option with less white.
- **Refresh and frame rate:** output **50 Hz** (1080p50 or the screen's native rate) to match Zimbabwe's 50 Hz mains and the cameras (§11), which avoids flicker and judder on camera shots of the screen.

**Content on the LED screen** (driven by the Broadcast console, §7.8 layouts): live track clock and results, field standings, replays and photo-finish images, announcements (emergency messages override everything), points/medal tables, and sponsor slots with logged impressions (§7.12).

### 7.9 Team Scoring, Medals and Qualifiers — MUST

- Points table configurable (e.g. 8-7-6-5-4-3-2-1 for places 1–8; relays may score double).
- Live school standings, boys/girls/overall, by age group.
- Medal table.
- **Qualifier lists** for the next level (top N per event, plus best losers if configured), exported directly into the next meet's entries.

### 7.10 Accreditation, Gate Tags and Access Control — MUST

**Accreditation categories** (each has a colour band on the tag): Athlete, Team Official, Technical Official, Volunteer/Staff, Media, VIP/Sponsor, Vendor/Exhibitor, Spectator.

**Zones** (access matrix per category):

| Zone                          | Example access                                                  |
| ----------------------------- | --------------------------------------------------------------- |
| Z1 Field of play              | Athletes (their event only, via call room), Technical Officials |
| Z2 Call room / warm-up        | Athletes, Team Officials                                        |
| Z3 Officials / results office | Technical Officials, Staff                                      |
| Z4 Media / camera positions   | Media, Camera Operators                                         |
| Z5 VIP / hospitality          | VIP, Sponsors                                                   |
| Z6 Expo village               | All                                                             |
| Z7 Spectator stands           | All                                                             |

**Tags:**

- Printed PVC/paper cards on lanyards, with photo, name, category colour, zones and a **QR code**.
- The QR carries a **signed payload** (`tag_id`, category, zones, valid dates, signed with an Ed25519 key). Gate phones carry only the public key, so they can **verify a tag offline** and reject forgeries even when the network is down.
- NFC wristbands COULD be added later; the data model supports any credential type.

**Gate app (PWA on phones):**

- Camera opens straight into scan mode; result in under 300 ms: big **green ✓ / red ✗**, photo of the holder for a visual check, reason for a refusal.
- Modes: entry, exit, zone check.
- **Anti-passback** (a tag already inside cannot enter again without an exit) — configurable per gate.
- Scans queue offline and sync afterwards; revoked tags are pushed to gates as a deny-list.

**Attendance and headcount:**

- Live count of people inside, per zone and overall — important for safety and for the ablution ratio in the MOU (1 unit per 50 people).
- Staff/volunteer/official clock-in and clock-out (attendance register, exportable for payment of cleaning and security staff per the proforma).
- **Call room check-in** is attendance for athletes: an athlete not checked in is marked DNS automatically when the call room closes (with a confirm step).

**Spectator tickets** — SHOULD:

- Gate fee tickets (Booklet §9) as QR codes, sold at a gate POS or online.
- Payment integration COULD use **Paynow** (Zimbabwe's main gateway: EcoCash, OneMoney, cards) once online sales are wanted. Cash sales at the gate are recorded with a numbered receipt, following the Booklet's financial controls.

### 7.11 Announcements — MUST

- **Announcer console** with:
    - Auto-generated scripts from the schedule and results: _"First call, Girls Under 17, 100 metres, heats, to the call room"_, _"Results of the Boys Under 20 Long Jump…"_.
    - Templates with variables; quick buttons for common calls.
    - Priorities: **Emergency / Lost child** (overrides all screens), **High**, **Normal**, **Sponsor**.
- Outputs: big screens (overlay or full screen), the public results page, team manager phones (web push), and optionally **text-to-speech** through the PA (browser TTS for testing; an offline voice such as Piper COULD be added).
- Scheduled announcements (e.g. call room calls generated automatically 30 min before each event).
- Log of everything announced, for the post-event report.

### 7.12 Sponsors, Score Badges and Effects — SHOULD (MUST if CBZ signs)

This module is what makes "Scores managed by CBZ" real and measurable.

- **Sponsor** records with brand assets (logo variants for dark and light backgrounds, colours, short taglines).
- **Placements** — named slots on displays and overlays:

| Placement           | Example                                                        |
| ------------------- | -------------------------------------------------------------- |
| Results badge       | _"Results brought to you by CBZ"_ lock-up on every result card |
| Timing clock        | _"Official timing: [sponsor]"_ under the running clock         |
| Event title sponsor | _"CBZ Girls U17 100 m Final"_                                  |
| Record moment       | Sponsor sting that plays with a new meet record animation      |
| Full-screen slot    | Rotating sponsor screen between events                         |
| Replay bumper       | 2-second sponsor bumper before each replay                     |
| Guest Wi-Fi splash  | Sponsor message on the captive portal                          |

- **Rules:** which sponsor owns which placement, rotation share, frequency caps, category exclusivity (e.g. only one bank), and the Booklet's content rules (no alcohol, tobacco, gambling or adult content).
- **Effects library** (GSAP): result card slide-in, leader change flip, record burst, medal reveal, podium sequence. All effects respect the brand colours (§13) and can be switched off for a sober mode.
- **Proof of delivery:** every time a sponsor element is shown, the display client logs an impression (placement, duration, screen, time). The sponsor report (PDF) shows _what was shown, where, how often, for how long_ — the evidence a bank needs to justify the sponsorship.

### 7.13 Media: Cameras, Replays and Photo Finish — SHOULD

Detailed in §11 and §12. Summary:

- Register camera sources (professional cameras via encoders at events; phones in development); live multi-view wall; continuous recording.
- Replay operator marks clips; plays them on screens at **real speed** (1×) with a time-synced clock overlay, and in **slow motion** (0.5×, 0.25×, frame-by-frame).
- Camera-based photo finish producing a finish-line composite image and times for review, plus a frame-scrub view with a draggable finish-line overlay for close calls (§12.3).
- Recording retention rules so the edge server disk never fills mid-meet, while evidence for protests is always kept (§11.3).

### 7.14 Integrity, Protests and Audit — MUST

- **Audit log** of every write: user, device, IP, before/after, time. Cannot be edited from the app.
- **Conflict-of-interest flags:** officials are linked to their school. A judge linked to Ivinar Park Academy (or any school) entering or correcting a result involving their own school's athlete is **flagged** for referee attention. Configurable to block instead of flag.
- **Protests:** Team Manager files a protest in the app (time-stamped against the protest window); referee decision; appeal to the Jury of Appeal; outcome recorded and results updated through the normal correction path.
- **Device control:** officials' devices must be registered; a lost device can be revoked instantly.

### 7.15 Public Portal — MUST

- Live results, start lists, schedule, medal/points tables, records, replays (where allowed) — on any phone, no login.
- School pages: a school sees its athletes, results and qualifiers.
- Served from the venue server on guest Wi-Fi **and** mirrored to the cloud for people elsewhere (§5.1).

### 7.16 Reports — MUST

- Start lists, result sheets, full results book, medal/points tables, qualifier lists (PDF/Excel).
- Gate and attendance reports, headcount over time.
- Sponsor impression reports.
- Post-event report pack matching the Booklet's Annexure E.

### 7.17 Venue Spaces, Bookings and Hire — MUST (foundation) / SHOULD (hire)

- **Spaces:** every bookable part of the venue: track, field event areas, main football pitch, hall, VIP lounge, stage area, parking, call room, gates. Each has a type, a capacity and whether it can be hired.
- **Bookings:** an event books one or more spaces for a time window, including setup and teardown time. Two confirmed bookings of the same space cannot overlap; tentative holds show as warnings.
- **Venue calendar:** month and week views of every booking across spaces, filterable by kind.
- **Hire (SHOULD):** client details, quote from a rate card (per space, per hour/day, extras such as PA, screen time, chairs, security), deposit and balance, contract PDF, status (enquiry → quoted → confirmed → completed / cancelled).
- Event Organisers (hirers) can be given a login that sees only their own event: guest lists, passes and the run-sheet.

### 7.18 Ticketing — SHOULD

- **Ticket types per event:** e.g. General, VIP, Student, Early bird; price, quantity, sales window, and which zones each type opens.
- **Sales:** box office at the gate (cash and mobile money), and online pre-sale once payments are agreed (Paynow / EcoCash, §19).
- **Tickets are credentials:** each ticket is a signed QR code checked by the same gate app as accreditation (§7.10), with anti-passback and live headcount per zone.
- **General admission first;** reserved seating (seat maps) is COULD.
- Refunds, comps (complimentary tickets) and sales reports by type, channel and seller; cash-up per box office shift.

### 7.19 Football — COULD

- **Teams and squads** linked to organisations (schools, clubs), with player registration and age eligibility re-using the athletics age-group rules.
- **Competition formats:** league, groups then knockout, straight knockout; fixture generator with space and time slots from the venue calendar.
- **Match centre:** one match official device records goals, cards, substitutions and the match clock (one writer per fixture, §10).
- **Standings** (points, goal difference, head-to-head as configured), top scorers, discipline report.
- **LED screen:** score bug with timer, line-ups, goal and card animations, sponsor slots, reusing the scoreboard canvas (§7.8.1).

---

## 8. Data model (core tables)

Simplified. All tables have `id` (BIGINT), `created_at`, `updated_at`. `uuid` columns are generated on the client for anything created offline.

### 8.1 Meet and venue

```
venues                (name "Ivinar Park Sports Arena", lane_count, timezone)
events                (venue_id, kind[athletics_meet|football_tournament|venue_hire|ticketed_show|general],
                       name, starts_on, ends_on, status, level (athletics only), rule_set_id,
                       settings JSON)   -- "meet" = an event of kind athletics_meet
event_sessions        (event_id, name, starts_at, ends_at)
spaces                (venue_id, type, name, capacity, is_bookable)   -- was venue_areas
space_bookings        (event_id, space_id, starts_at, ends_at, setup_minutes, teardown_minutes,
                       status[hold|confirmed|cancelled])
rule_sets             (name, hand_timing_rule, attempts_count, top8_rule, protest_minutes,
                       points_table JSON, wind_limit)
age_groups            (event_id, code "U17", gender, dob_from, dob_to)   -- athletics and football
```

### 8.2 People

```
organisations         (type[school|district|province|sponsor|host], name, parent_id, colours, logo)
athletes              (uuid, first_name, last_name, gender, dob, organisation_id,
                       id_number_encrypted, photo_path)
officials             (user_id, organisation_id, qualifications JSON)
users                 (name, phone, email, password, organisation_id)
devices               (uuid, user_id, type[judge|gate|camera|display|announcer], name,
                       token_hash, last_seen_at, revoked_at)
```

### 8.3 Competition

```
disciplines           (code "100m"|"TJ"|..., type[track|horizontal|vertical|relay|combined],
                       wind_required, unit[time|distance|height])   -- athletics catalogue
programme_items       (event_id, discipline_id, age_group_id, event_session_id, space_id,
                       name, scheduled_at, entry_limit_per_school)
rounds                (programme_item_id, type[heat|semi|final|qualification], order,
                       qualify_by_place, qualify_by_time)
units                 (round_id, number, scheduled_at, status, state_changed_at)
                       -- "unit" = a heat (track) or a flight (field)
entries               (programme_item_id, athlete_id | relay_team_id, seed_mark, status)
start_positions       (unit_id, entry_id, lane | order, bib)
relay_teams           (organisation_id, programme_item_id, name), relay_members(...)
event_assignments     (unit_id or programme_item_id, user_id, device_id,
                       role[lead_judge|recorder|timekeeper_lane_n|starter|...], is_writer)
```

### 8.4 Results (append-only)

```
performances          (uuid, unit_id, start_position_id, mark_raw, mark_numeric,
                       wind, place, status[ok|dns|dnf|dq|nm], dq_rule, version,
                       supersedes_id, entered_by, device_id, entered_at)
attempts              (uuid, unit_id, start_position_id, round_no, attempt_no,
                       height (vertical), result[mark|X|-|O|r], mark_numeric, wind,
                       version, supersedes_id, entered_by, device_id, entered_at)
                       UNIQUE (unit_id, start_position_id, round_no, attempt_no, height, version)
hand_times            (uuid, unit_id, lane, timekeeper_user_id, watch_no, raw_ms, device_id)
start_signals         (uuid, unit_id, server_time_ms, source[starter_button|audio], device_id)
records               (scope[meet|district|provincial|national], discipline_id,
                       age_group_code, gender, mark_numeric, athlete_name, set_on, set_at_event_id)
team_scores           (event_id, organisation_id, age_group_id, gender, points, golds, silvers, bronzes)
protests              (unit_id, filed_by, filed_at, reason, status, decision, decided_by)
```

### 8.5 Access

```
credentials           (uuid, holder_type, holder_id, category, zones JSON, valid_from,
                       valid_to, signature, revoked_at, printed_at)
gates                 (venue_id, name, zone_from, zone_to, anti_passback)
access_scans          (uuid, credential_id, gate_id, device_id, direction[in|out],
                       decision[allow|deny], reason, scanned_at, synced_at)
zone_presence         (credential_id, zone, entered_at, exited_at)   -- headcount
staff_attendance      (user_id, clock_in_at, clock_out_at, role, gate_id)
ticket_types          (event_id, name, price, quantity, sales_from, sales_to, zones JSON)
ticket_orders         (uuid, event_id, buyer_name, buyer_phone, channel[box_office|online],
                       total, payment_method, payment_ref, status, sold_by)
tickets               (uuid, ticket_order_id, ticket_type_id, credential_id, status)
```

### 8.6 Media, broadcast, announcements, sponsors

```
cameras               (device_id, name, position[finish|start|bend|field_area], stream_path,
                       clock_offset_ms)
recordings            (camera_id, segment_path, starts_at_ms, ends_at_ms, fps, retain_until)
clips                 (unit_id, camera_id, in_ms, out_ms, path, status, created_by,
                       retain_until, legal_hold)   -- legal_hold: linked to a protest or record
photo_finishes        (unit_id, camera_id, source_path, fps, composite_path,
                       finish_line_x, status)
photo_finish_reads    (photo_finish_id, lane, frame_index, time_ms, place,
                       source[composite|frame], read_by)
displays              (device_id, name, layout, settings JSON)
announcements         (event_id, priority, text, targets JSON, scheduled_at, sent_at, sent_by)
sponsors              (organisation_id, assets JSON, category, exclusive)
sponsor_placements    (sponsor_id, placement, event_id, share, starts_at, ends_at)
sponsor_impressions   (placement_id, display_id, shown_at, duration_ms)   -- high-volume
```

### 8.7 Venue hire and football (later phases)

```
hire_agreements       (event_id, client_organisation_id, contact_user_id, quote JSON, total,
                       deposit_paid, balance_paid, status, contract_path)
rate_cards            (space_id, unit[hour|half_day|day], price, extras JSON)
teams                 (event_id, organisation_id, name, age_group_id, colours)
squad_members         (team_id, person_id, shirt_number, position)
fixtures              (event_id, stage, group, home_team_id, away_team_id, space_id,
                       kickoff_at, status, home_score, away_score)
match_events          (uuid, fixture_id, minute, type[goal|own_goal|yellow|red|sub|period],
                       team_id, player_id, related_player_id, entered_by, device_id, version)
```

`sponsor_impressions` and `access_scans` are high-volume. Write them in batches through Redis and a queue worker, and partition by month if they grow.

---

## 9. API and real-time design

### 9.1 HTTP endpoints (examples)

```
POST /api/v1/units/{unit}/attempts            # field attempt (idempotent by uuid)
POST /api/v1/units/{unit}/hand-times          # timekeeper stop
POST /api/v1/units/{unit}/start               # starter
POST /api/v1/units/{unit}/transition          # state change (e.g. PROVISIONAL → OFFICIAL)
POST /api/v1/gates/{gate}/scans               # batch of scans (offline sync)
POST /api/v1/sync/outbox                      # generic batch for offline queues
GET  /api/v1/time                             # clock sync probe (§12.1)
GET  /api/v1/units/{unit}/snapshot            # full state for a screen that just connected
```

- Every write carries a client `uuid` (**idempotency key**). Sending the same write twice is harmless: the server returns the stored result.
- Every write carries the client's `entered_at` (synced clock) and the server stores its own `received_at`.

### 9.2 WebSocket channels (Reverb)

| Channel                      | Type     | Who listens                | Payload                                                   |
| ---------------------------- | -------- | -------------------------- | --------------------------------------------------------- |
| `meet.{id}.public`           | public   | scoreboards, public portal | published results, schedule changes                       |
| `unit.{id}`                  | public   | scoreboards, announcer     | attempt added, time added, ranking changed, state changed |
| `unit.{id}.officials`        | private  | judges, referees           | provisional data, corrections, protests                   |
| `meet.{id}.announcements`    | public   | displays, portal           | announcements                                             |
| `meet.{id}.control`          | private  | displays                   | layout changes, replay play commands                      |
| `gate.{id}`                  | private  | gate phones                | deny-list updates                                         |
| `presence.meet.{id}.devices` | presence | Meet Director              | which devices are online                                  |

**Message design rule:** broadcast **small deltas with a sequence number** (`unit_seq`). A client that sees a gap in sequence numbers fetches `/snapshot` and carries on. This makes screens self-healing after any network blip.

```json
{
    "type": "attempt.added",
    "unit_id": 812,
    "seq": 47,
    "athlete": { "bib": 1043, "name": "T. Ncube", "school": "Filabusi High" },
    "round": 4,
    "attempt": 1,
    "result": "12.47",
    "wind": "+1.3",
    "standing": [{ "bib": 1043, "best": "12.47", "rank": 1 }, "..."],
    "flags": ["MR"]
}
```

---

## 10. Concurrency: running many events at once

This is the question _"How can the triple jump judge enter scores while a 100 m is being recorded?"_

### 10.1 Events are independent

Each heat or flight is a separate **unit** with its own state, its own assigned officials, its own channel and its own sequence counter. A triple jump flight and a 100 m heat share nothing except the database server. MySQL handles thousands of small writes per second; a whole athletics meet produces a few per second at peak. **Parallel events are not a load problem.**

### 10.2 One writer per unit and data type

The real risk is two people writing the **same** thing (two judges both entering attempt 3 for the same athlete). The rule:

- Each unit has **one lead device** per data type: the field event recorder for attempts, the starter for start signals, one device per timekeeper per lane for hand times, the photo-finish judge for photo times.
- Other assigned devices see the data live but cannot write it (they can raise a **query flag** to the lead).
- If the lead device fails, the referee reassigns the writer role to another device in one tap.

### 10.3 Database guarantees

- **Unique keys** on natural identity (e.g. `attempts(unit, athlete position, round, attempt, height, version)`) stop duplicates even if the app has a bug.
- **Optimistic locking** on unit state: a transition must quote the current `version`; a stale request gets `409 Conflict` and the device refreshes.
- Ranking recalculation for a unit runs under a short **Redis lock** (`Cache::lock("unit:{id}:rank")`) so two writes in the same instant cannot produce interleaved rankings.
- Writes are fast transactions (insert + recalc, then broadcast only after the transaction commits: broadcast events implement `ShouldDispatchAfterCommit`, or set `public $afterCommit = true`).

### 10.4 Offline-first devices

```
Judge taps "12.47" ──► IndexedDB outbox (uuid, payload, created_at)
                         │
                         ├── online? ──► POST ──► 200/201 ──► mark synced ✓
                         │                     └─ 409 ────► show conflict, refetch
                         └── offline ──► badge "3 unsent" ──► retry with backoff
```

- The judge's screen updates **immediately** from local data (optimistic UI), marked with a small "syncing" dot until the server confirms.
- Because every write is idempotent, retries are always safe.
- The outbox survives the browser being closed and the phone restarting.

### 10.5 Typical peak load (sanity check)

Two days, ~1,500 people, maybe 4 parallel field events + 1 track event. Peak writes: ~10–20 per second including gate scans. Peak WebSocket clients: a few hundred (displays, officials, spectators on guest Wi-Fi). One edge server with Octane, Redis and Reverb handles this with large headroom.

---

## 11. Multi-camera, recording and replay

### 11.1 Development cameras vs event cameras

|                 | Development and testing                                                     | Live events                                                                                          |
| --------------- | --------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------- |
| Cameras         | Your phone (later two or three phones to test multi-camera)                 | **Professional cameras**                                                                             |
| Path into ARENA | Phone → WHIP (browser `/camera` page) or SRT (Larix Broadcaster) → MediaMTX | Camera → SDI/HDMI → **hardware encoder** (or capture card in the production PC) → **SRT** → MediaMTX |
| Frame rate      | Whatever the phone gives (usually 30 fps live)                              | **50 fps** standard (1080p50), **100/120 fps** for the finish camera if the camera supports it       |

ARENA never talks to a camera directly. It only knows a **camera source** = name + position + stream URL + frame rate + clock offset. That is why the phone is a faithful stand-in: when the phone works over SRT, a professional camera through an SRT encoder works the same way, with no code changes.

**Why 50 fps:** Zimbabwe's mains frequency is 50 Hz. Cameras at 50 (or 100) fps avoid flicker from LED screens and floodlights, and match the LED screen output (§7.8.1). Set every camera, encoder and the production software to the same rate.

### 11.2 Camera positions (event set)

| #   | Position                                          | Camera type (suggested)                                                                | Purpose                               |
| --- | ------------------------------------------------- | -------------------------------------------------------------------------------------- | ------------------------------------- |
| C1  | Finish line, elevated, exactly square to the line | **High-frame-rate** camera (100/120 fps or more), fixed, manual focus/exposure/shutter | Photo finish (§12) and finish replays |
| C2  | Home straight, angled from the finish end         | Broadcast/camcorder with zoom, operated                                                | Sprint replays, live programme        |
| C3  | Start area / 200 m start                          | Fixed or operated                                                                      | False starts, relay starts            |
| C4  | Long/triple jump runway and pit                   | Fixed, tight on the take-off board                                                     | Board and landing replays             |
| C5  | Roaming (high jump, throws, crowd, podium)        | Operated, wireless (or a phone/gimbal)                                                 | Field highlights, ceremonies          |

During development, test each position's logic with your phone on a tripod (screen on, Do Not Disturb, Wi-Fi only, focus and exposure locked).

### 11.3 Ingest and encoders

- **Hardware encoders** (one per camera), e.g. Blackmagic Web Presenter / Streaming Encoder, Magewell Ultra Encode, Teradek, or similar: SDI/HDMI in, **SRT** out over **wired Ethernet** to MediaMTX. SRT is chosen because it recovers lost packets and carries timestamps.
- **Alternative:** cameras into capture cards (e.g. Blackmagic DeckLink) in the production PC; vMix/OBS then sends each camera on as SRT to MediaMTX and also records locally (belt and braces).
- **Long cable runs** across the arena: SDI runs about 100 m on good coax; beyond that use **SDI-over-fibre** converters or put the encoder next to the camera and run Ethernet/fibre back.
- MediaMTX **records every stream continuously** as short segments (e.g. 2-second fMP4 files) with exact start times. Bitrate 10–15 Mbps per 1080p50 camera; about 5–7 GB per camera per hour, so a 2-day meet with 5 cameras needs about **1 TB**: size the edge server disk to 2 TB+ (§5.3).

**Retention rules** (configurable per meet; a nightly queue job applies them and logs what it deleted):

| Footage                                      | Kept until                                                             |
| -------------------------------------------- | ---------------------------------------------------------------------- |
| Finish camera (C1) continuous recording      | End of the season (after Nationals), then archived off-site            |
| Every clip and photo-finish source/composite | End of the season; for ever if linked to a protest or a record         |
| Other cameras' continuous recordings         | 7 days after every unit that day is FINAL (all protest windows closed) |
| Anything linked to an open protest           | Never deleted automatically                                            |

The Meet Director's dashboard shows disk use and the space each camera needs per hour; a warning fires at 80% full, and the system never deletes footage from a day that still has a unit before FINAL.

**Camera clock sync.** Professional cameras can share **timecode** (and genlock on higher-end kit). ARENA does not rely on it: each source's offset to the server clock is measured with the **sync flash/clap** at the start of each session (§12.4) and stored on the camera source.

### 11.4 Live view and live broadcast

- Multi-view wall for the Replay Operator and Meet Director using **WHEP** (WebRTC), typically under one second of delay.
- The LED screen shows live pictures through the production layer (§7.8.1, mode B).
- **Live stream** (SHOULD for Provincial): the vMix/OBS programme feed, with ARENA graphics, goes out to YouTube/Facebook over the dedicated Starlink WAN (§6.1) at 1080p50, ~6–8 Mbps. Use the platform's backup ingest URL where available.
- **Minors on camera:** stream only with NASH and school consent (§14).

### 11.5 Replays

1. The Replay Operator presses **MARK** at a moment (or the system auto-marks: every track unit's start signal and finish window creates a clip automatically).
2. Laravel queues an FFmpeg job that cuts the clip from the recorded segments (`in_ms` → `out_ms`) **without re-encoding** where possible, so the clip is ready in a few seconds.
3. The operator previews, trims, and sends it to a display layout.

**Playback modes:**

| Mode                     | How                                                                                                                |
| ------------------------ | ------------------------------------------------------------------------------------------------------------------ |
| **Real speed (1×)**      | Plays at true speed with an on-screen race clock derived from the start signal, so viewers see actual elapsed time |
| Slow motion 0.5× / 0.25× | `playbackRate` on the client; smooth from 50 fps sources, true slow motion from the 100/120 fps finish camera      |
| Frame-by-frame           | Step buttons using `requestVideoFrameCallback`, showing the exact frame time                                       |
| Multi-angle              | Two cameras side by side, synced by their clock offsets                                                            |

- Real slow motion needs high-frame-rate source video. At events that comes from the high-frame-rate C1 (and any other camera set to 100/120 fps). In development, record 120/240 fps slow-mo on your phone and upload the file (the same flow as §12.3).
- If vMix is used, its built-in instant replay can serve the live programme, while ARENA keeps the **official** clips linked to each heat, with the race clock, for referees and the results record.
- Replays on the big screen get the sponsor bumper (§7.12) and the brand frame (§13).

---

## 12. Timing synchronisation and camera-based photo finish

### 12.1 One clock for everything

Every device (starter, timekeepers, cameras, displays) estimates its offset from the edge server clock:

1. Device sends `GET /api/v1/time` with its local time `t0`; server replies with `server_time`; device notes arrival `t1`.
2. Offset ≈ `server_time − (t0 + t1)/2`. Repeat ~10 times, keep the samples with the shortest round trip, and take their median.
3. Re-sync every minute and before each race.

On a good local network this gives agreement within a few milliseconds — far better than human reaction time, so it is not the limiting factor for hand times.

### 12.2 Start signal

- **v1:** starter taps START on their phone at the same moment as the gun/clapper; the time is recorded on the synced clock. Human delay (~0.1–0.2 s) is similar to normal hand timing practice.
- **v2 (SHOULD):** the starter phone listens through the microphone and detects the **sound of the gun** (sharp volume spike), recording the time automatically. Much more consistent than a tap.

### 12.3 "Photo finish lite" with a high-frame-rate camera

True photo-finish systems use **line-scan cameras** that photograph only the finish line thousands of times a second. An ordinary video camera can approximate this. At events this is the professional C1 camera; during development it is your phone in slow-motion mode.

1. C1 is fixed exactly in line with the finish line: manual focus, manual exposure, and a **fast shutter (1/1000 s or faster)** to avoid motion blur.
2. It records at its **highest frame rate** (100/120 fps or more on the event camera; 120/240 fps slow-mo on the phone in development), from just before the leaders arrive until the last finisher.
3. The clip reaches the server: from the continuous SRT recording if the encoder carries the full frame rate, or by copying the camera's own high-frame-rate file (card reader or upload page) if the encoder only carries 50 fps. On the phone, upload from the gallery through the ARENA camera page.
4. A queued FFmpeg job extracts frames and builds a **slit-scan composite**: it takes the single pixel column on the finish line from every frame and places them side by side. The result looks like a classic photo-finish image: horizontal axis is time, each athlete appears as they cross the line.
5. The Photo-Finish Judge opens the composite, drags a cursor to each athlete's torso, and the system reads the time:
   `time = start_signal + (frame_index / fps) + camera_clock_offset`.
6. **Frame-scrub view (second opinion).** When the composite is unclear (an arm or another runner hides a torso, or a dip is hard to read), the judge switches to the same C1 recording as ordinary video: step frame by frame (← / →, `requestVideoFrameCallback`), zoom, and a **draggable vertical finish-line overlay** that is saved with the photo finish (`finish_line_x`). Choosing a frame here writes the same `photo_finish_reads` row, marked `source = frame`, so the result record shows which view each read came from.
7. Places and times go to the Track Referee for sign-off.

**Why the footage lives on the server, not in a browser buffer.** A tempting shortcut is to keep only the last 30–60 seconds of live video in the judge's browser (`MediaRecorder` or a ring buffer) and store nothing. ARENA does not do this:

- The **protest window** (default 30 minutes, §7.4) and the Jury of Appeal need the footage long after the race; a browser buffer is lost on a refresh, crash or flat battery.
- WebRTC delivers what the encoder sends (usually 50 fps) and drops frames under load, and browser recording adds its own timestamps, so frame times read from it cannot be trusted. Photo finish must read the **recorded** 100/120 fps source.
- 400 m, 800 m and relay finishes last well beyond 60 seconds, and the slit-scan composite (step 4) needs the frames on the server.
- Disk is cheap next to a disputed result; §11.3 sets retention rules so storage stays bounded.

**Accuracy, stated honestly:**

| Source                                                             | Frame spacing | Realistic precision                                                |
| ------------------------------------------------------------------ | ------------- | ------------------------------------------------------------------ |
| Phone live stream 30 fps (development)                             | 33 ms         | Proves the workflow only                                           |
| Pro camera 50 fps                                                  | 20 ms         | Separates places in most finishes; not good enough for close times |
| Pro camera 100/120 fps                                             | 10 / 8.3 ms   | Good for places; times to about ±0.02–0.03 s                       |
| Phone slow-mo 240 fps (development)                                | 4.2 ms        | Good for testing the composite and reading tool                    |
| Global-shutter machine-vision camera, 200–500 fps (upgrade option) | 5–2 ms        | Best non-certified option; no rolling-shutter lean                 |
| Certified FAT (line-scan)                                          | ≪ 1 ms        | Required for official records under World Athletics rules          |

**Rolling shutter:** most phones and many video cameras scan the picture line by line, so fast runners can look slightly slanted. Mounting the camera so the finish line runs along the sensor's readout direction reduces this; a global-shutter camera removes it.

So camera photo-finish results should be labelled **"Unofficial photo timing"** unless NASH agrees in writing to accept them. For school competition, the safe approach is to run **hand timing and camera photo finish together**: hand times are the official record if NASH requires it; the photo finish settles **places** in close finishes and adds credibility.

### 12.4 Calibration and checks

- A **sync flash/clap** at the start of each session lets the system verify each camera's offset (the clap appears in the audio and on the starter's clock).
- A test run with a known stopwatch before each session; offsets logged.

### 12.5 Upgrade path to certified timing

The Timing module accepts **imports from commercial FAT systems** (for example FinishLynx `.lif` result files, a common text format). If IPA or a sponsor later buys a certified system, results flow straight into ARENA with no change to scoreboards, results or reports.

---

## 13. Brand and UI design system

### 13.1 Colours

| Token         | Hex         | Use                                                                    |
| ------------- | ----------- | ---------------------------------------------------------------------- |
| `brand-gold`  | **#fcb913** | Primary accent, active states, highlights, leader rows, buttons        |
| `brand-white` | **#ffffff** | Light surfaces, text on black                                          |
| `brand-black` | **#0a0a0a** | Primary dark surface (scoreboards, judge pads), text on gold and white |

**Contrast rules (checked against WCAG):**

| Combination                 | Contrast      | Use?                                                                                                                     |
| --------------------------- | ------------- | ------------------------------------------------------------------------------------------------------------------------ |
| #0a0a0a text on #fcb913     | ≈ 11 : 1      | ✅ Buttons, badges, headers                                                                                              |
| #fcb913 text on #0a0a0a     | ≈ 11 : 1      | ✅ Scoreboards, big numbers                                                                                              |
| #ffffff on #0a0a0a          | ≈ 19.8 : 1    | ✅ Body text on dark                                                                                                     |
| #0a0a0a on #ffffff          | ≈ 19.8 : 1    | ✅ Body text on light                                                                                                    |
| **#fcb913 text on #ffffff** | **≈ 1.7 : 1** | ❌ **Never.** Gold text on white is unreadable outdoors. On white backgrounds, gold is for fills, bars and borders only. |

Supporting neutrals (derived, not brand colours): `#1f1f1f` (raised dark surface), `#2e2e2e` (borders on dark), `#6b6b6b` (muted text), `#f4f4f4` (light surface).

**Status colours** are needed for officials (they must never rely on gold alone):

- Success / allowed: `#16a34a` · Error / denied / foul: `#dc2626` · Warning / provisional: gold `#fcb913` with a black label · Info: `#2563eb`.
- Gate ✓/✗ screens use full-screen green/red **plus** an icon and text, for colour-blind stewards.

### 13.2 Tailwind tokens

```css
/* resources/css/app.css (Tailwind v4) */
@import 'tailwindcss';

@theme {
    --color-gold: #fcb913;
    --color-white: #ffffff;
    --color-ink: #0a0a0a;
    --color-ink-800: #1f1f1f;
    --color-ink-700: #2e2e2e;
    --color-ink-500: #6b6b6b;
    --color-paper: #f4f4f4;
    --color-ok: #16a34a;
    --color-bad: #dc2626;
    --color-info: #2563eb;

    --font-display:
        'Barlow Condensed', 'Arial Narrow', sans-serif; /* scoreboards */
    --font-sans: 'Inter', system-ui, sans-serif; /* UI */
    --font-mono: 'JetBrains Mono', ui-monospace, monospace; /* times & marks */
}
```

Fonts are **self-hosted** (no Google Fonts call) so screens work offline.

### 13.3 Design rules by surface

| Surface                          | Theme                                                  | Rules                                                                                                                                                                                         |
| -------------------------------- | ------------------------------------------------------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Outdoor LED screen**           | Black `#0a0a0a` (pixels off), gold accents, white text | LED rules in §7.8.1: configurable canvas, text ≥ 1/20 of screen height, bold condensed type, ≤ 8 rows, no large white areas, 3% safe margins                                                  |
| **Scoreboards / overlays**       | Black `#0a0a0a`, gold accents, white text              | Huge condensed type; tabular (monospaced) numbers so times don't jump; leader row in gold with black text; readable from 50 m in sunlight. Overlays for vMix/OBS use a transparent background |
| **Judge, timekeeper, gate pads** | Dark by default (saves battery, less glare)            | Buttons ≥ 56 px tall; one primary action per screen; works with one thumb; confirm on anything destructive                                                                                    |
| **Admin / results office**       | Light (`#ffffff` / `#f4f4f4`) with black text          | Gold for primary buttons and focus rings only                                                                                                                                                 |
| **Public portal**                | Light, gold header bar with black text                 | Fast, minimal images, readable on cheap phones                                                                                                                                                |

### 13.4 Branding on screens

- Header lock-up: **IVINAR PARK SPORTS ARENA** in white on black, with a gold rule.
- Meet title beneath, e.g. _NASH Insiza District Athletics Championships 2027_.
- Sponsor badges sit in a fixed **sponsor zone** (bottom-right of result cards, under the clock) so sponsor visibility is consistent and measurable, and never covers results.

---

## 14. Security and data protection

- **Learners are minors.** Store only what is needed. ID numbers are encrypted at rest (Laravel `encrypted` cast). Photos are visible only to accreditation and gate staff. The public portal shows name, school and results only.
- Follow Zimbabwe's **Cyber and Data Protection Act** (2021): purpose limitation, consent from schools/parents for photos and streaming of minors, a named data controller at IPA, retention period (e.g. delete photos and ID numbers 12 months after the last meet).
- HTTPS everywhere, including on the LAN (local CA certificate installed on official devices, or a real certificate for `arena.ivinarpark.academy` with local DNS).
- Officials log in with personal accounts; devices are registered and revocable; short sessions on shared devices.
- Rate limits on login and public endpoints; guest Wi-Fi fully isolated from the operations network.
- Nightly encrypted backups off-site, plus **hourly MySQL dumps during the meet** to a second disk, plus the warm-standby replica.
- Full audit trail (§7.14). Results changes always need a reason.

---

## 15. Performance targets ("blazing fast")

| Measure                                            | Target (venue LAN)                      |
| -------------------------------------------------- | --------------------------------------- |
| Score entered → visible on scoreboard              | **< 500 ms** (p95)                      |
| Gate scan → ✓/✗ shown (offline verify)             | **< 300 ms**                            |
| API write latency                                  | < 100 ms p95                            |
| Public results page first load on a 3G-class phone | < 2 s; repeat loads < 0.5 s (PWA cache) |
| Replay clip ready after MARK                       | < 10 s                                  |
| Photo-finish composite ready after upload          | < 30 s                                  |
| Scoreboard animation                               | 60 fps on a mid-range mini PC           |

**How:**

- Octane (app stays in memory), Redis cache, eager loading, proper MySQL indexes, no N+1 queries (enforce `Model::preventLazyLoading()` in development).
- **Snapshots:** each unit's current ranking is kept as a ready-made JSON in Redis; screens never trigger heavy queries.
- Deltas over WebSockets instead of polling.
- Front end code-split per app (judge, gate, scoreboard, admin); the scoreboard bundle stays tiny.
- PWA caching of the app shell and fonts; immutable hashed assets.
- Load test with **k6** (HTTP and WebSockets) simulating peak load × 3 before the District meet.

---

## 16. Testing and quality

| Level               | Tooling                  | Focus                                                                                    |
| ------------------- | ------------------------ | ---------------------------------------------------------------------------------------- |
| Unit                | Pest                     | Ranking engines (every tie-break case), hand-timing rule, count-back, lane draws, points |
| Feature             | Pest                     | Entry rules, state machine, idempotency, conflicts (409), permissions per event          |
| Front-end           | Vitest                   | Outbox/sync logic, clock sync maths, QR signature verification                           |
| End-to-end          | Playwright               | Multi-device scenario: starter + 3 timekeepers + field judge + display, in parallel      |
| Load                | k6                       | Peak load × 3, WebSocket fan-out                                                         |
| **Field rehearsal** | Real phones at the venue | Full mock meet with IPA learners, at least 2 weeks before the District meet              |

**Golden data set:** results from a past real school meet (or a World Athletics example) entered through the system; outputs must match the official published rankings exactly.

---

## 17. Delivery plan

Today is 29 Nov 2026. The District meet is expected in February 2027 and the facility handover in the project charter is 29 Jan 2027. That leaves about **10 working weeks**, with the festive break inside them. The plan therefore protects what the District meet needs and moves video-heavy work later.

### Phase 1 — District meet (MUST) · build by mid-January 2027

| Week       | Deliverable                                                                                                                                                                     |
| ---------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 1 (30 Nov) | Repo, Docker stack, auth, roles, brand tokens, CI                                                                                                                               |
| 2          | Meet setup, venue, age groups, event catalogue, registry                                                                                                                        |
| 3          | **Multi-event foundation** (events with kinds, spaces, disciplines); meet programme; entries + Excel import, bibs, seeding, heats/lanes, start lists PDF                        |
| 4          | Field judge pad (horizontal + vertical) with offline outbox; ranking engines + tests                                                                                            |
| 5          | Starter + timekeeper pads, clock sync, hand-timing rule; referee sign-off; state machine                                                                                        |
| —          | _Festive break (~24 Dec – 5 Jan): limited work, testing only_                                                                                                                   |
| 6          | Scoreboards (track, field, rotator, points) with **configurable LED canvas**, Reverb channels, public portal                                                                    |
| 7          | Accreditation + signed QR tags, gate app, headcount, call room check-in, staff attendance                                                                                       |
| 8          | Announcer console, points/medals, qualifiers, reports, cloud mirror over Starlink; **venue network + Starlink multi-WAN install**; Screen Player PC wired to the **LED screen** |
| 9          | Load test, **full rehearsal at the venue on the real LED screen**, Starlink failover test, fixes                                                                                |
| 10         | Freeze; train officials and NASH technical team; go-live                                                                                                                        |

### Phase 2 — Provincial meet (SHOULD)

- Multi-camera ingest (developed and tested with your phone from Phase 1 onward, then switched to the professional cameras and encoders), recording, live multi-view, replay clips with real-speed and slow-motion playback.
- Camera photo-finish lite with composite and judge reading tool, on the high-frame-rate C1 camera.
- **Produced mode for the LED screen** (vMix/OBS with ARENA browser overlays) and **live stream** to YouTube/Facebook over the dedicated Starlink WAN.
- Sponsor module with placements, effects and impression reports (bring forward into Phase 1 if CBZ signs early — the badge itself is small).
- Gun-sound start detection; SMS/WhatsApp notices (now possible with on-site internet).
- **Venue bookings and hire** (§7.17): venue calendar, rate cards, quotes, deposits, contracts, hirer logins.
- **Ticketing** (§7.18): ticket types, box office sales, QR tickets on the existing gate app, then Paynow/EcoCash online sales.

> **Phone-first development:** camera work can start early without blocking Phase 1. Because every camera is just an SRT/WHIP source, the ingest, recording, replay and photo-finish code is built and tested against your phone, and only the source URLs and frame rates change when the professional cameras arrive. Plan **one full day with the real cameras and encoders** at the venue before the Provincial meet.

### Phase 3 — National meet and beyond (COULD)

- Expo light: exhibitor and community vendor registration and stand allocation (Booklet §8).
- **Football** (§7.19): teams, fixtures, match centre, standings, LED score bug.
- Reserved seating with seat maps for shows.
- Certified FAT import (FinishLynx `.lif`), combined events, NAPH (primary schools) meets.

### Team (suggested)

| Role                                    | Notes                                                         |
| --------------------------------------- | ------------------------------------------------------------- |
| Lead full-stack developer (Laravel/Vue) | Architecture, results engines, real-time                      |
| Front-end developer                     | Judge/gate/scoreboard apps, PWA, animations                   |
| Network/IT technician (IPA ITC dept.)   | Venue Wi-Fi, Starlink multi-WAN, server, devices              |
| Production operator (Phase 2)           | vMix/OBS, cameras, replays, LED screen programme, live stream |
| Athletics technical adviser             | A qualified official who validates rules and rehearses        |
| Tester / trainer                        | Rehearsal, manuals, training officials                        |

---

## 18. Risks and mitigations

| Risk                                           | Impact                              | Mitigation                                                                                                                                        |
| ---------------------------------------------- | ----------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------- |
| Venue Wi-Fi weak or overloaded                 | Judges and gates stall              | Offline-first devices; separate SSIDs; site survey and load test; wired displays                                                                  |
| Power cut                                      | Everything stops                    | UPS on server and switches; generator; phones on power banks                                                                                      |
| Server failure                                 | Meet stops                          | Warm-standby replica; hourly dumps; paper backup sheets for judges (printed start lists with attempt boxes)                                       |
| Officials unfamiliar with apps                 | Slow entry, errors                  | Simple one-thumb UI; training session; rehearsal; paper fallback                                                                                  |
| Camera photo-finish timing disputed            | Result protests                     | Clear "unofficial photo timing" label; hand timing in parallel; agree with NASH in writing beforehand                                             |
| All three Starlinks drop (heavy rain)          | Live stream and public mirror pause | Nothing on the field depends on them; stream encoder and Sync Agent buffer and resume; LED screen and results carry on locally                    |
| Single stream limited to one Starlink's upload | Stream drops or stutters            | Dedicated WAN for the stream; 6–8 Mbps target; adaptive bitrate in the encoder; consider bonding (e.g. Peplink SpeedFusion) for the National meet |
| LED screen input or production PC fails        | Blank big screen                    | Backup Screen Player PC on a second LED processor input; one-press input switch                                                                   |
| Professional cameras arrive late               | Untested camera chain at the meet   | All camera code tested with phones first; ingest is protocol-based; full camera day at the venue before the Provincial meet                       |
| Host-school bias claims                        | Reputation                          | Conflict-of-interest flags; full audit; referee sign-off; neutral officials for IPA events                                                        |
| Timeline too short                             | Features missing                    | Strict phase scope; video moved to Phase 2                                                                                                        |
| Minors' data and images                        | Legal and trust                     | Data minimisation; consent; streaming only where allowed                                                                                          |

---

## 19. Decisions needed from IPA / NASH

1. NASH age groups, events programme and points table for 2027.
2. Number of timekeepers per lane NASH will provide (affects the hand-timing rule).
3. Whether NASH will accept camera photo-finish for **places** (recommended) and/or **times**.
4. Track lane count to use for competition (charter says 10; CBZ letter says 8).
5. Whether spectators pay gate fees, and how (cash only for District?).
6. Sponsor status (CBZ) and which placements are offered.
7. Budget for venue network hardware, edge server, Screen Player PC, encoders, cabling and the production PC.
8. Hosting of the cloud mirror and the domain (e.g. `results.ivinarpark.academy`).
9. **LED screen specification:** pixel resolution (width × height), pixel pitch, LED processor/sending card model and its inputs (HDMI/DVI count). This sets the scoreboard canvas.
10. **Multi-WAN device model** (confirm it is a gateway/router, not only a switch) and whether bonding is wanted for the live stream.
11. **Professional camera models** and their maximum frame rate (decides photo-finish precision), plus encoder or capture-card choice.
12. Who will operate the production layer (vMix/OBS) and the live stream, and whether NASH and schools consent to streaming.
13. **Spaces list:** which parts of the venue can be hired (pitch, hall, VIP lounge, stage, parking), their capacities, and the hire rate card.
14. **Payments:** which provider (e.g. Paynow, EcoCash) for ticket and hire payments, and whether the public can buy tickets online.
15. **Seating:** general admission only, or reserved seats for some shows.
16. **Football formats** IPA expects to host (league, groups + knockout, cup) and the rules for standings.
17. Whether venue-hire clients get their own login to manage guests and passes.

---

## Appendix A — Glossary

| Term                  | Meaning                                                                                                     |
| --------------------- | ----------------------------------------------------------------------------------------------------------- |
| Event                 | Anything that happens at the venue (meet, tournament, hire, show), with a kind that switches on modules     |
| Kind                  | The type of event: `athletics_meet`, `football_tournament`, `venue_hire`, `ticketed_show`, `general`        |
| Discipline            | An athletics event in the catalogue, e.g. 100 m or triple jump                                              |
| Programme item        | A discipline run at a meet for one age group and gender, e.g. Girls U17 100 m                               |
| Space                 | A bookable part of the venue: track, pitch, hall, lounge, field event area, gate                            |
| Unit                  | A single heat (track) or flight (field)                                                                     |
| Count-back            | Tie-break for high jump/pole vault based on failures                                                        |
| FAT                   | Fully Automatic Timing — certified electronic timing started by the gun and read from a photo-finish camera |
| Slit-scan / line-scan | Building an image from one pixel column over time — the basis of a photo-finish image                       |
| WHIP / WHEP           | Standard ways to send (WHIP) and receive (WHEP) WebRTC video over HTTP                                      |
| SRT                   | A reliable low-latency video protocol, good over Wi-Fi                                                      |
| Idempotent            | Sending the same request twice has the same effect as sending it once                                       |
| Edge server           | The server physically at the venue                                                                          |

## Appendix B — First commands

```bash
laravel new arena --vue --phpunit        # Laravel 13 + Inertia + Vue starter kit (as built)
cd arena
composer require laravel/octane laravel/reverb laravel/horizon laravel/pulse \
  spatie/laravel-permission spatie/laravel-activitylog maatwebsite/excel \
  barryvdh/laravel-dompdf chillerlan/php-qrcode
php artisan octane:install --server=frankenphp
php artisan install:broadcasting         # Reverb + Echo
php artisan horizon:install
npm i dexie pinia gsap hls.js zxing-wasm vite-plugin-pwa
```
