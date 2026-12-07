# Try ARENA: the demo meet

One command builds a showcase meet for today. Every heat or flight in it is
left at a different stage of the results workflow, so you can open any
screen and see it working without setting up a meet by hand.

```bash
php artisan arena:demo            # build it (or reset it to the start)
php artisan arena:demo --wipe     # remove it and the demo accounts
```

The command prints a table of what it built and the demo sign-ins. Every
demo account shares one password. It is printed once and saved in
`storage/app/private/demo-accounts.txt`, which is not in git. To choose the
password yourself, add `--password=...`. Running the command again throws
away anything you changed and starts fresh with a new password.

It refuses to run on the live server unless you add `--force`. Everything
it makes is marked: the meet is called **DEMO · ARENA showcase meet**,
school codes start with `DEMO-`, and the emails end in `@demo.arena.test`.
`--wipe` removes exactly those, along with their audit-log entries.

## The demo sign-ins

| Sign in as                                   | Role              | What they see                                  |
| -------------------------------------------- | ----------------- | ---------------------------------------------- |
| `director@demo.arena.test`                   | Meet Director     | Everything, and the Publish button             |
| `starter@demo.arena.test`                    | Starter           | Track pads: START and RECALL                   |
| `timekeeper1@demo.arena.test` (also 2 and 3) | Timekeeper        | Track pads: a watch per lane                   |
| `referee@demo.arena.test`                    | Track Referee     | The timing desk and the results desk for track |
| `steward@demo.arena.test`                    | Call Room Steward | The call room: check athletes in               |
| `judge@demo.arena.test`                      | Field Judge       | The field judge pad                            |
| `field-referee@demo.arena.test`              | Field Referee     | The field pad and the results desk for field   |
| `jury@demo.arena.test`                       | Jury of Appeal    | Protests on the results desk                   |

Use a different browser, or a private window, for each person signed in at
the same time on one computer. Phones on the same Wi-Fi can open the PC's
address directly.

## What the demo builds

| Programme item       | Stage it is left at    | What to try                                      |
| -------------------- | ---------------------- | ------------------------------------------------ |
| Girls U17 100 metres | Scheduled              | Run a full race with the starter and timekeepers |
| Boys U17 100 metres  | In progress            | Lanes 6–8 still need times; the desk confirms    |
| Girls U17 200 metres | Provisional            | The Track Referee signs it                       |
| Boys U17 200 metres  | Official (window open) | Protest it, or close the window early            |
| Girls U17 400 metres | Under protest          | The jury decides it                              |
| Boys U17 400 metres  | Final                  | The director publishes it                        |
| Girls U17 800 metres | Published              | The finished result and its full record          |
| Girls U17 Long jump  | Scheduled              | Record attempts on the field judge pad           |
| Boys U17 Shot put    | In progress            | Two rounds done; finish round 3                  |
| Girls U17 Shot put   | Provisional            | The Field Referee signs it                       |

A few details are built in on purpose so you can see the rules at work:

- In the finished track heats every case of the hand-timing rule shows up:
  lanes where **all watches agree**, lanes where **two of three agree**,
  **lane 7**, where all three differ and the middle time counts, and **lane
  2**, which has only two watches that differ, so the slower one counts.
- **Lane 8 is DNS** (did not start).
- The Boys 200 m wind is **+2.4 m/s**, so it is marked wind-assisted.
- The Girls 400 m has a **DQ in lane 3**. That is what the protest is about.

## A 20-minute walkthrough for an audience

### 1. The call room (Girls 100 m)

1. Sign in as the steward and open **Call room**. Pick the **Girls 100 m**
   and press **Open the call room**.
2. Tap each runner to check them in, but leave one out. Tap the note icon on
   a checked-in runner to flag a bib problem.
3. Press **Close the call room**. The dialog lists who is missing; confirm,
   and they are marked DNS on the timing desk. **Reopen for a latecomer**
   takes the DNS back.

### 2. Run a race with three phones (Girls 100 m)

1. **Phone A:** sign in as the starter. Open **Track pads**, find the Girls
   100 m and press **Starter**.
2. **Phones B and C:** sign in as `timekeeper1` and `timekeeper2`. Open the
   same heat and press **Timekeeper**. Each picks a lane.
3. **Phone A:** press **START**. The race clock starts on every phone. To
   show a false start, press **RECALL**, then **START** again.
4. **Phones B and C:** press **STOP** as "the runner" crosses. Each watch
   is rounded _up_ to the next tenth.
5. **The PC:** sign in as the referee and open the heat's **Desk**. You see
   every lane's watches and the time that counts. Fill in any missing
   lanes, add the wind, and press **Confirm times**. The heat becomes
   _Provisional_.

### 3. Sign it off (results desk)

1. Still as the referee, open **Results desk**. The heat is under _Needs
   sign-off_. Open it and press **Sign**. It turns _Official_, and a
   30-minute protest window starts counting down.
2. Show the **Boys 200 m**, which is already Official: anyone can lodge a
   protest there with a note, or the referee can close the window early.
   When the window runs out, the result becomes _Final_ by itself.

### 4. A protest (Girls 400 m)

1. Sign in as the jury and open the **Girls 400 m**. It is _Under
   protest_, with the note that was lodged.
2. Press **Decide protest**, write the ruling and confirm. It turns _Final_.

### 5. Publish (Boys 400 m)

1. Sign in as the director and open the **Boys 400 m** (_Final_).
2. Press **Publish**. Then open the **Girls 800 m** to show a published
   result, with its full record of who did what and when.

### 6. Field events (Long jump and Shot put)

1. Sign in as the judge, open **Judge pad**, and pick the **Girls Long
   jump**. Tap a mark, a foul (X) or a pass for each athlete in turn. The
   standings re-rank as you go. It keeps working offline and catches up
   when the signal comes back.
2. The **Boys Shot put** has rounds 1 and 2 done. Finish round 3 and press
   **Finish flight**.
3. Sign in as the field referee and sign the **Girls Shot put** on the
   results desk.

### 7. Scoreboards and the public page

1. Sign in as the director and open **Broadcast console**. Press **Add a
   screen**, give it a name and a size, then open its link (the arrow
   button) in a second window. That window is the LED board.
2. Tap the layout buttons on the screen's card: **Follow the action** shows
   whichever heat is running, then the latest result, then what is next.
   **Latest results**, **Coming up**, **Announcement** and **Logo and
   clock** do what they say. The board changes within a second or two.
3. Open **Public live results** (`/live`) on a phone. That is what parents
   see: every heat's start list and results, updating as the judges enter
   them.
4. For instant updates (no polling), run `php artisan reverb:start` in a
   second terminal. The console then reads **Instant updates (Reverb)**.

When you are done, run `php artisan arena:demo` to put every heat back
where it started.
