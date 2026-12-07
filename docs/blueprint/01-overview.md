# 01 — Overview

Technical blueprint for ARENA, the venue and event management system of **Ivinar Park Sports Arena**. Owner: Ivinar Park Academy (Trukumb Holdings). Blueprint v2.0, 7 December 2026, combining Blueprint v1.3 and the deployment notes, matched to the code as built.

## Priority words

| Word       | Means                                        |
| ---------- | -------------------------------------------- |
| **MUST**   | Needed for the District meet (February 2027) |
| **SHOULD** | Wanted for the Provincial meet               |
| **COULD**  | Wanted for the National meet or later        |

## 1. Purpose

IPA hosts the NASH Insiza **District** athletics competition (~1,500 attendees, 2 days), the **Provincial** (1,800–2,000, 2 days) and possibly the **National** (~3,000, 2–3 days) in February–March 2027. Afterwards the arena hosts football competitions, is hired out for meetings, church gatherings and functions, and runs ticketed shows. ARENA is one platform for all of these, with athletics as its first module.

### Two identities, kept apart

| Identity                     | Role                                                                                       |
| ---------------------------- | ------------------------------------------------------------------------------------------ |
| **Ivinar Park Sports Arena** | The venue and operator. Owns the system, scoreboards, gates and sponsors.                  |
| **Ivinar Park Academy**      | A competing school, treated exactly like every other school. No special access to results. |

This is a design rule. If IPA athletes win, IPA must be able to show that no IPA staff member could change a result without leaving a trace (`05-athletics.md` §Integrity).

### What the system must do

1. Run many athletics units **at the same time** (a triple jump flight, a 100 m heat, a high jump and the call room together).
2. Record results quickly and correctly, rank them by the rules, and show them on scoreboards, phones and the announcer within a second on the venue network.
3. Control gates, accreditation tags and attendance for athletes, officials, staff, vendors and spectators.
4. Take several camera feeds, record them, replay at real speed and in slow motion, and provide a camera-based photo finish (SHOULD).
5. Drive the outdoor LED screen with scoreboards, replays, announcements and sponsor content.
6. Run announcements (PA script, screens, phones).
7. Show sponsor branding in a controlled, measurable way and report impressions.
8. Use the arena's Starlink internet for streaming and public results, while working fully without it.
9. Be mobile-first and fast.
10. Serve other kinds of event with the same gates, screens, accreditation, sponsors and reports, without forking the code.

### Out of scope for v1

- Certified fully automatic timing (FAT) hardware; an import path is kept (`08-media-and-photo-finish.md`).
- Accommodation (NASH arranges its own, per the MOU).
- Full expo/vendor marketplace; a light version is Phase 3.
- Football, venue hire and ticketing for the District meet. Phase 1 only lays the shared foundation (done: events with kinds, spaces, bookings).

## 2. One platform, many kinds of event

The centre of the data model is an **Event**: anything that happens at the venue, with a start, an end, the spaces it uses and the people it lets in. Its **kind** (`App\Enums\EventKind`) switches on the modules it needs.

| Shared by every event                                         | Kind-specific                                                                         |
| ------------------------------------------------------------- | ------------------------------------------------------------------------------------- |
| Venue, spaces, bookings with clash detection                  | **Athletics meet:** age groups, disciplines, entries, heats/flights, results, records |
| Dates, sessions, schedule, status                             | **Football tournament:** teams, squads, fixtures, match events, tables                |
| Organisations, people, users, roles                           | **Venue hire:** client, quote, deposit, contract, setup and teardown                  |
| Accreditation, signed QR credentials, gates, zones, headcount | **Ticketed show:** ticket types, sales, QR tickets                                    |
| Displays, announcements, sponsors, public portal              | **General:** schedule, spaces, guests and passes only                                 |
| Reports, audit log                                            |                                                                                       |

| Kind                  | Example                               | Modules on                                                        |
| --------------------- | ------------------------------------- | ----------------------------------------------------------------- |
| `athletics_meet`      | NASH Insiza District Athletics 2027   | Athletics, accreditation, gates, screen, sponsors, public results |
| `football_tournament` | Inter-schools U15 cup                 | Football, accreditation, gates, screen, sponsors, tickets         |
| `venue_hire`          | Church conference in the hall, 2 days | Bookings, quote and contract, guests, gates                       |
| `ticketed_show`       | Saturday concert on the main field    | Ticketing, gates and headcount, screen, sponsors                  |
| `general`             | Board meeting in the VIP lounge       | Schedule and spaces only                                          |

