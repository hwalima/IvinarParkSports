# 06 — Access, accreditation, gates and ticketing

One credential system for every kind of event. An athlete's accreditation, a fan's ticket and a hire guest's pass are all **signed QR credentials** checked by the same gate app.

## 1. Accreditation — MUST (week 7)

**Categories** (each has a colour band on the tag): Athlete, Team Official, Technical Official, Volunteer/Staff, Media, VIP/Sponsor, Vendor/Exhibitor, Spectator.

**Zones** and default access:

| Zone                          | Access                                                             |
| ----------------------------- | ------------------------------------------------------------------ |
| Z1 Field of play              | Athletes (their unit only, via the call room), Technical Officials |
| Z2 Call room / warm-up        | Athletes, Team Officials                                           |
| Z3 Officials / results office | Technical Officials, Staff                                         |
| Z4 Media / camera positions   | Media, Camera Operators                                            |
| Z5 VIP / hospitality          | VIP, Sponsors                                                      |
| Z6 Expo village               | All                                                                |
| Z7 Spectator stands           | All                                                                |

The matrix is configuration per event, not code.

## 2. Tags

- Printed PVC or paper cards on lanyards: photo, name, category colour, zones, QR code.
- The QR carries a **signed payload**, signed with an Ed25519 key on the server (PHP `sodium_crypto_sign_detached`):

    ```
    v1.<base64url(json)>.<base64url(signature)>
    json = {"c": "<credential uuid>", "e": <event_id>, "k": "athlete", "z": [1,2,7],
            "f": "2027-02-12", "t": "2027-02-13"}
    ```

    Keep the payload short (short keys, zone numbers) so the QR stays small and scans fast.

- Gate phones hold only the **public key**, so they verify offline and reject forgeries with no network. Verify in the browser with `@noble/ed25519`.
- Key rotation: the key id goes in the payload version (`v1`); gates accept the current and previous public key.
- Never put names, ID numbers or photos in the QR. The gate looks those up from its local cache by credential uuid.
- NFC wristbands COULD come later; `credentials` already allows any credential type.

## 3. Gate app — MUST

PWA on phones, dark theme, one thumb.

- Opens straight into scan mode. Result in **under 300 ms**: full-screen **green ✓ / red ✗** plus icon and text (for colour-blind stewards), the holder's photo for a visual check, and the reason for a refusal.
- Modes: entry, exit, zone check.
- **Anti-passback** (configurable per gate): a credential already inside cannot enter again without an exit.
- Offline: scans queue in IndexedDB and sync in batches (`POST /gates/{gate}/scans`), idempotent by scan uuid.
- Revoked credentials reach gates as a **deny-list** (pushed on `gate.{id}` or fetched with the next poll), and are also refused by any gate that is online.
- Before each session, each gate phone downloads the credential cache (uuid → name, category, photo thumbnail) for its event.

Acceptance:

- A forged or altered QR is refused offline.
- A revoked credential is refused within one poll interval of revocation at an online gate.
- The same scan synced twice creates one `access_scans` row.

## 4. Attendance and headcount — MUST

- Live count of people inside, per zone and overall, from `zone_presence`. Matters for safety and for the MOU's ablution ratio (1 unit per 50 people): warn when the count passes the configured capacity.
- Staff, volunteer and official clock-in/clock-out, exportable for paying cleaning and security staff.
- **Call room check-in** is athlete attendance (`05-athletics.md` §9).

## 5. Ticketing — SHOULD (Phase 2)

- **Ticket types per event:** General, VIP, Student, Early bird, etc., with price, quantity, sales window and the zones each opens.
- **Box office at the gate:** cash and mobile money, each sale with a numbered receipt (following the Events Booklet's financial controls). Each box-office user works in a **shift** with an opening float and a cash-up at close.
- **Online pre-sale** once a payment provider is agreed (Paynow: EcoCash, OneMoney, cards). Online payments need the internet, so they happen on the online copy; how those tickets reach the venue gates is part of decision D1.
- **Tickets are credentials:** each ticket is a signed QR, checked by the same gate app with anti-passback and headcount.
- **General admission first.** Reserved seating with seat maps is COULD.
- Refunds (with reason and who), complimentary tickets, and sales reports by type, channel and seller.

Acceptance: selling the last ticket of a type from two box offices at the same moment sells exactly one (lock the ticket type row while allocating).
