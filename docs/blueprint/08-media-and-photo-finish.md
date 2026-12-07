# 08 — Cameras, recording, replays and photo finish — SHOULD (Phase 2)

Venue server only: none of this runs on the online copy. Hardware (cameras, encoders, cabling, production PC) is in `ops/venue-setup.md`.

## 1. Every camera is just a stream

ARENA never talks to a camera. A **camera source** is: name + position + stream URL + frame rate + clock offset. That is why a phone is a faithful stand-in during development: if the phone works over SRT or WHIP, a professional camera through an SRT encoder works the same way, with no code change.

|                 | Development                                                               | Events                                                      |
| --------------- | ------------------------------------------------------------------------- | ----------------------------------------------------------- |
| Camera          | A phone (later 2–3 for multi-camera)                                      | Professional cameras                                        |
| Path into ARENA | Phone → WHIP (ARENA `/camera` page) or SRT (Larix Broadcaster) → MediaMTX | Camera → SDI/HDMI → hardware encoder → **SRT** → MediaMTX   |
| Frame rate      | ~30 fps live; 120/240 fps slow-mo files uploaded                          | **50 fps** (1080p50); **100/120 fps** for the finish camera |

**Why 50 fps:** Zimbabwe's mains is 50 Hz. Cameras at 50/100 fps avoid flicker from LED screens and floodlights and match the LED output.

MediaMTX (already in `docker-compose.yml`) takes SRT, RTMP and WHIP in; serves WHEP (WebRTC, sub-second) and HLS out; and **records every stream continuously** as short segments (e.g. 2 s fMP4) with exact start times. FFmpeg, run from queued jobs, cuts clips, extracts frames, builds the photo-finish composite and makes thumbnails.

## 2. Camera positions

| #   | Position                                                                                                  | Purpose                         |
| --- | --------------------------------------------------------------------------------------------------------- | ------------------------------- |
| C1  | Finish line, elevated, exactly square to the line; high frame rate; fixed manual focus, exposure, shutter | Photo finish and finish replays |
| C2  | Home straight, angled from the finish end                                                                 | Sprint replays, live programme  |
| C3  | Start area / 200 m start                                                                                  | False starts, relay starts      |
| C4  | LJ/TJ runway and pit, tight on the board                                                                  | Board and landing replays       |
| C5  | Roaming (HJ, throws, crowd, podium)                                                                       | Highlights, ceremonies          |

## 3. Storage and retention

About 5–7 GB per camera per hour at 10–15 Mbps; a 2-day meet with 5 cameras needs about **1 TB**. A nightly job applies the rules and logs what it deleted:

| Footage                                       | Kept until                                                       |
| --------------------------------------------- | ---------------------------------------------------------------- |
| C1 continuous recording                       | End of the season (after Nationals), then archived off-site      |
| Every clip, photo-finish source and composite | End of the season; **for ever** if linked to a protest or record |
| Other cameras' continuous recordings          | 7 days after every unit that day is FINAL                        |
| Anything linked to an open protest            | Never deleted automatically (`legal_hold`)                       |

The Meet Director's dashboard shows disk use and space per camera per hour. Warning at 80% full. Never delete footage from a day that still has a unit before FINAL.

## 4. Live view and broadcast

- Multi-view wall for the Replay Operator and Meet Director over **WHEP**, typically under 1 s delay.
- The LED screen shows live pictures through the production layer (vMix/OBS, "produced mode").
- **Live stream** (SHOULD for Provincial): the programme feed with ARENA graphics goes to YouTube/Facebook at 1080p50, ~6–8 Mbps, over the dedicated Starlink link. Use the platform's backup ingest URL.
- **Minors on camera:** stream only with NASH and school consent.

## 5. Replays

