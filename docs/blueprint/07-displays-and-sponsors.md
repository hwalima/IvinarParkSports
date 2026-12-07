# 07 — Displays, LED screen, announcements, sponsors, public portal and brand

## 1. Scoreboards and displays — MUST ✅ (week 6)

- Display clients are **browser pages in kiosk mode** (Chrome on a mini PC, Android TV box or laptop over HDMI) at `/screen/{token}`. No sign-in: the 40-character token in the link is the secret, and the console can issue a new one.
- Each display is registered in the **Broadcast console** (`/displays`, permission `displays.control`) with a name, a meet (or "the meet on now"), a canvas size and a **layout**, changed remotely. The console shows a live preview of every screen and whether updates are instant (Reverb) or polled.
- Code: `App\Models\Display`, `App\Enums\DisplayLayout`, `App\Live\LiveFeed`, `resources/js/pages/screen/Show.vue`, `resources/js/components/screen/`.

Built layouts (`DisplayLayout`):

| Layout (value)              | Shows                                                                           |
| --------------------------- | ------------------------------------------------------------------------------- |
| Follow the action (`auto`)  | Whatever is running now; between units, the latest result, then what is next    |
| One heat or flight (`unit`) | A chosen unit: start list → running race clock or live field standings → result |
| Latest results (`results`)  | Recent official results, rotating pages                                         |
| Coming up (`schedule`)      | Next programme items with their times                                           |
| Announcement (`message`)    | The console's own message in big letters                                        |
| Logo and clock (`idle`)     | The ARENA logo and the time of day                                              |

The race clock runs from the start signal and only for 30 minutes after it (`PublicUnit::CLOCK_MINUTES`), so an old heat never shows a huge time.

Planned layouts:

| Layout               | Shows                                       |
| -------------------- | ------------------------------------------- |
| Medal / points table | By school, by district (needs team scores)  |
| Replay               | Replay clips (Phase 2)                      |
| Sponsor              | Sponsor full-screen slot                    |
| Football score bug   | Score, match clock, line-ups (Phase 3)      |
| Show loop            | Line-up and sponsor loop for ticketed shows |

Announcements from the announcer console (§3) will override every layout; today the Announcement layout is set by hand.

- The same pages work as **OBS/vMix browser sources** with a transparent background option.
- The display keeps the last known state locally, so a network blip never blanks a screen.
- Live updates: Reverb where available, polling with `?seq=` otherwise (`04-realtime-and-sync.md`).

## 2. The outdoor LED screen — MUST

LED screens behave differently from TVs; the layouts are designed for that. Hardware and signal chain are in `ops/venue-setup.md`.

**Configurable canvas.** LED screens often have non-standard pixel sizes (1536 × 768, 960 × 480, 1280 × 640), set by cabinet count and pixel pitch. The display renders to a canvas whose width and height in pixels are set per display in the Broadcast console, and scales every layout to it. A layout designed once fits whatever screen is installed.

**Design rules** (outdoor pitch is typically P6–P10, so far fewer pixels than a TV of the same size):

- Text at least **1/20 of screen height**; names and times much larger.
- **Bold, condensed** typeface (Barlow Condensed); no thin weights, no small icons.
- **Pure black background `#0a0a0a`**: on LED, black is "pixels off" — best contrast in sun, less power. No large white areas; they glare and run hot.
- At most **8 result rows**; rotate pages rather than shrink text.
- **3% safe margin** on every edge.
- **Night mode** layout option with less white (the LED processor handles brightness).
- **Tabular numbers** so times don't jump.

## 3. Announcements — MUST (week 8)

- **Announcer console:**
    - Scripts generated from the schedule and results: _"First call, Girls Under 17, 100 metres, heats, to the call room"_; _"Results of the Boys Under 20 Long Jump…"_.
    - Templates with variables; quick buttons for common calls.
    - Priorities: **Emergency / Lost child** (overrides every screen), High, Normal, Sponsor.
- Outputs: screens (overlay or full screen), the public portal, team managers' phones (web push), optional text-to-speech through the PA (browser TTS for testing; an offline voice such as Piper COULD come later).
- Scheduled calls, e.g. first call generated 30 minutes before each unit.
- Log of everything announced, for the post-event report.

## 4. Sponsors, badges and effects — SHOULD (MUST if CBZ signs)

Makes "Results brought to you by [sponsor]" real and measurable.

- **Sponsor** records with assets: logo variants for dark and light backgrounds, colours, short taglines.
- **Placements** (named slots):

