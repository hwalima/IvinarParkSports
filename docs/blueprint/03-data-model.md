# 03 — Data model

Part A is **built** (the migrations are the source of truth; this is a map). Part B is **planned**, with the fixes already applied. When you build a planned table, move it to Part A in the same commit.

Conventions:

- Every table has `id` (BIGINT) and timestamps.
- Statuses, kinds and types are strings backed by an enum in `app/Enums/`.
- **Units of measure:** distances and heights in **millimetres** (integer), times in **milliseconds** (integer), wind in m/s (`decimal(3,1)`). Convert only for display (`App\Support\Marks`).
- Anything a pad can create offline has `uuid` (unique), `client_id` (the id the pad sent) and `device_id` (the registered device, when the pad sent a valid device uuid).
- **Append-only tables** (`attempts`, `hand_times`, `performances`, `start_signals`): never updated or deleted, except setting `superseded_at` / `recalled_at`. Corrections insert `version + 1` with `supersedes_id`. "Current" rows are `whereNull('superseded_at')`.
- **Never use a nullable column in a unique key**: MySQL allows any number of NULLs, so the key stops nothing. Use a non-null default (as `attempts.height` defaults to 0).
- Never edit an old migration; add a new one.

## Part A — Built

### Venue and events

```
venues          name, short_name, lane_count (default 8), timezone (Africa/Harare), address, notes
spaces          venue_id, type (SpaceType), name, capacity, is_bookable, sort, is_active
                UNIQUE (venue_id, name)
events          venue_id, kind (EventKind), name, organiser, expected_attendance,
                level (MeetLevel, athletics only), status (EventStatus), starts_on, ends_on,
                entry_deadline, notes, settings JSON, soft deletes
event_sessions  event_id, name, starts_at, ends_at
space_bookings  event_id, space_id, starts_at, ends_at, setup_minutes, teardown_minutes,
                status (BookingStatus: hold|confirmed|cancelled), notes
                INDEX (space_id, starts_at, ends_at)   -- clash check in BookingClashes
age_groups      event_id, code ("U17"), gender, dob_from, dob_to, sort
                UNIQUE (event_id, code, gender)
```

`EventStatus`: draft → confirmed → entries_open → entries_closed → live → completed (or cancelled).

### People and organisations

```
organisations   type (OrganisationType: province|district|cluster|school), name, short_name,
                code UNIQUE, parent_id, primary_colour, secondary_colour, logo_path, contacts,
                soft deletes
athletes        uuid UNIQUE, athlete_number UNIQUE (follows them District → National),
                first_name, last_name, gender, dob, organisation_id,
                id_number (encrypted cast), photo_path, soft deletes
users           name, email, phone, password, organisation_id (team managers: their school),
                is_active, last_login_at, two-factor columns
```

Roles and permissions: spatie tables. Audit: `activity_log` (spatie).

### Athletics competition

```
disciplines       code UNIQUE ("100m", "TJ"), name, type (DisciplineType), space_type,
                  wind_required, relay_legs, sort, is_active
programme_items   event_id, discipline_id, age_group_id, event_session_id, space_id,
                  scheduled_at, entry_limit_per_school
                  UNIQUE (event_id, discipline_id, age_group_id)
entries           programme_item_id, athlete_id (null for relays), organisation_id,
                  team_name, members JSON (relays), seed_mark, seed_value, status (EntryStatus),
                  is_late, created_by
                  UNIQUE (programme_item_id, athlete_id)
event_athletes    event_id, athlete_id, bib        UNIQUE (event_id, athlete_id), (event_id, bib)
rounds            programme_item_id, type (RoundType), sort, qualify_by_place, qualify_by_time,
                  settings JSON  -- mode (lanes|flights), lanes, max_per_unit,
                                 -- field rules (FieldSettings), track rules (TrackSettings)
units             round_id, number, scheduled_at, status (UnitStatus), settings JSON (bar heights),
                  seq, state_changed_at, signed_by, signed_at, protest_until, published_at
                  UNIQUE (round_id, number)
start_positions   unit_id, entry_id, lane, position     UNIQUE (unit_id, entry_id)
```

