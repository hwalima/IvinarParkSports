# 04 — Real-time, offline sync and concurrency

How many units run at once without conflict, how pads survive a dropped network, and how screens stay current with or without websockets.

## 1. Units are independent

Each heat or flight is a **unit** with its own state, officials, sequence counter (`units.seq`) and, later, its own channel. A triple jump flight and a 100 m heat share nothing but the database. A whole meet produces a few writes per second at peak; **parallel units are not a load problem**. The real risk is two people writing the **same** thing.

## 2. One writer per unit and data type

- Each unit has one **lead device** per data type: the recorder for attempts, the starter for start signals, one device per timekeeper per lane (or place) for hand times, the photo-finish judge for photo times.
- Other assigned devices see the data live but cannot write it; they can raise a **query flag** to the lead.
- If the lead device fails, the referee moves the writer role to another official or device by editing the assignment on the meet's **Officials** page (`/events/{id}/officials`).
- **Built.** `App\Services\Officials\Assignments` checks every new change in `/results/sync`, plus finish (track desk, field recorder) and the call room. The most specific assignment wins: unit, then programme item, then whole meet. With no assignment for a role, the role permission alone decides, as before. A change already stored is still answered `duplicate`, so idempotency is unchanged.
- Pads register as devices on open (`POST /devices/register` with their outbox uuid). A pad whose official is not the writer shows **Watch only** and locks its buttons; an assigned timekeeper's lane and watch are fixed on the pad.
- The query flag to the lead is not built yet.

## 3. How a write happens (server)

Every change to a unit goes through `App\Results\FieldResults`, `TrackResults` or `UnitLifecycle`, and each does the same thing:

1. Open a transaction.
2. `Unit::lockForUpdate()` — one write per unit at a time; other units are unaffected.
3. If the `uuid` already exists, return the stored result (idempotent; nothing changes).
4. Check the unit's state allows the change (e.g. no attempts once OFFICIAL; reopen first).
5. Insert the new row (or new version + `superseded_at` on the old one).
6. `seq++` once.
7. Commit. Only then send anything to screens: `Unit`'s `saved` hook fires `UnitUpdated`, which sends through `DB::afterCommit` and `rescue()`, so a slow or missing Reverb never fails or delays the write.

This row lock replaces the Redis lock and optimistic `version` column in Blueprint v1.3. It works the same on MySQL and on the cPanel host, and needs no Redis.

## 4. Pads work offline

```
Judge taps "12.47" ──► IndexedDB outbox (uuid, payload, created_at)
                          │
                          ├─ online ──► POST /results/sync (batch ≤ 200) ──► per-item answer
                          │                 ├─ ok / duplicate ──► mark sent ✓
                          │                 ├─ conflict ──► show it, refetch snapshot
                          │                 └─ rejected ──► show the reason, keep it for review
                          └─ offline ──► badge "3 unsent" ──► retry with backoff (2 s doubling to 30 s)
```

- Code: `resources/js/lib/judge/outbox.ts` (Dexie), endpoint `ResultsSyncController`.
- Each item gets its own answer, so one refused change never blocks the rest.
- The pad updates **immediately** from local data (optimistic UI), with a small "syncing" dot until confirmed.
- The outbox survives closing the browser and restarting the phone.
- Change types today: `attempt`, `heights` (field); start, recall, watch, athlete status (track). New pad types add a type here, not a new endpoint.

## 5. Keeping screens current: `seq`, stamps and pings

Every client asks with what it already has, and gets a few bytes back when nothing moved:

```
GET /judge/units/{unit}/snapshot?seq=47     →  {"changed": false, "seq": 47}
                                            →  {"changed": true, "snapshot": {...}}       (pads)
GET /live/units/{unit}/data?seq=47          →  {"unchanged": true}  or the public unit
GET /live/events/{event}/data?stamp=…       →  {"unchanged": true}  or the programme       (stamp = hash of the meet's units, seqs and state times)
GET /screen/{token}/state?stamp=…           →  {"unchanged": true, "now": …} or the view   (stamp adds the display's version and the minute)
```

The pads use `changed`; the public and screen endpoints use `unchanged`. Both send `Cache-Control: no-store`.

