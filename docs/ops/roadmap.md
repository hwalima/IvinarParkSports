# Roadmap, team and risks

Facility handover in the project charter: 29 January 2027. District meet: February 2027. About 10 working weeks from 30 November 2026, with the festive break inside them. The plan protects what the District meet needs and moves video work later. Progress is tracked in `docs/STATUS.md`.

## Phase 1 — District meet (MUST), built by mid-January 2027

| Week       | Deliverable                                                                                                                                                                  | State             |
| ---------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------- |
| 1 (30 Nov) | Repo, Docker services, auth, roles, brand tokens, checks                                                                                                                     | ✅                |
| 2 (7 Dec)  | Multi-event foundation (event kinds, spaces, bookings), venue, age groups, disciplines, registry                                                                             | ✅                |
| 3 (14 Dec) | Programme, entries + Excel import, bibs, seeding, heats/lanes, start lists PDF                                                                                               | ✅                |
| 4          | Field judge pad (horizontal + vertical) with offline outbox; ranking engines + tests                                                                                         | ✅                |
| 5          | Starter + timekeeper pads, clock sync, hand-timing rule, referee sign-off, state machine                                                                                     | ✅                |
| —          | _Festive break (~24 Dec – 5 Jan): limited work, testing only_                                                                                                                |                   |
| 6          | Scoreboards with configurable LED canvas, polling + Reverb, public portal, call room                                                                                         | 🟡 call room left |
| 7          | Devices + assignments, accreditation + signed QR tags, gate app, headcount, staff attendance                                                                                 | ⬜                |
| 8          | Announcer console, points/medals/records, qualifiers, reports, results push to the online copy; **venue network + Starlink install**; Screen Player PC on the **LED screen** | ⬜                |
| 9          | Load test, **full rehearsal at the venue on the real LED screen**, failover test, fixes                                                                                      | ⬜                |
| 10         | Freeze; train officials and the NASH technical team; go-live                                                                                                                 | ⬜                |

Weeks 2–5 finished ahead of plan (by 5 Dec), and week 6 apart from the call room by 7 Dec. Use the gained time on the Phase 1 gaps listed in `STATUS.md` (devices, assignments, conflict-of-interest, protests) before starting Phase 2.

## Phase 2 — Provincial meet (SHOULD)

- Camera ingest (built and tested with phones first), recording, live multi-view, replays at real speed and slow motion.
- Photo-finish lite with composite and reading tool on the high-frame-rate C1.
- **Produced mode** for the LED screen and the **live stream** over the dedicated Starlink.
- Sponsor module with placements, effects and impression reports (bring forward if CBZ signs early; the badge alone is small).
- Gun-sound start detection; SMS/WhatsApp notices to team managers.
- **Venue bookings and hire:** calendar, rate cards, quotes, deposits, contracts, hirer logins.
- **Ticketing:** ticket types, box office, QR tickets on the gate app, then online sales.

## Phase 3 — National meet and beyond (COULD)

- Expo light: exhibitor and vendor registration, stand allocation.
- **Football:** teams, fixtures, match centre, standings, LED score bug.
- Reserved seating for shows.
- FinishLynx `.lif` import, combined events, NAPH (primary schools) meets.

## Team

| Role                                    | Notes                                                      |
| --------------------------------------- | ---------------------------------------------------------- |
| Lead full-stack developer (Laravel/Vue) | Architecture, results engines, real-time                   |
| Front-end developer                     | Judge, gate and scoreboard apps, PWA, animations           |
| Network/IT technician (IPA ITC)         | Venue Wi-Fi, Starlink multi-WAN, server, devices           |
| Production operator (Phase 2)           | vMix/OBS, cameras, replays, LED programme, live stream     |
| Athletics technical adviser             | A qualified official who validates the rules and rehearses |
| Tester / trainer                        | Rehearsal, manuals, training officials                     |

## Risks

| Risk                                      | Impact                                   | Mitigation                                                                                       |
| ----------------------------------------- | ---------------------------------------- | ------------------------------------------------------------------------------------------------ |
| Venue Wi-Fi weak or overloaded            | Judges and gates stall                   | Offline-first pads; separate SSIDs; site survey and load test; wired displays                    |
| Power cut                                 | Everything stops                         | UPS on server and switches; generator; power banks for phones                                    |
| Server failure                            | Meet stops                               | Warm-standby replica; hourly dumps; paper backup sheets (printed start lists with attempt boxes) |
| Officials unfamiliar with apps            | Slow entry, errors                       | One-thumb UI; training; rehearsal; paper fallback                                                |
| Online copy and venue server out of step  | Wrong entries or bibs on the day         | Decision D1: one master at a time, a timed hand-over, a check report after loading               |
| Shared host slow or down                  | Public results away from the venue pause | Venue keeps working; results push retries; public portal on guest Wi-Fi still live               |
| Camera photo-finish timing disputed       | Protests                                 | "Unofficial photo timing" label; hand timing in parallel; agree with NASH in writing beforehand  |
| All three Starlinks drop (heavy rain)     | Stream and online results pause          | Nothing on the field depends on them; encoder and results push buffer and resume                 |
| One stream limited to one Starlink upload | Stream stutters                          | Dedicated WAN; 6–8 Mbps target; adaptive bitrate; consider bonding for National                  |
| LED input or production PC fails          | Blank big screen                         | Backup Screen Player PC on a second input; one-press switch                                      |
| Professional cameras arrive late          | Untested camera chain                    | All camera code tested with phones first; full camera day before Provincial                      |
| Host-school bias claims                   | Reputation                               | Conflict-of-interest flags; full audit; referee sign-off; neutral officials for IPA units        |
| Timeline too short                        | Features missing                         | Strict phase scope; video in Phase 2                                                             |
| Minors' data and images                   | Legal and trust                          | Data minimisation; consent; streaming only where allowed                                         |
| Public repo leaks something               | Security                                 | No secrets, hosts or commercial terms in the repo; secrets only in server `.env`                 |