Rule settings live in `rounds.settings`, read through `FieldSettings::rules()` and `TrackSettings::rules()`, which apply defaults and limits. There is no `rule_sets` table; meet-wide defaults (points table, protest minutes) go in `events.settings` when needed.

`units.seq` goes up by one on every change to the unit, under the row lock. It drives polling, snapshots and (later) websocket gap detection.

### Results (append-only)

```
attempts        uuid UNIQUE, unit_id, start_position_id, round_no (0 for vertical),
                height (mm; 0 for horizontal), attempt_no, result (mark|X|-|O|r|void),
                mark_raw, mark_numeric (mm), wind, version, supersedes_id, superseded_at,
                entered_by, client_id, entered_at (ms precision)
                UNIQUE (unit_id, start_position_id, round_no, height, attempt_no, version)
start_signals   uuid UNIQUE, unit_id, server_time_ms, source (button|audio), recalled_at,
                entered_by, client_id
hand_times      uuid UNIQUE, unit_id, target (lane|place), target_no, watch_no,
                stop_at_ms, elapsed_ms, void, version, supersedes_id, superseded_at,
                entered_by, client_id
                UNIQUE (unit_id, target, target_no, watch_no, version)
performances    uuid UNIQUE, unit_id, start_position_id, status (ok|dns|dnf|dq|...),
                dq_rule, warned, time_ms (manual or photo time), version, supersedes_id,
                superseded_at, entered_by, client_id
                UNIQUE (unit_id, start_position_id, version)
call_room_checks unit_id, start_position_id, checked_in_at, checked_by, bib_ok, notes
                UNIQUE (unit_id, start_position_id); a row means "checked in",
                undoing the check-in deletes it (attendance, not a result)
```

### Displays

```
displays        name, token UNIQUE (40 chars, the secret in the screen's link), event_id (null = the meet on now),
                layout (DisplayLayout), unit_id (for the one-unit layout), width, height (canvas pixels),
                options JSON (night, transparent, rotate_seconds, rows ≤ 8, message, show_clock),
                version (goes up on every change; screens refetch), last_seen_at
```

Note on the version keys: two devices writing the same slot at the same version collide (good). The service must compute the next version **inside the unit lock**, or two corrections could both pick `version + 1`.

## Part B — Planned

### Devices, assignments, integrity (Phase 1)

**Built (Dec 2026):** `devices` and `event_assignments`.

```
devices            uuid UNIQUE (the pad's own id, as sent in client_id), user_id (last signed in),
                   type (judge|starter|timekeeper|desk|call_room|gate|display|announcer|camera),
                   name, user_agent, ip, last_seen_at, revoked_at, revoked_by, revoked_reason
event_assignments  event_id (always set), programme_item_id NULL, unit_id NULL
                     -- both null = whole meet; item only = every unit of it; unit = that unit
                   user_id, device_id NULL (pin to one device), role (AssignmentRole:
                   recorder|starter|timekeeper|chief_timekeeper|call_room_steward),
                   target_no + watch_no (timekeepers), is_writer, assigned_by
                   INDEX (event_id, role), (unit_id, role), (programme_item_id, role)
```

