# Responsive-Web-Design-and-Development
A website based on a SDG theme

Cheat Sheets for HTML tags and CSS properties:
https://claude.ai/artifact/5rFAvRW2U7YhXz8fdGRAeN

---

## **Completed**

### Database

* **`sql/cpu_carpool_full_presentation.sql`**
  * One file: creates `cpu_carpool`, all 14 tables and the test data (password `test1234`)
  * Dates are based on the import day, so there is always past / this week / next week data
  * Demo data for Daniel (TP000020): past weeks, this week and next week rides with passengers
  * `booking.status` includes `Cancelled`
  * `badge.type` column (Rides, CO2, Passengers, FullRide, FullWeek, Challenges, Challenge)
  * `badge.iconPath` is only the file name (images in `assets/badge/`)
  * `user.travelDuration` (minutes from station to APU)
  * UNIQUE (challengeID, userID) on `challenger`, UNIQUE (userID, badgeID) on `user_badge`
  * 13 badges, 3 challenges (past / current / upcoming)
* **`sql/add_unique_keys.sql`, `sql/add_travel_duration.sql`**
  * Run once to update an old database without re-importing

---

### Driver – Shared Layout (header, footer, menu)

#### HTML
* **Includes** (`includes/head.php`, `header.php`, `footer.php`)
  * Logo + "CPU." text
  * Tabs: Dashboard, My Rides, Requests, Challenges & Badges
  * Leaderboard icon (trophy) → `sharedPages/leaderboard.php`
  * Notification icon (bell) with number badge → `sharedPages/notifications.php`
  * Profile picture (from `assets/userPfp/`) or initial + profile menu
  * ☰ mobile menu, light / dark theme switch
  * Footer

#### CSS
* **`style/driver.css`**
  * `.pageContainer`: 720px column, centred
  * `.contentContainer`: dashed card
  * `.boxContainer` / `.boxToLeft` / `.boxToRight`: row card, left + right sides
  * Progress bars, chips, buttons, empty-state text
  * Light / dark mode through the theme variables
  * Phone layout (600px and below)

#### PHP
* **Access control**
  * `auth.php`: not logged in or role ≠ Driver → login page
  * `$sharedRoles` for shared pages: wrong role → own dashboard, logged out → login
  * Suspended users are logged out on their next click
* **Verification**
  * Pending / Rejected drivers see "Awaiting admin verification" (or the reason) and cannot add rides or accept passengers
* **Notification badge**
  * Bell number = notifications newer than the user's own `lastSeenNoti_<userID>` cookie
* **Notifications**
  * `includes/notification.php`: `addNotification()` used by every role
* **Page setup**
  * `$requiredRole`, `$pageTitle`, `$activePage` (active tab), `$extraCss`
* **Database**
  * `dbconn.php` connects to `cpu_carpool`

---

### Driver – Dashboard

#### HTML
* **Page title**
  * "Dashboard"
* **Statistics**
  * 3 rings: Rides, CO2 saved, Badges
  * Big number in the middle, label + "x more for <next badge>" / "x of y collected" under it
  * Note: "The ring fills up as you get closer to your next badge."
* **Next ride**
  * Label–value rows: date (Fri, 18 Dec 2026), time (08:30 AM), direction, station, seats x / y
  * Direction icons (Font Awesome): train → building / building → train, station name on hover
  * Empty state: "No upcoming rides"
* **Latest notifications**
  * 3 newest items (topic, description, date)
  * Each item opens the Notifications page
  * Empty state: "No notifications"
* **Current challenge**
  * Name, description, "x / y kg" total, `<progress>` bar, end date
  * Join challenge button (or "Joined")
  * Empty state: "No challenge running right now"

#### CSS
* **Statistics**
  * Uses the passenger dashboard ring styles (`passenger/dashboard.css`: `stats-row`, `stat`, `ring`)
  * Ring fill set with `style="--pct: x"`
* **Next ride**
  * `infoRow` label–value rows

#### PHP
* **Statistics**
  * Total completed rides + CO2 saved (confirmed bookings, rides already happened)
  * Next Rides / CO2 badge not reached yet → ring % and "x more" text
  * Badges earned vs total badges for All / Driver
* **Next ride**
  * Query with TIMESTAMPDIFF ≥ 0, ORDER BY ASC, LIMIT 1
  * COUNT confirmed bookings + driver maxSeat
  * Date / time formatted with `date_format`
* **Latest notifications**
  * Where userID = this driver or target = All / Driver, newest first, show 3
* **Current challenge**
  * Running challenge (NOW() between startDate and endDate), joined or not
  * Shared total CO2: this challenge only, bookings where the driver or passenger joined, rides already happened

---

### Driver – My Rides

#### HTML
* **Page title**
  * "My Rides"
