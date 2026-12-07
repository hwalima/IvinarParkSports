# Venue setup: server, network, internet, LED screen and cameras

For the IPA ITC team, the production operator and the developer. Not needed for writing application code.

## 1. Venue server

| Item    | Minimum           | Recommended                                              |
| ------- | ----------------- | -------------------------------------------------------- |
| CPU     | 6-core modern x86 | 8+ cores (FFmpeg benefits)                               |
| RAM     | 16 GB             | 32 GB                                                    |
| Storage | 1 TB NVMe         | 2 TB NVMe (video) + external backup disk                 |
| GPU     | —                 | Intel iGPU with Quick Sync for hardware video encoding   |
| Power   | UPS (≥ 30 min)    | UPS + generator feed                                     |
| Spare   | —                 | Second identical box with a MySQL replica (warm standby) |

Runs: Caddy/FrankenPHP, Laravel (Octane), MySQL 8.4, Redis 7, Reverb, queue workers, MediaMTX + FFmpeg, chrony (NTP) — all from the repo's Docker Compose setup.

- Remote support during the meet through an **outbound** tunnel (Tailscale or Cloudflare Tunnel), never open ports.
- Backups during a meet: hourly MySQL dumps to the second disk, plus the replica; nightly encrypted off-site copy when the internet is up.
- Loading meet data and pushing results to the online copy: see decision D1 in `blueprint/10-decisions.md`.

## 2. Network

The 6-hectare site needs planned outdoor Wi-Fi.

| SSID / VLAN              | Users                                            | Security                                                                           | Notes                                                       |
| ------------------------ | ------------------------------------------------ | ---------------------------------------------------------------------------------- | ----------------------------------------------------------- |
| `ARENA-OPS`              | Officials, judges, timekeepers, gates, announcer | WPA2/3-Enterprise or WPA2-PSK, hidden, MAC allow-list                              | Priority QoS                                                |
| `ARENA-CAM` (VLAN)       | Camera encoders, production PC                   | **Wired** (Ethernet or fibre); 5 GHz Wi-Fi only for dev phones and roaming cameras | Video never shares airtime with spectators                  |
| `ARENA-DISPLAY` (VLAN)   | Screen Player PC, LED processor, TVs             | **Wired only**                                                                     | The LED screen never depends on Wi-Fi                       |
| `ARENA-BROADCAST` (VLAN) | Streaming encoder / production PC uplink         | Wired                                                                              | Routed to its own Starlink                                  |
| `IvinarPark-Guest`       | Spectators, vendors                              | Captive portal                                                                     | Sponsor splash; rate-limited; isolated from all other VLANs |

- **Hardware:** managed PoE switch plus 4–6 outdoor access points (e.g. UniFi or Omada outdoor) on poles at the track bends, finish line, field event areas and gate.
- **Backhaul:** fibre or a point-to-point wireless link between the finish-line tower and the server room.
- **Time:** the server runs NTP (chrony) so every device and camera shares one clock.
- **HTTPS on the LAN:** local DNS for `arena.ivinarpark.academy` pointing at the server, with a real certificate (DNS challenge) or a local CA installed on official devices.

## 3. Internet: 3 × Starlink Standard with multi-WAN

**Check the device type.** Combining connections (failover, load balancing, policy routing) is done by a **router/gateway**, not a switch. Make sure the box with three WAN ports is a gateway (e.g. UniFi Cloud Gateway, Omada multi-WAN router, Peplink Balance, MikroTik); the managed switch sits behind it carrying the VLANs.

**Multi-WAN does not add uploads together.** Load balancing spreads _separate connections_ across links. One live stream uses one Starlink's upload, typically 5–20+ Mbps, varying through the day: enough for one 1080p stream at 6–8 Mbps with care. Only **bonding** (e.g. Peplink SpeedFusion, needing a paid hub or second Peplink) combines links for one stream.

