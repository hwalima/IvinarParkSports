# 05 — Athletics module

Covers meet setup, registry, entries, heats and start lists, field and track results, the unit state machine, scoring and integrity. Status markers: ✅ built · 🟡 partly built · ⬜ not built.

**Source of truth for rules:** the classes in `app/Results/` and the cases in `tests/fixtures/`. Each class's doc comment states its rule; the TypeScript mirrors in `resources/js/lib/judge/` read the same fixtures. Change PHP, TS and fixture together. This file describes behaviour and acceptance; it does not restate the code.

## 1. Meet setup and scheduling — MUST 🟡

- ✅ Create an event of kind `athletics_meet` with level (District / Provincial / National), dates, sessions, venue, entry deadline.
- ✅ Venue with configurable lane count (8 or 10) and spaces: track, LJ/TJ runways, HJ fan, PV, SP, DT/HT, JT sectors, call room, gates.
- ✅ Age groups and genders per event with date-of-birth windows.
- ✅ Discipline catalogue: sprints, middle/long distance, hurdles, relays, steeplechase, LJ, TJ, HJ, PV, SP, DT, JT, HT (combined events later).
- ✅ Meet programme: disciplines per age group and gender, each in a session and a space.
- ⬜ **Timetable clash check**, warning (not blocking) on: an athlete entered in two programme items whose scheduled windows overlap; two items in the same space at overlapping times; an official assigned to two overlapping units.
- ⬜ Copy a meet as a template (District → Provincial → National): copies sessions, age groups, programme and round settings; not entries or results.

## 2. Registry — MUST ✅

- Schools grouped province → district → cluster → school, with logos and colours.
- Athletes: name, gender, DOB, school, optional photo, encrypted birth-certificate/ID number, `athlete_number` that follows them to Provincial and National.
- Excel import with duplicate check (same name + DOB + school).
- ⬜ Officials and volunteers with qualifications and their school link (needed for conflict-of-interest).

## 3. Entries — MUST 🟡

- ✅ Team managers enter their own school's athletes, online or by Excel template (preview before import).
- ✅ Rules enforced by `EntryRules`: age eligibility, entries per school per programme item, events per athlete, relay squad sizes.
- ✅ Entry deadline and lock; late entries flagged (`is_late`) and need Technical Delegate approval.
- ✅ Bibs: allocate, edit, print. Bib and accreditation can be the same tag later.
- ⬜ **Qualifier import:** Provincial entries created from District qualifiers (section 8), National from Provincial. Acceptance: running it twice creates no duplicates.

## 4. Heats, flights and start lists — MUST ✅

- Rounds: heats → semi-finals → final, qualification by place (Q) and time (q).
- Seeding by entry mark with **serpentine** distribution into heats; **lane draw** with the best-seeded athletes in the middle lanes. With 10 lanes, round settings choose which lanes are used.
- Field: flights and drawn competition order.
- Vertical jumps: starting height and increment (defaults HJ 1.20 m + 5 cm, PV 1.80 m + 10 cm), changeable per unit.
- Start lists as PDF and on screen.

## 5. Unit state machine — MUST ✅

Implemented in `App\Results\UnitLifecycle`. Every transition is logged with user, device and time.

```
SCHEDULED → CALL_ROOM_OPEN → CALL_ROOM_CLOSED → IN_PROGRESS
IN_PROGRESS ─finish→ PROVISIONAL ─sign→ OFFICIAL ─finalise (window closes)→ FINAL ─publish→ PUBLISHED
     │  ↑                 │  ↑            │
     │  └──── reopen ─────┘  └─ unsign ───┘
     └─photo→ AWAITING_PHOTO_FINISH ─finish→ PROVISIONAL
OFFICIAL ─protest→ UNDER_PROTEST ─resolve→ FINAL     (or reopen → IN_PROGRESS to correct)
```

- **PROVISIONAL:** results entered, referee has not signed.
- **OFFICIAL:** referee signed; protest window open (`protest_until`, default 30 min, configurable).
- **FINAL:** window closed with no open protest. Only FINAL/PUBLISHED results count for points, medals, records and qualifiers.
- **AWAITING_PHOTO_FINISH:** entered when the photo-finish judge opens the unit's finish or the referee calls for one. Screens show the line-up (lanes and names, no places or times) with an "Awaiting photo finish" badge, so the crowd knows why results are not up.
- Screens always show the state badge so no one mistakes a provisional result for a final one.
- ✅ **Automatic finalise:** `results:finalise` (scheduled every minute in `routes/console.php`) moves OFFICIAL units to FINAL when `protest_until` passes with no open protest. It runs on both targets (cron on cPanel runs `schedule:run` every minute).
- ✅ Call room states (SCHEDULED → CALL_ROOM_OPEN → CALL_ROOM_CLOSED) driven by the call room steward (section 9). The call room is optional: START or a first attempt still moves a SCHEDULED unit to IN_PROGRESS.

## 6. Field results — MUST ✅

**Horizontal jumps and throws (LJ, TJ, SP, DT, JT, HT)** — `HorizontalRanking`, `HorizontalOrder`