| Placement           | Example                                                    |
| ------------------- | ---------------------------------------------------------- |
| Results badge       | "Results brought to you by [sponsor]" on every result card |
| Timing clock        | "Official timing: [sponsor]" under the running clock       |
| Event title sponsor | "[Sponsor] Girls U17 100 m Final"                          |
| Record moment       | Sponsor sting with a new-record animation                  |
| Full-screen slot    | Rotating sponsor screen between units                      |
| Replay bumper       | 2-second bumper before each replay                         |
| Guest Wi-Fi splash  | Sponsor message on the captive portal                      |

- **Rules:** which sponsor owns which placement, rotation share, frequency caps, category exclusivity (e.g. one bank), and the Events Booklet's content rules (no alcohol, tobacco, gambling or adult content).
- **Effects library** (GSAP): result card slide-in, leader change, record burst, medal reveal, podium sequence. Brand colours only; a "sober mode" switches them off.
- **Proof of delivery:** every time a sponsor element is shown, the display logs an impression (placement, duration, display, time), sent in batches. The sponsor report (PDF) shows what was shown, where, how often and for how long.
- Sponsor badges sit in a fixed **sponsor zone** (bottom-right of result cards, under the clock) and never cover results.

## 5. Public portal — MUST 🟡 (week 6)

- ✅ `/live`: the meets (not drafts or cancelled ones); each meet's programme with Live / Results / Coming up filters; each heat or flight with start list, live marks or times, race clock and status badge. Any phone, **no login**. Code: `App\Http\Controllers\Live\PortalController`, `App\Live\PublicUnit`, `resources/js/pages/live/`.
- ⬜ Medal/points tables, records, school pages, replays where allowed.
- School pages: a school's athletes, results and qualifiers.
- Served from the venue server on guest Wi-Fi **and** from the online copy for people elsewhere.
- Fast on cheap phones: minimal images, small bundle, cached snapshots (1–2 s server cache), PWA caching for repeat loads.
- Shows name, school and results only — never photos, DOB or ID numbers.

## 6. Reports — MUST

- Start lists, result sheets, results book, medal/points tables, qualifier lists (PDF/Excel).
- Gate and attendance reports; headcount over time.
- Sponsor impression reports.
- Post-event report pack matching the Events Booklet's Annexure E.

## 7. Brand and UI

### Colours

| Token   | Hex       | Use                                                         |
| ------- | --------- | ----------------------------------------------------------- |
| `gold`  | `#fcb913` | Primary accent, active states, leader rows, primary buttons |
| `white` | `#ffffff` | Light surfaces, text on black                               |
| `ink`   | `#0a0a0a` | Dark surfaces (scoreboards, pads), text on gold and white   |

Neutrals: `ink-800 #1f1f1f` (raised dark), `ink-700 #2e2e2e` (borders on dark), `ink-500 #6b6b6b` (muted text), `paper #f4f4f4` (light surface). Status: ok `#16a34a`, bad `#dc2626`, info `#2563eb`, warning/provisional = gold with a black label. Officials never rely on colour alone.

Contrast:

| Combination                 | Ratio         | Use?                                                              |
| --------------------------- | ------------- | ----------------------------------------------------------------- |
| ink on gold / gold on ink   | ≈ 11 : 1      | ✅ buttons, badges, scoreboards, big numbers                      |
| white on ink / ink on white | ≈ 19.8 : 1    | ✅ body text                                                      |
| **gold text on white**      | **≈ 1.7 : 1** | ❌ **Never.** On white, gold is for fills, bars and borders only. |

Tokens are defined in `resources/css/app.css` (`@theme`): use `bg-gold`, `text-ink`, `border-ink-700`, `bg-paper`, etc. Fonts are **self-hosted** (no Google Fonts call): Barlow Condensed for scoreboards, Inter for UI, JetBrains Mono for times and marks.

### Rules by surface

| Surface                      | Theme                                  | Rules                                                                                                                                 |
| ---------------------------- | -------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------- |
| Outdoor LED screen           | Black, gold accents, white text        | Section 2                                                                                                                             |
| Scoreboards / overlays       | Black, gold accents, white text        | Huge condensed type; tabular numbers; leader row gold with black text; readable from 50 m in sun; transparent background for overlays |
| Judge, timekeeper, gate pads | Dark by default                        | Buttons ≥ 56 px tall; one primary action per screen; one thumb; confirm anything destructive                                          |
| Admin / results office       | Light (`white` / `paper`), black text  | Gold for primary buttons and focus rings only                                                                                         |
| Public portal                | Light, gold header bar with black text | Fast, minimal images, readable on cheap phones                                                                                        |

### Branding on screens

- Header lock-up: **IVINAR PARK SPORTS ARENA** in white on black with a gold rule.
- Event title beneath, e.g. _NASH Insiza District Athletics Championships 2027_.
