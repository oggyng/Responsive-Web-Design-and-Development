# Responsive-Web-Design-and-Development
A website based on a SDG theme

Cheat Sheets for HTML tags and CSS properties:
https://claude.ai/artifact/5rFAvRW2U7YhXz8fdGRAeN

---

## **Completed**

### Database

* **`cpu_carpool_full.sql`**
  * One file: creates `cpu_carpool`, all 14 tables and the test data (password `test1234`)
  * Dates are based on the import day, so there is always past / this week / next week data
  * `booking.status` includes `Cancelled`
  * `badge.type` column (Rides, CO2, Passengers, FullRide, FullWeek, Challenges, Challenge)
  * 13 badges, 3 challenges (past / current / upcoming)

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
* **Notification badge**
  * Bell number = notifications newer than the `lastSeenNoti` cookie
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
  * Name, description, `<progress>` bar
  * Empty state: "You are not in a challenge yet" + link to Challenges & Badges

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
  * Challenge the driver joined where NOW() is between startDate and endDate
  * Shared total CO2 within the challenge period

---

### Driver – My Rides

#### HTML
* **Page title**
  * "My Rides"
* **Add ride slot**
  * Day select, time (hour + minute selects), direction select
  * Submit + Reset buttons
* **Rides list**
  * Date and time of each ride

#### CSS
* **Add ride slot**
  * Form groups with labels, styled dropdowns (grey placeholder until chosen)
  * Hour : minute row, full-width Add button + outline Reset button

#### JS
* **Add ride slot**
  * Fill day options with next week's Monday–Friday dates

#### PHP
* **Week dates**
  * Next week's Monday (skips a week on Sunday)
* **Rides list**
  * Query this driver's rides in next week with station name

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
* **Loyal requests**
  * Approve → Ongoing, Decline → Cancelled
  * End (any day): Ongoing → Cancelled + notify the passenger
* **Notifications**
  * `addNotification()` sends the passenger a personal notification after every action
* **Booking window**
  * Accept / Decline blocked on Sunday (`date('w')`)

---

### Driver – Challenges & Badges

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

## **Progressing**

### Driver – My Rides

#### HTML
* **Rides list**
  * Add seats x / y, status chip, Edit / Cancel buttons
  * Empty state: "No rides this week"

#### CSS
* **Rides list**
  * Style the ride items

---

## **Planned to do**

### Driver – Shared Layout (header, footer, menu)

#### PHP
* **Verification**
  * Show "Awaiting admin verification" if verifyStatus ≠ Approved

---

### Driver – Dashboard

#### HTML
* **Page title**
  * Short description under "Dashboard"
* **Next ride**
  * "View ride" button → My Rides
* **Current challenge**
  * "x / y kg" text, participants, end date
  * "View challenge" button → Challenges & Badges

#### PHP
* **Current challenge**
  * Show the running challenge even if the driver hasn't joined (with a Join link)
  * Participant count from challenger
  * Count only rides that already happened (same as the Challenges page)

---

### Driver – My Rides

#### HTML
* **Page title**
  * Short description
* **Week tabs**
  * This week / Next week
* **Add ride slot**
  * "Use timetable" option (fills time from timetable)
* **Edit ride**
  * Form (day, time, direction) + Save / Close
* **Cancel confirm**
  * In-page confirm box (not alert())

#### CSS
* **Week tabs**
  * Segmented tab style, active tab dark
* **Rides list**
  * Ride item layout, status chip
  * Disabled Edit style when within 48 hours
* **Edit / Cancel**
  * Modal or inline box style

#### JS
* **Week tabs**
  * Switch week (or reload with ?week=this / next)
* **Add ride slot**
  * Day dropdown dates for next week's Monday–Friday
  * "Use timetable": pickup = class start − travel duration (To APU only)
* **Edit / Cancel**
  * Open / close edit form, prefill values
  * Show / hide cancel confirm box

#### PHP
* **Week dates**
  * This week: monday this week → friday this week
* **Booking window**
  * Allow adding next week's rides only Monday 00:00 – Saturday 23:59
  * Check again on submit, not only on page load
* **Add ride slot**
  * Save the submitted ride (POST handler)
  * Validate day / time / direction
  * Generate rideID (RDnnnnnnn), use driver's stationID
  * Insert with prepared statement
* **Rides list**
  * COUNT confirmed bookings + maxSeat
  * Sort by date and time
* **Edit ride**
  * Allow only if ≥ 48 hours before departure
  * Update ride
  * Notify each confirmed passenger (`addNotification()`)
* **Cancel ride**
  * Set all its bookings to Cancelled
  * Notify confirmed passengers

---

### Driver – Requests

#### JS
* **Request list** (optional)
  * Accept / Decline without page reload using fetch()

---

### Driver – Profile (driver parts)

#### HTML
* **Car details**
  * Car image, car plate, max seats, preferred fee
  * Suggested fee + allowed range text
* **Travel duration**
  * Minutes from station to APU

#### CSS
* **Car details**
  * Car image preview box

#### JS
* **Car details**
  * Live hint while typing fee: inside / outside ±20% range
  * Preview the chosen car image before upload

#### PHP
* **Car details**
  * Suggested fee = distance × fuelUseLPer100km ÷ 100 × petrolPricePerLitre
  * Save preferred fee only if within ±20%
  * Save max seats (not below current confirmed bookings)
  * Upload car image (check type + size, save path)
* **Travel duration**
  * Save (DB column or cookie — decide)