- Pad shows competition order, current athlete highlighted, next "on deck".
- Per attempt: mark (`12.47`), foul `X`, pass `–`, retired `r`; wind for LJ and TJ.
- Large number pad; a mark outside the sensible range for the discipline asks for confirmation (ranges in `FieldSettings`).
- Ranking: best mark; ties broken by second-best, then third-best, and so on; still level → shared place, next place skipped. Attempts but no valid mark = NM; no attempts = DNS.
- After the cut round (default 3), the best finalists (default 8; all tied for last place continue) go in **reverse order of ranking**. Rounds, cut and finalists are configurable for school level.

**Vertical jumps (HJ, PV)** — `VerticalRanking`, `VerticalOrder`

- Height grid; per height `O`, `X`, `–`; three consecutive failures (across heights, over passes) eliminate.
- Count-back: highest cleared; fewest failures at that height; fewest failures in total; still level → shared place, or a jump-off for first if the rules ask.

Every attempt goes to the outbox at once and on to scoreboards and the announcer.

## 7. Track results — MUST ✅

- **Starter pad:** big START (server-synced time), recall, false start (warning card or DQ per rule set), DNS.
- **Timekeeper pad:** each timekeeper has a lane (or place in non-laned races); large STOP; time recorded locally to the millisecond on the synced clock.
- **Hand-timing rule** (`HandTiming`, World Athletics rule 19): each watch rounded **up** to the next 0.1 s (12.31 → 12.4; 12.30 stays); three watches — two agree → that time, all differ → the middle; two watches that differ → the slower; one watch → that one. Watches per lane configurable 1–3.
- ⬜ Place judges record finishing order as a check against times; a mismatch is flagged to the referee.
- Photo-finish times and places (SHOULD, `08-media-and-photo-finish.md`) override hand times when present.
- ✅ Wind for 100 m, 200 m, 100/110 m hurdles, entered on the timing desk; "wind-assisted" shown above +2.0 m/s (exclusion from records comes with records, §8).
- Codes: DNS, DNF, DQ (with rule reference), warnings.
- Relays: squad, running order, changeover infringements.
- ⬜ Distance races: lap counter and bell, lapped-runner tracking (SHOULD).
- Chief Timekeeper confirms → Track Referee signs.

## 8. Records, scoring, medals and qualifiers — MUST ⬜

- **Records:** meet, district, provincial and national school records. A FINAL mark that beats one raises an **MR / DR / PR / NR** flag, which triggers a scoreboard effect and an announcement suggestion. Wind-assisted and camera-only times never set records.
- **Points table** configurable per event (default 8-7-6-5-4-3-2-1 for places 1–8; relays may score double). Shared places split the points for those places.
- Live school standings: boys, girls, overall, by age group. Medal table.
- **Qualifiers** for the next level: top N per programme item plus best losers if configured, exported straight into the next meet's entries.
- Acceptance: standings recomputed from FINAL results always equal the stored `team_scores`.

## 9. Call room — MUST ✅

- Steward opens the call room for a unit, checks each athlete in (bib, spikes), and closes it.
- Closing marks every athlete not checked in as **DNS**, after a confirm step listing them.
- Check-in counts as athlete attendance.

As built (`App\Results\CallRoom`, `/call-room`, permission `callroom.check-in`):

- Check-ins live in `call_room_checks` (one row per athlete, with a bib-problem flag and a note). Sending the same check twice changes nothing; each change takes the unit lock and moves `seq` once.
- Closing writes a new **DNS** performance version (`client_id` `call-room`) for everyone not checked in, for track and field alike. Withdrawn athletes and those already DNS are skipped.
- **Reopen for a latecomer** (CALL_ROOM_CLOSED → CALL_ROOM_OPEN) writes an OK version over each DNS the call room wrote, never over a DNS from the timing desk.
- Field flights leave DNS and withdrawn athletes out of the competition order (`absent` in the pad snapshot) but still rank them as DNS.
- The steward's pad polls every 5 s so two stewards on one unit stay in step.

## 10. Results output — MUST 🟡

- ✅ Results screens for the results office and referees.
- ⬜ Result sheets as PDF, "signed" by the referee in the app (name and time of signing).
- ⬜ Full results book, medal/points tables, qualifier lists (PDF and Excel).

## 11. Integrity, protests and audit — MUST 🟡

- ✅ **Audit log** of every write: user, device, IP, before/after, time. Not editable from the app.
- ✅ Corrections are new versions with a reason; the old version stays visible.
- ⬜ **Conflict of interest:** officials are linked to their school. An official entering or correcting a result for an athlete from their own school is **flagged** for the referee (configurable to block). Applies to IPA like any other school.
- ⬜ **Protests:** team manager files in the app (time-stamped against the window); referee decides; appeal to the Jury of Appeal; outcome recorded; results change only through the normal correction path.
- ✅ **Device control:** officials' devices register themselves; a lost device is revoked at once from `/devices` (signed out, its outbox refused from then on). One writer per unit through event assignments.

## 12. Testing

- **Unit:** every ranking, order and timing rule against its fixtures (built). Add a fixture case for every bug found.
- **Feature:** entry rules, state machine (every allowed and refused transition), idempotency (same uuid twice = one row), 409/conflict paths, permissions per role and, later, per assignment.
- **Golden data set:** results from a real past school meet entered through the system; outputs must match the published rankings exactly. Put it in `tests/fixtures/golden/` as soon as one is available.
- **End-to-end (later, Playwright):** starter + 3 timekeepers + field judge + display in parallel.
- **Field rehearsal:** full mock meet with IPA learners on real phones at the venue, at least 2 weeks before the District meet.