Explicit `programme_item_id` / `unit_id` columns replace the polymorphic pair: they cascade on delete and are portable SQL. A fixture column comes with football. There is no `token_hash`: the device id is bound to the session at registration, so revoking it ends that session (and the official's remember-me token) and every later request from it is refused, even if the phone's storage is cleared.

```
officials          user_id, organisation_id (their school, for conflict-of-interest), qualifications JSON
protests           unit_id, entry_id, filed_by, filed_at, reason, status (open|upheld|rejected|appealed),
                   decision, decided_by, decided_at, appeal_decision, appeal_decided_by
unit_transitions   unit_id, from_status, to_status, action, user_id, device_id, reason, at
```

`unit_transitions` gives a queryable history of the state machine. The activity log keeps recording it too; this table exists so result sheets and the integrity report can show the trail without parsing log JSON.

`device_id` now sits alongside `client_id` on `attempts`, `start_signals`, `hand_times` and `performances` (nullable; older rows have none).

### Scoring and records (Phase 1)

```
records         scope (meet|district|provincial|national), discipline_id, age_group_code, gender,
                mark_numeric, athlete_name, organisation_name, set_on, set_at_event_id
team_scores     event_id, organisation_id, age_group_id, gender, points, golds, silvers, bronzes
                -- a cache rebuilt from results, never edited by hand
```

### Access and tickets (Phase 1 access; Phase 2 tickets)

```
access_zones      event_id, number (1–9), name, categories JSON     -- the zone matrix; UNIQUE(event_id, number)
credentials       uuid UNIQUE, event_id, holder_type (athlete|user|guest), holder_id NULL,
                  name, organisation, role_title, category, zones JSON, valid_from, valid_to,
                  printed_at, print_count, revoked_at, revoked_by, revoked_reason, issued_by
                  -- no signature column: Ed25519 is deterministic, so the QR is signed when
                  -- printed or checked, and a key rotation needs no rewrite. Name, school and
                  -- role are copied on issue so a printed tag and its record always agree.
gates             venue_id, name, zone_from, zone_to, anti_passback
access_scans      uuid UNIQUE, credential_id, gate_id, device_id, direction (in|out),
                  decision (allow|deny), reason, scanned_at, synced_at          -- high volume
zone_presence     credential_id, zone, entered_at, exited_at                     -- headcount
staff_attendance  user_id, event_id, clock_in_at, clock_out_at, role, gate_id
ticket_types      event_id, name, price, quantity, sales_from, sales_to, zones JSON
ticket_orders     uuid UNIQUE, event_id, buyer_name, buyer_phone, channel (box_office|online),
                  total, payment_method, payment_ref, status, sold_by, shift_id
tickets           uuid UNIQUE, ticket_order_id, ticket_type_id, credential_id, status (valid|used|refunded|comp)
ticket_refunds    ticket_id, amount, reason, refunded_by, refunded_at
box_office_shifts user_id, event_id, opened_at, closed_at, float, cash_counted
```

### Displays, announcements, sponsors (Phase 1–2)

```
displays             (built, Part A) gains device_id once devices exist
announcements        event_id, priority (emergency|high|normal|sponsor), text, targets JSON,
                     scheduled_at, sent_at, sent_by
sponsors             organisation_id, assets JSON, category, exclusive
sponsor_placements   sponsor_id, placement, event_id, share, starts_at, ends_at
sponsor_impressions  placement_id, display_id, shown_at, duration_ms             -- high volume
```

`organisations.type` gains `sponsor` and `host` when sponsors are built (new enum cases).

### Media (Phase 2)

```
cameras              device_id, name, position (finish|home_straight|start|jumps|roaming),
                     stream_path, fps, clock_offset_ms
recordings           camera_id, segment_path, starts_at_ms, ends_at_ms, fps, retain_until
clips                unit_id, camera_id, in_ms, out_ms, path, status, created_by,
                     retain_until, legal_hold
photo_finishes       unit_id, camera_id, source_path, fps, composite_path, finish_line_x, status
photo_finish_reads   photo_finish_id, lane, frame_index, time_ms, place, source (composite|frame), read_by
```

### Venue hire and football (Phase 2–3)

```
hire_agreements   event_id, client_organisation_id, contact_user_id, quote JSON, total,
                  deposit_paid, balance_paid, status (enquiry|quoted|confirmed|completed|cancelled),
                  contract_path
rate_cards        space_id, unit (hour|half_day|day), price, extras JSON
teams             event_id, organisation_id, name, age_group_id, colours
players           uuid UNIQUE, first_name, last_name, gender, dob, organisation_id, athlete_id (nullable)
squad_members     team_id, player_id, shirt_number, position
fixtures          event_id, stage, group, home_team_id, away_team_id, space_id, kickoff_at,
                  status, home_score, away_score, seq
match_events      uuid UNIQUE, fixture_id, minute, type (goal|own_goal|yellow|red|sub|period),
                  team_id, player_id, related_player_id, entered_by, device_id,
                  version, supersedes_id, superseded_at
```

`players.athlete_id` links a learner who is both an athlete and a footballer, so a person is not registered twice. `fixtures.home_score/away_score` are a cache of `match_events`.

## High-volume tables

`access_scans` and `sponsor_impressions` can reach hundreds of thousands of rows per meet. Write them in batches (client batches + one insert per batch), index by time, and archive or partition by month if they grow.