Rules that follow:

- **Vocabulary.** _Event_ = the whole occasion. _Meet_ = everyday word for an athletics event. _Discipline_ = catalogue item (100 m, TJ). _Programme item_ = a discipline for one age group and gender at one meet. _Unit_ = one heat (track) or flight (field). _Fixture_ = a football game.
- **Gates do not care why you are there.** An athlete's accreditation, a fan's ticket and a hire guest's pass are all signed QR credentials checked by the same gate app.
- **Spaces are booked, never assumed.** Every event books its spaces for a time window, so a concert cannot land on the field during a meet.
- **Screens show what is on.** Display layouts are chosen by kind.
- **Settings, not forks.** Age groups, scoring tables and ticket types are configuration. New sports are new modules on the same core.

## 3. Guiding principles

| #   | Principle                                     | In practice                                                                                                                                                                |
| --- | --------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| P1  | **Venue-first, cloud-second**                 | On meet days the venue server is the system. Internet is for streaming, the public copy and payments. Starlink can drop in heavy rain, and February–March is rainy season. |
| P2  | **Offline-tolerant devices**                  | Officials' phones keep working through a Wi-Fi drop and sync when it returns. No result is lost because a tap failed.                                                      |
| P3  | **One writer per thing**                      | Each unit has one device allowed to write each kind of data at a time.                                                                                                     |
| P4  | **Append-only results**                       | Corrections are new versions pointing at the old one, with who, when and why.                                                                                              |
| P5  | **Push when possible, poll cheaply when not** | Reverb on the venue server; `?seq=` polling that answers "unchanged" in a few bytes elsewhere.                                                                             |
| P6  | **Rules in code, settings in data**           | Ranking rules are coded and tested; age groups, points tables, entry limits and lane counts are configuration.                                                             |
| P7  | **Honest about timing**                       | Camera timing is labelled "Unofficial photo timing" unless NASH accepts it in writing.                                                                                     |

## 4. Roles

Roles are `App\Enums\Role`; permissions are `App\Enums\Permission`. Event-scoped rights ("this judge, this unit") come later through `event_assignments` (`03-data-model.md`).

| Role                                       | Device                      | Does                                                          |
| ------------------------------------------ | --------------------------- | ------------------------------------------------------------- |
| Super Admin                                | Laptop                      | System settings, users, devices                               |
| Meet Director                              | Laptop / tablet             | Owns the meet; approves the schedule; final say on operations |
| Venue Manager                              | Laptop                      | Spaces, bookings, hire quotes and contracts, venue calendar   |
| Technical Delegate / Competition Secretary | Laptop                      | Entries, seeding, start lists, results office, publishing     |
| Track Referee / Field Referee              | Tablet                      | Confirm results, rule on DQs and false starts, sign units     |
| Field Judge (lead / recorder)              | Phone / tablet              | Enters attempts for **one assigned** field unit               |
| Starter / Starter's Assistant              | Phone                       | Start signal, false starts, lanes present                     |
| Timekeeper                                 | Phone                       | Hand times for an assigned lane or place                      |
| Photo-Finish Judge                         | Laptop                      | Reads the finish image, sets times and places                 |
| Call Room Steward                          | Tablet                      | Checks athletes in; bibs and spikes                           |
| Announcer                                  | Tablet / laptop             | Announcements, PA script, screen messages                     |
| Camera / Production / Replay Operator      | Camera, vMix/OBS PC, laptop | Camera positions, programme feed, replays                     |
| Gate Steward                               | Phone                       | Scans credentials at a gate                                   |
| Team Manager (school)                      | Phone                       | Enters own school's athletes, sees start lists, gets notices  |
| Jury of Appeal                             | Tablet                      | Rules on protests                                             |
| Sponsor                                    | Browser                     | Own impression reports only                                   |
| Public / Media                             | Phone                       | Live results, schedule, replays where allowed; no login       |
| Event Organiser (hirer) — planned          | Phone / laptop              | Sees and manages **their own** hired event, guests, passes    |
| Box Office — planned                       | Phone / tablet              | Sells and refunds tickets, cashes up                          |
| Match Official (football) — planned        | Phone / tablet              | Goals, cards, substitutions for one fixture                   |

The last three are not yet in `Role`; add them with the modules that need them.
