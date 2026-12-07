# Status

Update this file at the end of every working session: move finished items to **Done**, keep **Next** to about five items, and log anything left open.

**Phase:** 1 — District meet (MUST). **Plan week:** 2 of 10 (week of 7 Dec 2026), with roadmap weeks 1–6 built. See `ops/roadmap.md`.
**Last checked against code:** commit `b31b948` plus accreditation and signed QR tags (7 Dec 2026).
**Online copy:** runs `b31b948` (devices and officials assignments, on top of the call room and the closed-heat pad fixes), deployed 7 Dec 2026. The server has no `~/.my.cnf` yet, so the pre-deploy database backup could not run.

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
- **Devices** (`/devices`, Meet Director): pads register themselves; rename, revoke with a reason (signs it out, ends remember-me, refuses its outbox), allow again, remove if it wrote nothing. Result rows carry `device_id`.
- **Officials / event assignments** (`/events/{id}/officials`, Meet Director, Technical Delegate, referees; linked from each meet card): one writer per heat or flight for recorder, starter, timekeeper (lane/place + watch), Chief Timekeeper and call-room steward; scope whole meet, item or unit; optional device pin; watch-only officials. Enforced on sync, finish and the call room; pads show **Watch only**.
- **Accreditation and signed QR tags** (`/events/{id}/accreditation`, Meet Director and Venue Manager; linked from each meet card): editable zone matrix (`access_zones`, Z1–Z7 by default), tags issued one by one (athlete, staff account, guest) or in bulk (entered athletes incl. relay runners; staff by role), edit, revoke with a reason, make live again, delete if never printed. Print sheet: four A6 tags per A4 page with category colour band, photo, zones and an Ed25519-signed QR holding no names (`CredentialSigner`, key from `php artisan arena:credential-key`). Packages added: `paragonie/sodium_compat` (the dev PC's PHP has no sodium extension) and `qrcode`.
- Online copy deployed at `sports.ivinarpark.academy` (first setup 5 Dec 2026).

## Next

1. Gate app (week 7): offline scan with the public key, deny-list, anti-passback, `access_scans`; then headcount and staff attendance.
2. Protests table, so a protest stores who, when, why and the decision.
3. A venue-server build with a real Reverb key, tested on the meet-day machine.
4. Announcer "first call to the call room" from the schedule (`07-displays-and-sponsors.md` §3, week 8).

## Known gaps against the blueprint

- Assignments: no "query flag" from a watching device to the lead (`04-realtime-and-sync.md` §2), and no presence list of which devices are online beyond "last seen". Changes queued on a device before it was revoked stay refused on it; the referee re-enters them if needed.
- The call room has no gate link yet: check-in does not record a Z1/Z2 scan (`06-access-and-ticketing.md`).
- Accreditation: no signing key is set on either server yet (tags sign with the `APP_KEY` fallback, key id `v0`); set `ARENA_CREDENTIAL_KEY` on both before printing for the meet. Tags are not yet issued for spectators in bulk (that is ticketing), and there is no Excel import for media or guest lists.
- Conflict-of-interest flags (official linked to a school) not built.
- No protests table yet; the lifecycle has the `protest` and `resolve` actions but stores no protest record.
- Team points, medals, records and qualifier export not built, so the medal/points display layout does not exist yet.
- Displays have no `device_id` and no sponsor zone yet; announcements are only the display's own message, not the announcer console.
- The public portal has no school pages, schedule-only view or PWA caching yet.

- `deploy/build-production.sh` runs `npm ci` and `npm run build` in the working folder, not in its export: uncommitted front-end edits would ship under the wrong commit, and stopping it mid-way empties `node_modules`. It should refuse to run on a dirty tree.

## Open questions

- How data moves between the online copy and the venue server (see `blueprint/10-decisions.md`, D1). Needed before entries open.
