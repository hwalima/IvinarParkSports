# Status

Update this file at the end of every working session: move finished items to **Done**, keep **Next** to about five items, and log anything left open.

**Phase:** 1 — District meet (MUST). **Plan week:** 2 of 10 (week of 7 Dec 2026), with roadmap weeks 1–6 built. See `ops/roadmap.md`.
**Last checked against code:** commit `d6b912e` plus the call room (7 Dec 2026).
**Online copy:** runs `e9b2659` (call room), deployed 7 Dec 2026. The server has no `~/.my.cnf` yet, so the pre-deploy database backup could not run.

## Done

- Repo, Docker services (MySQL 8.4, Redis 7, Mailpit, MediaMTX), pre-push hook, Pint, PHPStan, Vite+ lint/format and front-end tests.
- Auth (Fortify, two-factor), users admin, roles and permissions as enums, activity log.
- Venue and **spaces**; multi-event foundation: `events` with `kind`, sessions, age groups, `space_bookings` with clash detection (`BookingClashes`).
- Discipline catalogue, regions and school registry; athlete registry with Excel import and duplicate check.
- Meet programme (`programme_items`), entries with entry rules, Excel entry import with preview and template, relays, late-entry flag, bibs (allocate, edit, print).
- Heats and flights (`HeatBuilder`), lane draws, start lists (PDF).
- Field judge pad (horizontal and vertical) with offline outbox (Dexie) and `/results/sync`; ranking and competition order (`HorizontalRanking`, `VerticalRanking`, `HorizontalOrder`, `VerticalOrder`) with fixtures.
- Track pads (starter, timekeepers, Chief Timekeeper's desk), clock sync, hand-timing rule (`HandTiming`), wind with the wind-assisted flag, track results.
- Unit lifecycle (`UnitLifecycle`): finish, photo, sign, unsign, protest, resolve, finalise, publish, reopen; referee sign-off screen; `results:finalise` runs every minute and closes protest windows.
- **Call room** (`/call-room`): open, check in (bib problem, note), close with a confirm listing the absent, who are marked DNS; reopen for a latecomer takes the DNS back. Field flights skip absent athletes in the order. Demo sign-in `steward@demo.arena.test`.
- **Demo meet:** `php artisan arena:demo` builds a meet with every unit at a different stage, plus demo sign-ins (`docs/DEMO.md`); `--wipe` removes it.
- **Live updates:** Reverb + Echo installed. `UnitUpdated` and `DisplayUpdated` broadcast after commit; with no Reverb key every page polls instead (`blueprint/04-realtime-and-sync.md` §5–6).
- **Displays:** `displays` table, `/screen/{token}` LED/TV/OBS page with configurable canvas, six layouts, night mode, transparent background, at most 8 rows with rotating pages.
- **Broadcast console** (`/displays`): add, edit, switch and remove screens, live previews, new link (token).
- **Public portal** (`/live`): meets, programme with filters, heat and flight pages with start lists, live marks, race clock and status badges. No sign-in.
- Online copy deployed at `sports.ivinarpark.academy` (first setup 5 Dec 2026).

## Next

1. `devices` and `event_assignments` (one writer per unit, device revocation).
2. Accreditation and signed QR tags, then the gate app (week 7).
3. Protests table, so a protest stores who, when, why and the decision.
4. A venue-server build with a real Reverb key, tested on the meet-day machine.
5. Announcer "first call to the call room" from the schedule (`07-displays-and-sponsors.md` §3, week 8).

## Known gaps against the blueprint

- No `devices` table yet; pads send a free-text `client_id`. Needed before device revocation (`05-athletics.md` §11) and gate devices.
- No `event_assignments` yet; access is by role only, not "this judge, this unit".
- The call room has no gate link yet: check-in does not record a Z1/Z2 scan (`06-access-and-ticketing.md`), and the official list of who may enter Z1 comes later with accreditation.
- Conflict-of-interest flags (official linked to a school) not built.
- No protests table yet; the lifecycle has the `protest` and `resolve` actions but stores no protest record.
- Team points, medals, records and qualifier export not built, so the medal/points display layout does not exist yet.
- Displays have no `device_id` and no sponsor zone yet; announcements are only the display's own message, not the announcer console.
- The public portal has no school pages, schedule-only view or PWA caching yet.

## Open questions

- How data moves between the online copy and the venue server (see `blueprint/10-decisions.md`, D1). Needed before entries open.