| WAN        | Primary traffic                                                                     | Fails over to                              |
| ---------- | ----------------------------------------------------------------------------------- | ------------------------------------------ |
| Starlink 1 | **Live stream** only (`ARENA-BROADCAST`)                                            | Starlink 2                                 |
| Starlink 2 | Results push to the online copy, payments, notifications, remote support, officials | Starlink 1 / 3                             |
| Starlink 3 | **Guest Wi-Fi**, rate-limited per user (2–3 Mbps)                                   | Starlink 2 (guest capped hard on failover) |

- The stream gets its own link so spectators' phones cannot starve it.
- The results push and the stream encoder both **buffer and retry**, so a short outage loses nothing.
- Mount the dishes with a clear view of the sky, apart from each other and away from the LED structure; check obstructions in the Starlink app. Heavy rain can cut all three at once, which is why scoring never depends on them.
- Starlink uses CGNAT: nothing outside can connect in. Everything is outbound.

## 4. Outdoor LED screen

An LED screen is driven by an **LED processor / sending card** (Novastar, Colorlight, Linsn…) with HDMI or DVI inputs.

| Mode                     | Chain                                                                                                                | When                                  |
| ------------------------ | -------------------------------------------------------------------------------------------------------------------- | ------------------------------------- |
| **A. Direct** (MUST)     | **Screen Player PC** (mini PC, Chrome kiosk, ARENA display page) → HDMI → LED processor                              | District meet: simple, no operator    |
| **B. Produced** (SHOULD) | Cameras + replays + ARENA graphics → **vMix/OBS** (and/or ATEM) → HDMI → LED processor; same feed to the live stream | Provincial/National, with an operator |

- In mode B, ARENA's scoreboard and lower-third pages are **browser inputs** in vMix/OBS with transparent backgrounds.
- Keep a mode-A Screen Player PC wired to a **second input** as backup: if the production PC fails, switch inputs and results keep showing.
- Output **50 Hz** (1080p50 or the screen's native rate) to match mains and cameras: no flicker on camera shots of the screen.
- Brightness: the processor's light sensor or schedule; ARENA only provides a night-mode layout.
- Layout rules for LED: `blueprint/07-displays-and-sponsors.md` §2.

## 5. Cameras and production

- **Encoders:** one hardware encoder per camera (Blackmagic Web Presenter / Streaming Encoder, Magewell Ultra Encode, Teradek or similar): SDI/HDMI in, **SRT** out over **wired Ethernet** to the server. SRT recovers lost packets and carries timestamps.
- **Alternative:** cameras into capture cards (e.g. DeckLink) in the production PC; vMix/OBS forwards each as SRT to MediaMTX and also records locally.
- **Long runs:** SDI goes about 100 m on good coax; beyond that use SDI-over-fibre, or put the encoder at the camera and run Ethernet/fibre back.
- **Finish camera (C1):** highest frame rate available (100/120 fps or more), fixed, manual focus/exposure, shutter 1/1000 s or faster, exactly square to the line.
- **Phones in development:** tripod, screen on, Do Not Disturb, Wi-Fi only, focus and exposure locked.
- Set every camera, encoder and the production software to **50 fps** (finish camera 100/120).
- Plan **one full day with the real cameras and encoders** at the venue before the Provincial meet.

## 6. Test days

- **Network load test** at the venue before the District meet: phones, displays, the LED screen and the stream together.
- **Starlink failover test:** pull each dish in turn; confirm scoring, gates and the LED screen carry on, and the stream and results push resume.
- **Full rehearsal on the real LED screen** (week 9).

## 7. Hardware decisions needed

| #   | Question                                                                                                            |
| --- | ------------------------------------------------------------------------------------------------------------------- |
| H1  | LED screen spec: pixel resolution, pixel pitch, LED processor model and its inputs. Sets the scoreboard canvas.     |
| H2  | Multi-WAN device model (confirm it is a gateway) and whether bonding is wanted for the stream.                      |
| H3  | Professional camera models and maximum frame rate (decides photo-finish precision); encoder or capture-card choice. |
| H4  | Budget for network hardware, venue server, Screen Player PC, encoders, cabling, production PC.                      |
| H5  | Who operates vMix/OBS and the stream; whether NASH and schools consent to streaming.                                |