1. The Replay Operator presses **MARK** (and every track unit's start signal and finish window auto-creates a clip).
2. A queued FFmpeg job cuts `in_ms` → `out_ms` from the recorded segments **without re-encoding** where possible. Target: ready in under 10 s.
3. The operator previews, trims and sends it to a display.

| Mode                   | How                                                                         |
| ---------------------- | --------------------------------------------------------------------------- |
| Real speed (1×)        | True speed with a race clock derived from the start signal                  |
| Slow motion 0.5×/0.25× | `playbackRate`; smooth from 50 fps, true slow motion from 100/120 fps C1    |
| Frame-by-frame         | Step buttons with `requestVideoFrameCallback`, showing the exact frame time |
| Multi-angle            | Two cameras side by side, synced by their clock offsets                     |

If vMix is used, its instant replay can serve the live programme; ARENA keeps the **official** clips linked to each unit, with the race clock, for referees and the record. Replays on the big screen get the sponsor bumper and brand frame.

## 6. Camera clock sync

Each camera's offset to the server clock is measured with a **sync flash/clap** at the start of each session (visible in the picture, audible in the sound, logged on the starter's clock) and stored on the camera source. Timecode/genlock on professional kit is welcome but not relied on. A test run against a known stopwatch before each session; offsets logged.

## 7. Start signal

- **v1 (built):** the starter taps START at the gun; time recorded on the synced clock. Human delay (~0.1–0.2 s) is similar to hand-timing practice.
- **v2 (SHOULD):** the starter phone listens for the **gun sound** (sharp volume spike) and records the time automatically.

## 8. "Photo finish lite"

True photo-finish systems use line-scan cameras. A high-frame-rate video camera approximates one.

1. C1 is fixed exactly in line with the finish: manual focus, manual exposure, **shutter 1/1000 s or faster**.
2. It records at its highest frame rate from just before the leaders arrive until the last finisher.
3. The footage reaches the server from the continuous SRT recording if the encoder carries the full frame rate, or by copying the camera's own high-frame-rate file (card reader or upload page). In development: upload the phone's slow-mo file through the camera page.
4. A queued FFmpeg job builds a **slit-scan composite**: the single pixel column on the finish line from every frame, side by side. Horizontal axis = time; each athlete appears as they cross. Target: ready in under 30 s.
5. The Photo-Finish Judge drags a cursor to each athlete's torso; the system computes the elapsed time on the server clock:
   `time_ms = (source_start_ms + frame_index × 1000 / fps + camera_clock_offset_ms) − start_signal_ms`,
   where `source_start_ms` is when the first frame of the source was recorded.
6. **Frame-scrub view** for unclear cases (hidden torso, hard-to-read dip): the same C1 recording as video, frame by frame (← / →), zoom, and a **draggable vertical finish-line overlay** saved as `finish_line_x`. A read made here is stored with `source = frame`, so the record shows which view each read came from.
7. Places and times go to the Track Referee for sign-off. Opening a unit's finish moves it to AWAITING_PHOTO_FINISH; saving the reads moves it to PROVISIONAL.

**Why footage lives on the server, not in a browser buffer:** the protest window and the Jury of Appeal need it long after the race; a browser buffer is lost on refresh, crash or flat battery; WebRTC drops frames under load and browser recording adds its own timestamps, so its frame times cannot be trusted; 400 m, 800 m and relay finishes run well past 60 seconds; and disk is cheap next to a disputed result.

### Accuracy, stated honestly

| Source                                            | Frame spacing | Realistic precision                                       |
| ------------------------------------------------- | ------------- | --------------------------------------------------------- |
| Phone live stream, 30 fps (development)           | 33 ms         | Proves the workflow only                                  |
| Pro camera, 50 fps                                | 20 ms         | Separates most places; not good enough for close times    |
| Pro camera, 100/120 fps                           | 10 / 8.3 ms   | Good for places; times ±0.02–0.03 s                       |
| Phone slow-mo, 240 fps (development)              | 4.2 ms        | Good for testing the composite and reading tool           |
| Global-shutter machine-vision camera, 200–500 fps | 5–2 ms        | Best non-certified option; no rolling-shutter lean        |
| Certified FAT (line-scan)                         | ≪ 1 ms        | Required for official records under World Athletics rules |

**Rolling shutter:** most phones and many video cameras scan line by line, so fast runners lean slightly. Mount the camera so the finish line runs along the sensor's readout direction; a global-shutter camera removes it.

Label camera results **"Unofficial photo timing"** unless NASH agrees in writing. Safe approach for school competition: run hand timing and photo finish together; hand times are the official record if NASH requires it; the photo finish settles **places** in close finishes.

## 9. Upgrade path to certified timing

The Timing module will accept imports from commercial FAT systems (e.g. FinishLynx `.lif` result files). If IPA or a sponsor buys certified timing later, results flow into ARENA with no change to scoreboards, results or reports.
