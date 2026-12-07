# 09 — Venue spaces, hire and football

## 1. Spaces and bookings — MUST (foundation) ✅

- **Spaces:** every bookable part of the venue — track, field event areas, main pitch, hall, VIP lounge, stage, stands, parking, call room, gates — with a type (`SpaceType`), capacity and whether it can be hired.
- **Bookings:** an event books spaces for a time window plus setup and teardown minutes. Two **confirmed** bookings of the same space cannot overlap (setup and teardown included); **holds** overlapping anything show as warnings. Logic: `App\Services\Venue\BookingClashes`.
- ⬜ **Venue calendar:** month and week views of every booking across spaces, filterable by kind and space.

Acceptance (keep as feature tests):

- Confirmed 08:00–12:00 + confirmed 11:00–14:00 on the same space → second refused.
- Confirmed 08:00–12:00 with 30 min teardown + confirmed 12:15 start → refused.
- Hold overlapping a confirmed booking → saved with a warning.
- Cancelled bookings never clash.

## 2. Venue hire — SHOULD (Phase 2) ⬜

- Client details, **quote from a rate card** (per space, per hour / half day / day, plus extras such as PA, screen time, chairs, security), deposit and balance, contract PDF.
- Status: enquiry → quoted → confirmed → completed (or cancelled). Confirming the hire confirms its space holds; cancelling releases them.
- **Event Organiser login** (decision D7): a hirer sees only their own event — guest list, passes and the run-sheet. Passes are credentials checked by the normal gate app.

## 3. Football — COULD (Phase 3) ⬜

- **Teams and squads** linked to organisations (schools, clubs). Players are registered once (`players`); a learner who is also an athlete links to their athlete record. Age eligibility reuses the athletics age-group rules.
- **Formats:** league, groups then knockout, straight knockout. A fixture generator places games in pitch slots from the venue calendar.
- **Match centre:** one match-official device per fixture records goals, own goals, cards, substitutions and periods, with the match clock. Same rules as athletics: one writer, append-only `match_events`, offline outbox, `fixtures.seq` for screens.
- **Standings:** points, goal difference, then head-to-head or other tie-breaks as configured per competition (decision D9). Top scorers; discipline report (cards, suspensions).
- **LED screen:** score bug with timer, line-ups, goal and card animations, sponsor slots, on the same canvas as the scoreboards.
- **Tickets** through the ticketing module.