* **Add ride slot**
  * Day select (next week's Mon–Fri dates), time (hour + minute selects), direction select
  * Submit + Reset buttons
* **Rides**
  * This week / Next week tabs, Mon–Fri day tabs
  * Each ride in its own card: time, direction icons, station, seats x / y, status chip
    (Done / Full / Today / Open / x request(s)), "Ride 1 / Ride 2" when a day has two rides
  * Change time / direction + Save changes (until 48 hours before), Cancel ride (until it starts)
  * Empty state: "No ride on this day"
* **Ride history**
  * Every past ride, newest first: date tile, day + time, direction, passengers x / y (+ Full), kg CO2
  * 4 rows visible, the rest scroll inside the box

#### CSS
* **Add ride slot**
  * Form groups with labels, styled dropdowns (grey placeholder until chosen)
  * Hour : minute row, full-width Add button + outline Reset button
* **Rides / history**
  * Tabs reuse the leaderboard tab style, cards reuse `boxContainer`, `infoRow`, `seatChip`
  * `.historyList` (4-row scroll box), `.dateTile`

#### JS
* **Cancel ride**
  * Confirm box before cancelling

#### PHP
* **Add ride slot**
  * Only approved drivers, closed on Sunday, day must be next week, time 07:00–18:45, To / From
  * No second ride in the same direction on the same day (up to 10 rides a week)
  * New rideID (RDnnnnnnn) with the driver's station, prepared statement
* **Rides**
  * `?week=` / `?day=` pick the tab (defaults to today)
  * COUNT confirmed and pending bookings per ride
* **Edit / Cancel**
  * Only the driver's own rides; edit only ≥ 48 hours before
  * Passengers get "Ride changed" / "Ride cancelled" notifications; cancel removes the bookings and the ride
* **Ride history**
  * Rides already happened, LEFT JOIN confirmed bookings + GROUP BY, CO2 = passengers × distance × co2KgPerKm

---

### Driver – Requests

#### HTML
* **Page title + description**
* **Ride requests**
  * Passenger picture (or first-letter circle), name, date, time, direction (Station → APU / APU → Station)
  * Seats taken x / y chip, "Full" chip
  * Accept (dark) / Decline (outline) buttons, Accept disabled when the ride is full
  * Empty state: "No pending requests"
* **Loyal ride requests**
  * "Loyal" chip, every <day> · time, direction
  * Approve / Decline buttons
  * Empty state: "No pending loyal requests"
* **My loyal passengers**
  * Ongoing weekly rides: passenger, day, time, direction
  * End button with a confirm before ending
* **Messages**
  * Message after each action ("Request accepted.")
  * Sunday: "Requests are closed" message, buttons disabled
* **Footer note**
  * "Requests close Saturday 11:59 PM"

#### CSS
* **Request list**
  * Picture, info and buttons in one row (buttons under the info on phones)
  * Chips, Accept / Decline button styles, disabled style
  * Message box, centred footer note

#### PHP
* **Request list**
  * Pending bookings on this driver's upcoming rides, sorted by date and time
  * Confirmed seat count with LEFT JOIN + GROUP BY
* **Accept / Decline handler** (POST at the top, before HTML)
  * Checks the booking belongs to this driver, is still Pending and the ride hasn't happened
  * Accept: Confirmed if a seat is left, otherwise Rejected ("ride is full")
  * Decline: Rejected
  * Prepared statements
  * Redirect back after the update (Post/Redirect/Get)
* **Seats**
  * After Accept, seats are counted again so the last seat cannot be given twice
* **Loyal requests**
  * Approve → Ongoing, Decline → Cancelled
  * End (any day): Ongoing → Cancelled + notify the passenger
* **Notifications**
  * `addNotification()` sends the passenger a personal notification after every action
* **Booking window**
  * Accept / Decline blocked on Sunday (`date('w')`)

---

### Driver – Challenges & Badges (code now in `sharedPages/challenges.php`)

#### HTML
* **Page title + description**
* **Current challenge**
  * Title, description, "Total CO2 saved x / y kg", progress bar
  * Participants, end date, reward badge
  * Join challenge button, or "Joined"
  * Empty state: "No challenge running right now"
* **Badges**
  * "x / y unlocked" counter
  * Each badge: icon, title, description
  * Unlocked: "Unlocked" + date/time
  * Locked: progress bar + "x / target", or "Challenge reward"

#### CSS
* **Current challenge**
  * Label left / value right rows, full-width Join button, Joined style
* **Badges**
  * Icon left, text middle, status right
  * Locked badges faded with a dashed border

#### PHP
* **Current challenge**
  * Running challenge, shared total CO2 (only rides that already happened)
  * Participant count, joined or not
* **Join**
  * POST handler, prepared statements, blocks duplicates and ended challenges
  * New challengerID (CRnnnnnnnn), redirect back
* **Badges**
  * All badges for role All / Driver with achievedDate (LEFT JOIN user_badge)
  * Driver stats: rides, CO2, passengers carried, full rides, full weeks, challenges joined
* **Auto-award**
  * Inserts into user_badge when a stat reaches the badge target, or when a joined challenge reaches its target

---

### Shared – Leaderboard (`sharedPages/leaderboard.php`)

#### HTML
* **Filter tabs**
  * All / Passengers / Drivers (`?role=`)
* **Ranked list**
  * Rank circle, picture / initial, name, role chip, CO2 saved
  * "(You)" on your own row, "Your rank: #x" under the list

#### CSS
* **Leaderboard**
  * Tab bar with active tab
  * Gold / silver / bronze circles for the top 3
  * Highlighted "You" row
  * Picture hidden on phones

#### PHP
* **Access**
  * Passenger and Driver only (others go to their own dashboard), logged out → login
* **Ranking**
  * Total CO2 per user (passenger: own bookings, driver: bookings on their rides), completed rides only
  * Users with 0 kg still listed, suspended users hidden
  * Same CO2 = same rank (1, 2, 2, 4)
  * Filter value checked before use

---

### Shared – Notifications (`sharedPages/notifications.php`)

#### HTML
* **Notification list**
  * Title, "For you" / "Announcement" chip, description, date
  * Red "new" dot on unseen items
  * Empty state: "No notifications"

#### CSS
* **Notification list**
  * Item style, new dot, thicker border for new items

#### PHP
* **Access**
  * Passenger, Driver and Analytic (Admin → admin dashboard)
* **List**
  * Personal (userID = me) + target All + target = my role, newest first
* **New dot**
  * `lastSeenNoti` cookie stores the newest notification seen, updated on every visit

---

### Shared – Profile (`sharedPages/profile.php`)

#### HTML
* **Profile card**
  * Picture / initial, name, TP number, role
  * Upload picture (PNG only) + full-width Upload button
* **Personal details**
  * Full name, phone number, station dropdown (with distance)
  * Save changes + Reset buttons
* **Change password**
  * Current, new, confirm password
  * Update Password + Show password buttons
* **Timetable** (Passenger and Driver only)
  * Monday – Friday, start and end time per day
  * Empty day = no class
* **Messages**
  * Message after each save ("Password updated.")

#### CSS
* **Reuses existing classes**
  * `contentContainer`, `boxContainer`, `reqPicture` (driver.css)
  * `form-group`, `contact-form`, `submit-btn` (base.css)
  * `rideForm` dropdown, `timeRow`, `formButtons`, `addBtn`, `resetBtn`, `flashMsg` (driver.css)

#### JS
* **Show password**
  * `showPassword()` switches the 3 password fields between hidden and shown, button text Show / Hide

#### PHP
* **Access**
  * All 4 roles
* **Picture**
  * PNG only, saved as `assets/userPfp/<userID>.png`, session updated so the header changes at once
* **Personal details**
  * Update name, phone, station with a prepared statement, session name updated
* **Change password**
  * `password_verify` current password, new ≥ 8 characters, confirm must match, save with `password_hash`
* **Timetable**
  * Both times needed for a day, end must be after start
  * Old rows deleted, filled days inserted with new timetableID (Tnnnnnnn)
* **After every save**
  * Redirect back with a message (Post/Redirect/Get)

---

### Shared – Challenges & Badges (`sharedPages/challenges.php`)

#### HTML
* **Current challenge**
  * Name, description, total x / y kg, participants, end date, reward badge, Join / Joined
* **Badges**
  * "x / y unlocked", badge rows with icon, progress bar or unlock date

#### PHP
* **Access**
  * `driver/challenges.php` and `passenger/challenges.php` set `$requiredRole` and include this file
* **Badges per role**
  * Only badges for All or the user's own role are shown and awarded
  * Driver stats: rides with passengers, CO2, passengers, full rides, full weeks
  * Passenger stats: own completed rides, own CO2, full weeks
* **Join**
  * Only a running challenge, once per user (INSERT IGNORE + UNIQUE)

---

### Shared – Profile (driver parts)

#### HTML
* **Car details**
  * Car picture, car plate, verification status, upload a new car picture
  * Seats for passengers (1–6), fee per passenger with suggested fee and allowed range
* **Travel time**
  * Minutes from station to APU (in the Timetable section, Passenger and Driver)

#### JS
* **Fee**
  * `checkFee()`: "Within / Outside the allowed range" while typing

#### PHP
* **Car details**
  * Suggested fee = distance × fuelUseLPer100km ÷ 100 × petrolPricePerLitre, allowed ±20%, empty = suggested
  * Seats cannot be lower than the most confirmed passengers on an upcoming ride
  * Car picture: PNG / JPG / WEBP, max 5 MB, saved in `uploads/cars/`
* **Travel time**
  * 0–180 minutes, saved in `user.travelDuration`

---

## **Planned to do**

### Driver – Dashboard

#### HTML
* **Page title**
  * Short description under "Dashboard"
* **Next ride**
  * "View ride" button → My Rides
* **Current challenge**
  * Participants count
  * "View challenge" button → Challenges & Badges

---

### Driver – My Rides

#### HTML
* **Page title**
  * Short description
* **Add ride slot**
  * "Use timetable" option (fills time from timetable)
* **Cancel confirm**
  * In-page confirm box (instead of the browser confirm box)

#### JS
* **Add ride slot**
  * "Use timetable": pickup = class start − travel duration (To APU), class end (From APU)

---

### Driver – Requests

#### JS
* **Request list** (optional)
  * Accept / Decline without page reload using fetch()

---

### Shared – Profile (driver parts)

#### JS
* **Car details**
  * Preview the chosen car picture before upload