**With Reverb (venue server):** the server sends a small **ping** (`unit.updated` with `unit`, `event`, `seq`, `status`; `display.updated` with `version`), and the client fetches its endpoint above. A missed ping costs nothing: a 30 s safety poll keeps running while the socket is connected, and a reconnect fetches at once. Screens heal themselves after any blip. Full deltas are not sent; add them only if fetching after a ping proves too slow.

**Without Reverb (online copy, or Reverb down):** clients poll the same endpoints. Code: `resources/js/lib/live/useLive.ts`.

| Client                         | Poll interval                          |
| ------------------------------ | -------------------------------------- |
| Scoreboards, broadcast console | 2–5 s                                  |
| Public pages                   | 3–15 s (slower when the tab is hidden) |
| Officials' pads                | Only after a failed push or on refocus |

Rules:

- A page opens a socket **only when `VITE_REVERB_APP_KEY` is set** and the server's default broadcaster is Reverb with a key (`LiveFeed::reverb()`); otherwise it polls. No code path may require a socket.
- Show the mode honestly: **Instant updates (Reverb)** or **Screens refresh every few seconds**.
- Display clients keep the last known state locally, so a network blip never blanks a screen.

## 6. Channels (Reverb)

Built (listen with a leading dot, e.g. `.unit.updated`, because of `broadcastAs`):

| Channel                 | Type   | Listeners                   | Event             | Carries                             |
| ----------------------- | ------ | --------------------------- | ----------------- | ----------------------------------- |
| `unit.{id}`             | public | screens, `/live` unit pages | `unit.updated`    | unit, event, seq, status (ping)     |
| `meet.{eventId}.public` | public | screens, `/live` meet pages | `unit.updated`    | the same ping, for every unit       |
| `display.{token}`       | public | one screen                  | `display.updated` | version (layout or options changed) |

Planned:

| Channel                       | Type     | Listeners        | Carries                                    |
| ----------------------------- | -------- | ---------------- | ------------------------------------------ |
| `unit.{id}.officials`         | private  | judges, referees | queries, corrections in progress, protests |
| `event.{id}.announcements`    | public   | displays, portal | announcements                              |
| `event.{id}.control`          | private  | displays         | layout changes, replay commands            |
| `gate.{id}`                   | private  | gate phones      | deny-list updates                          |
| `presence.event.{id}.devices` | presence | Meet Director    | which devices are online                   |

**What the public sees:** live marks and times **are** public while a unit runs, always with the unit's status badge (IN PROGRESS, PROVISIONAL, OFFICIAL…). Results tables, medal tables and qualifiers use only FINAL/PUBLISHED units.

## 7. One clock for everything

Every pad estimates its offset from the server clock (`GET /time`, code in `resources/js/lib/judge/clock.ts`):

1. Send local time `t0`; server replies `server_time`; note arrival `t1`.
2. Offset ≈ `server_time − (t0 + t1) / 2`. Take about 10 samples, keep the ones with the shortest round trip, use their median.
3. Re-sync every minute and before each race.

On the venue LAN this agrees within a few milliseconds, far below human reaction time. The venue server also runs NTP (chrony) for cameras and other devices.

Every write carries the client's `entered_at` (synced clock); the server keeps its own `created_at`.

## 8. HTTP endpoints

Built:

```
GET  /time                                   clock probe (throttled)
POST /results/sync                           batch from any pad's outbox
GET  /judge/units/{unit}/snapshot?seq=       field unit state
GET  /track/units/{unit}/snapshot?seq=       track unit state
POST /judge|track/units/{unit}/finish        → PROVISIONAL (or reopen)
POST /results/units/{unit}/transition        sign, unsign, protest, resolve, finalise, publish

No sign-in (throttled):
GET  /screen/{token}                         a display's page (LED, TV, OBS)
GET  /screen/{token}/state?stamp=            what it shows now
GET  /live                                   public meets
GET  /live/time                              clock probe for public pages
GET  /live/events/{event}[/data?stamp=]      a meet's programme
GET  /live/units/{unit}[/data?seq=]          one heat or flight

Broadcast console (permission displays.control):
GET|POST /displays · PUT|DELETE /displays/{display} · PATCH /displays/{display}/switch · POST /displays/{display}/token
```

Planned: `/gates/{gate}/scans` (batch). The public endpoints are not server-cached yet; the "unchanged" answer keeps them cheap. Add a 1–2 s cache if the load test asks for it.
