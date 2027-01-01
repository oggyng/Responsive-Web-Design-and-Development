<?php
date_default_timezone_set('Asia/Kuala_Lumpur');

$requiredRole = 'Passenger';
$pageTitle    = 'Find a Ride';
$activePage   = 'find';
$extraCss     = ['passenger/find-ride.css'];
$extraJs      = ['passenger/find-ride.js'];

require '../includes/auth.php';
include '../dbconn.php';
require_once '../includes/notification.php';

$userID = $_SESSION['userID'];
$weekdays = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'];
$thisMonday    = strtotime('monday this week');
$nextWeekStart = date('Y-m-d', strtotime('+7 days', $thisMonday));    // next Monday
$nextWeekEnd   = date('Y-m-d', strtotime('+11 days', $thisMonday));   // next Friday
$nowDateTime = date('Y-m-d H:i:s');
$bookingWindowOpen = (int) date('N') <= 6;

if (empty($_SESSION['findRideToken'])) {
    $_SESSION['findRideToken'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['findRideToken'];

function findRideFlash(string $type, string $message): void
{
    $_SESSION['findRideFlash'] = ['type' => $type, 'message' => $message];
}

function findRideRedirect(string $stationID = ''): void
{
    $url = 'find-ride.php';
    if ($stationID !== '') {
        $url .= '?' . http_build_query(['station' => $stationID]);
    }
    header('Location: ' . $url);
    exit;
}

function findRideNextId(mysqli $conn, string $table, string $column, string $prefix): string
{
    // Table and column names are fixed at the call sites - the last ID is locked in the active transaction.
    $sql = "SELECT `$column` FROM `$table` ORDER BY `$column` DESC LIMIT 1 FOR UPDATE";
    $result = mysqli_query($conn, $sql);
    $lastID = $result ? (mysqli_fetch_row($result)[0] ?? null) : null;
    $nextNumber = $lastID ? ((int) substr((string) $lastID, strlen($prefix)) + 1) : 1;
    return $prefix . str_pad((string) $nextNumber, 7, '0', STR_PAD_LEFT);
}

// The profile station is the default search area - the passenger can choose another listed station.
$profileStmt = mysqli_prepare($conn, 'SELECT stationID FROM user WHERE userID = ? AND role = \'Passenger\' LIMIT 1');
mysqli_stmt_bind_param($profileStmt, 's', $userID);
mysqli_stmt_execute($profileStmt);
$profile = mysqli_fetch_assoc(mysqli_stmt_get_result($profileStmt)) ?: [];
mysqli_stmt_close($profileStmt);
$profileStationID = $profile['stationID'] ?? '';
$stationResult = mysqli_query($conn, 'SELECT stationID, stationName FROM station ORDER BY stationName');
$stations = [];
while ($station = mysqli_fetch_assoc($stationResult)) {
    $stations[] = $station;
}
$stationIDs = array_column($stations, 'stationID');
$stationNames = array_column($stations, 'stationName', 'stationID');
$defaultStationID = in_array($profileStationID, $stationIDs, true) ? $profileStationID : ($stationIDs[0] ?? '');
$selectedStationID = '';
$requestedStationID = (string) ($_GET['station'] ?? '');
if (in_array($requestedStationID, $stationIDs, true)) {
    $selectedStationID = $requestedStationID;
} elseif (in_array($profileStationID, $stationIDs, true)) {
    $selectedStationID = $profileStationID;
} elseif ($stationIDs) {
    $selectedStationID = $stationIDs[0];
}

// Handle seat and weekly-ride requests
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = (string) ($_POST['csrf_token'] ?? '');
    $action = (string) ($_POST['action'] ?? '');

    if (!hash_equals($csrfToken, $submittedToken)) {
        findRideFlash('error', 'Your page expired. Please try again.');
        findRideRedirect();
    }

    $postedStationID = (string) ($_POST['station'] ?? '');
    if (!in_array($postedStationID, $stationIDs, true)) {
        findRideFlash('error', 'Choose a pick-up area from the station list.');
        findRideRedirect();
    }
    $selectedStationID = $postedStationID;

    if ($action === 'request_seat') {
        if (!$bookingWindowOpen) {
            findRideFlash('error', 'Seat requests open from Monday to Saturday only.');
            findRideRedirect($selectedStationID);
        }

        $rideID = trim((string) ($_POST['rideID'] ?? ''));
        $requestError = null;
        try {
            mysqli_begin_transaction($conn);

            $rideCheckSql = "SELECT r.rideID, r.driverID, r.departureDate, r.arrivalLeavingTime, r.stationID, d.maxSeat
                             FROM ride r
                             JOIN user driverUser ON driverUser.userID = r.driverID
                             JOIN driver d ON d.userID = r.driverID
                             WHERE r.rideID = ?
                               AND r.stationID = ?
                               AND driverUser.stationID = ?
                               AND driverUser.role = 'Driver'
                               AND driverUser.status = 'Active'
                               AND d.verifyStatus = 'Approved'
                               AND r.departureDate BETWEEN ? AND ?
                               AND CONCAT(r.departureDate, ' ', r.arrivalLeavingTime) >= ?
                             FOR UPDATE";
            $rideCheck = mysqli_prepare($conn, $rideCheckSql);
            mysqli_stmt_bind_param($rideCheck, 'ssssss', $rideID, $selectedStationID, $selectedStationID, $nextWeekStart, $nextWeekEnd, $nowDateTime);
            mysqli_stmt_execute($rideCheck);
            $selectedRide = mysqli_fetch_assoc(mysqli_stmt_get_result($rideCheck));
            mysqli_stmt_close($rideCheck);

            if (!$selectedRide) {
                throw new DomainException('That ride is no longer available for next week.');
            }

            $existingSql = "SELECT 1 FROM booking WHERE rideID = ? AND passengerID = ? AND status IN ('Pending', 'Confirmed') LIMIT 1";
            $existingStmt = mysqli_prepare($conn, $existingSql);
            mysqli_stmt_bind_param($existingStmt, 'ss', $rideID, $userID);
            mysqli_stmt_execute($existingStmt);
            $hasExistingRequest = (bool) mysqli_fetch_assoc(mysqli_stmt_get_result($existingStmt));
            mysqli_stmt_close($existingStmt);
            if ($hasExistingRequest) {
                throw new DomainException('You already have a request for this ride.');
            }

            $conflictSql = "SELECT 1
                            FROM booking b
                            JOIN ride existingRide ON existingRide.rideID = b.rideID
                            WHERE b.passengerID = ?
                              AND b.status IN ('Pending', 'Confirmed')
                              AND existingRide.departureDate = ?
                              AND existingRide.arrivalLeavingTime = ?
                            LIMIT 1";
            $conflictStmt = mysqli_prepare($conn, $conflictSql);
            mysqli_stmt_bind_param($conflictStmt, 'sss', $userID, $selectedRide['departureDate'], $selectedRide['arrivalLeavingTime']);
            mysqli_stmt_execute($conflictStmt);
            $hasConflict = (bool) mysqli_fetch_assoc(mysqli_stmt_get_result($conflictStmt));
            mysqli_stmt_close($conflictStmt);
            if ($hasConflict) {
                throw new DomainException('You already have a booking or request at that time.');
            }

            $seatsStmt = mysqli_prepare($conn, "SELECT COUNT(*) AS n FROM booking WHERE rideID = ? AND status = 'Confirmed'");
            mysqli_stmt_bind_param($seatsStmt, 's', $rideID);
            mysqli_stmt_execute($seatsStmt);
            $confirmedSeats = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($seatsStmt))['n'] ?? 0);
            mysqli_stmt_close($seatsStmt);
            if ($confirmedSeats >= (int) $selectedRide['maxSeat']) {
                throw new DomainException('This ride just filled up. Please choose another one.');
            }

            $bookingID = findRideNextId($conn, 'booking', 'bookingID', 'BK');
            $insertStmt = mysqli_prepare($conn, "INSERT INTO booking (bookingID, rideID, passengerID, status) VALUES (?, ?, ?, 'Pending')");
            mysqli_stmt_bind_param($insertStmt, 'sss', $bookingID, $rideID, $userID);
            mysqli_stmt_execute($insertStmt);
            mysqli_stmt_close($insertStmt);
            mysqli_commit($conn);
            $rideLabel = date('D, d M', strtotime($selectedRide['departureDate'])) . ' ' . date('h:i A', strtotime($selectedRide['arrivalLeavingTime']));
            addNotification($conn, $selectedRide['driverID'], 'New seat request', 'A passenger requested a seat on your ride on ' . $rideLabel . '.');
            findRideFlash('success', 'Seat request sent. It will stay pending until the driver responds.');
        } catch (DomainException $e) {
            mysqli_rollback($conn);
            findRideFlash('error', $e->getMessage());
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            findRideFlash('error', 'We could not send that request. Please try again.');
        }

        findRideRedirect($selectedStationID);
    }

    if ($action === 'request_loyal') {
        $driverID = trim((string) ($_POST['driverID'] ?? ''));
        $day = (string) ($_POST['day'] ?? '');
        $time = (string) ($_POST['time'] ?? '');
        $direction = (string) ($_POST['direction'] ?? '');

        try {
            if (!in_array($day, $weekdays, true) || !in_array($direction, ['To', 'From'], true) || !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $time)) {
                throw new DomainException('Choose a weekday, time, and direction for the weekly ride.');
            }
            if ($selectedStationID === '') {
                throw new DomainException('Choose a pick-up area before requesting a weekly ride.');
            }

            mysqli_begin_transaction($conn);
            $driverSql = "SELECT driverUser.userID
                          FROM user driverUser
                          JOIN driver d ON d.userID = driverUser.userID
                          WHERE driverUser.userID = ?
                            AND driverUser.stationID = ?
                            AND driverUser.role = 'Driver'
                            AND driverUser.status = 'Active'
                            AND d.verifyStatus = 'Approved'
                          LIMIT 1 FOR UPDATE";
            $driverStmt = mysqli_prepare($conn, $driverSql);
            mysqli_stmt_bind_param($driverStmt, 'ss', $driverID, $selectedStationID);
            mysqli_stmt_execute($driverStmt);
            $approvedDriver = mysqli_fetch_assoc(mysqli_stmt_get_result($driverStmt));
            mysqli_stmt_close($driverStmt);
            if (!$approvedDriver) {
                throw new DomainException('That driver is no longer available.');
            }

            $duplicateSql = "SELECT 1 FROM loyal
                             WHERE driverID = ? AND passengerID = ? AND day = ? AND time = ? AND direction = ?
                               AND status IN ('Pending', 'Ongoing')
                             LIMIT 1";
            $duplicateStmt = mysqli_prepare($conn, $duplicateSql);
            mysqli_stmt_bind_param($duplicateStmt, 'sssss', $driverID, $userID, $day, $time, $direction);
            mysqli_stmt_execute($duplicateStmt);
            $hasLoyalRequest = (bool) mysqli_fetch_assoc(mysqli_stmt_get_result($duplicateStmt));
            mysqli_stmt_close($duplicateStmt);
            if ($hasLoyalRequest) {
                throw new DomainException('You already have a weekly-ride request with this driver at that time.');
            }

            $loyalID = findRideNextId($conn, 'loyal', 'loyalID', 'L');
            $insertLoyal = mysqli_prepare($conn, "INSERT INTO loyal (loyalID, driverID, passengerID, day, time, direction, status)
                                                   VALUES (?, ?, ?, ?, ?, ?, 'Pending')");
            mysqli_stmt_bind_param($insertLoyal, 'ssssss', $loyalID, $driverID, $userID, $day, $time, $direction);
            mysqli_stmt_execute($insertLoyal);
            mysqli_stmt_close($insertLoyal);
            mysqli_commit($conn);
            addNotification($conn, $driverID, 'New weekly ride request', 'A passenger asked for a weekly ride every ' . $day . ' at ' . $time . '.');
            findRideFlash('success', 'Weekly-ride request sent. It will start only if the driver approves it.');
        } catch (DomainException $e) {
            mysqli_rollback($conn);
            findRideFlash('error', $e->getMessage());
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            findRideFlash('error', 'We could not send that weekly-ride request. Please try again.');
        }

        findRideRedirect($selectedStationID);
    }

    findRideFlash('error', 'That request could not be understood. Please try again.');
    findRideRedirect($selectedStationID);
}

// Search filters
$dayFilter = (string) ($_GET['day'] ?? '');
if (!in_array($dayFilter, $weekdays, true)) {
    $dayFilter = '';
}
$directionFilter = (string) ($_GET['direction'] ?? '');
if (!in_array($directionFilter, ['To', 'From'], true)) {
    $directionFilter = '';
}
$timeFilter = (string) ($_GET['time'] ?? '');
if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $timeFilter)) {
    $timeFilter = '';
}

$flash = $_SESSION['findRideFlash'] ?? null;
unset($_SESSION['findRideFlash']);

$rides = [];
if ($selectedStationID !== '') {
    $searchSql = "SELECT r.rideID, r.departureDate, r.arrivalLeavingTime, r.direction,
                         r.stationID, station.stationName, driverUser.userID AS driverID,
                         driverUser.name AS driverName, d.maxSeat, d.preferredPrice,
                         COALESCE(d.preferredPrice, ROUND(station.distance * settings.fuelUseLPer100km / 100 * settings.petrolPricePerLitre, 2)) AS fee,
                         (SELECT COUNT(*) FROM booking confirmedBooking
                          WHERE confirmedBooking.rideID = r.rideID AND confirmedBooking.status = 'Confirmed') AS confirmedCount,
                         EXISTS (SELECT 1 FROM booking ownBooking
                                 WHERE ownBooking.rideID = r.rideID AND ownBooking.passengerID = ?
                                   AND ownBooking.status IN ('Pending', 'Confirmed')) AS alreadyRequested,
                         EXISTS (SELECT 1 FROM booking clash
                                 JOIN ride clashRide ON clashRide.rideID = clash.rideID
                                 WHERE clash.passengerID = ? AND clash.status IN ('Pending', 'Confirmed')
                                   AND clashRide.departureDate = r.departureDate
                                   AND clashRide.arrivalLeavingTime = r.arrivalLeavingTime) AS timeConflict
                  FROM ride r
                  JOIN user driverUser ON driverUser.userID = r.driverID
                  JOIN driver d ON d.userID = driverUser.userID
                  JOIN station ON station.stationID = r.stationID
                  CROSS JOIN (SELECT petrolPricePerLitre, fuelUseLPer100km FROM setting ORDER BY settingID LIMIT 1) settings
                  WHERE r.departureDate BETWEEN ? AND ?
                    AND r.stationID = ?
                    AND driverUser.stationID = ?
                    AND driverUser.role = 'Driver'
                    AND driverUser.status = 'Active'
                    AND d.verifyStatus = 'Approved'
                    AND (? = '' OR DAYNAME(r.departureDate) = ?)
                    AND (? = '' OR r.direction = ?)
                    AND (? = '' OR r.arrivalLeavingTime >= ?)
                    AND CONCAT(r.departureDate, ' ', r.arrivalLeavingTime) >= ?
                    AND d.maxSeat > (SELECT COUNT(*) FROM booking availableBooking
                                     WHERE availableBooking.rideID = r.rideID AND availableBooking.status = 'Confirmed')
                  ORDER BY r.departureDate, r.arrivalLeavingTime
                  LIMIT 60";
    $searchStmt = mysqli_prepare($conn, $searchSql);
    mysqli_stmt_bind_param(
        $searchStmt,
        'sssssssssssss',
        $userID, $userID,
        $nextWeekStart, $nextWeekEnd,
        $selectedStationID, $selectedStationID,
        $dayFilter, $dayFilter,
        $directionFilter, $directionFilter,
        $timeFilter, $timeFilter,
        $nowDateTime
    );
    mysqli_stmt_execute($searchStmt);
    $searchResult = mysqli_stmt_get_result($searchStmt);
    while ($resultRow = mysqli_fetch_assoc($searchResult)) {
        $resultRow['seatsLeft'] = (int) $resultRow['maxSeat'] - (int) $resultRow['confirmedCount'];
        $rides[] = $resultRow;
    }
    mysqli_stmt_close($searchStmt);
}

$selectedStationName = $stationNames[$selectedStationID] ?? '';

include '../includes/head.php';
include '../includes/header.php';
?>

<main class="role-main find-page">
    <section class="find-heading">
        <div>
            <p class="find-eyebrow">PASSENGER · NEXT WEEK</p>
            <h1 class="section-title find-title">Find a Ride</h1>
            <p class="find-intro">Choose a time that fits your week and share the ride to campus.</p>
        </div>
        <div class="booking-window<?= $bookingWindowOpen ? ' is-open' : '' ?>">
            <span class="window-dot" aria-hidden="true"></span>
            <?= $bookingWindowOpen ? 'Seat requests close Saturday at 11:59 PM' : 'Seat requests open again on Monday' ?>
        </div>
    </section>

    <?php if ($flash): ?>
        <p class="find-flash is-<?= htmlspecialchars($flash['type']) ?>" role="status"><?= htmlspecialchars($flash['message']) ?></p>
    <?php endif; ?>

    <?php if (!$stations): ?>
        <section class="find-empty-state">
            <h2>No pick-up stations are available yet</h2>
            <p>An administrator needs to add stations before rides can be matched.</p>
        </section>
    <?php else: ?>
        <section class="find-filter-card" aria-labelledby="filter-title">
            <div class="find-filter-heading">
                <div>
                    <p class="find-card-kicker">SEARCH NEXT WEEK</p>
                    <h2 id="filter-title">Choose your pick-up area and time</h2>
                </div>
                <span class="find-week-label"><?= htmlspecialchars(date('j M', strtotime($nextWeekStart))) ?> – <?= htmlspecialchars(date('j M Y', strtotime($nextWeekEnd))) ?></span>
            </div>
            <form method="get" class="ride-filters">
                <label class="filter-field">
                    <span>Pick-up area</span>
                    <select name="station" data-default-station="<?= htmlspecialchars($defaultStationID) ?>" required>
                        <?php foreach ($stations as $station): ?>
                            <option value="<?= htmlspecialchars($station['stationID']) ?>"<?= $selectedStationID === $station['stationID'] ? ' selected' : '' ?>><?= htmlspecialchars($station['stationName']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="filter-field">
                    <span>Day</span>
                    <select name="day">
                        <option value="">Any weekday</option>
                        <?php foreach ($weekdays as $weekday): ?>
                            <option value="<?= htmlspecialchars($weekday) ?>"<?= $dayFilter === $weekday ? ' selected' : '' ?>><?= htmlspecialchars($weekday) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="filter-field">
                    <span>Direction</span>
                    <select name="direction">
                        <option value="">To or from APU</option>
                        <option value="To"<?= $directionFilter === 'To' ? ' selected' : '' ?>>To APU</option>
                        <option value="From"<?= $directionFilter === 'From' ? ' selected' : '' ?>>From APU</option>
                    </select>
                </label>
                <div class="filter-field time-filter-field">
                    <label for="earliestTime">Earliest time</label>
                    <div class="time-filter-row">
                        <input id="earliestTime" type="time" name="time" value="<?= htmlspecialchars($timeFilter) ?>">
                        <button class="nav-btn time-reset" type="button" data-reset-time>Reset</button>
                    </div>
                </div>
                <button class="nav-btn filter-submit" type="submit">Search rides <span aria-hidden="true">→</span></button>
            </form>
        </section>

        <section class="ride-results" aria-labelledby="results-title">
            <div class="results-heading">
                <div>
                    <p class="find-card-kicker">MATCHED FOR YOUR PICK-UP AREA</p>
                    <h2 id="results-title">Available rides <span class="result-count"><?= count($rides) ?></span></h2>
                </div>
                <p class="results-note">Approved drivers · Seats still available</p>
            </div>

            <?php if ($rides): ?>
                <div class="ride-list">
                    <?php foreach ($rides as $rideOption): ?>
                        <?php
                        $routeFrom = $rideOption['direction'] === 'To' ? $rideOption['stationName'] : 'APU';
                        $routeTo = $rideOption['direction'] === 'To' ? 'APU' : $rideOption['stationName'];
                        $alreadyRequested = (bool) $rideOption['alreadyRequested'];
                        $timeConflict = (bool) $rideOption['timeConflict'];
                        ?>
                        <article class="ride-option">
                            <div class="ride-option-main">
                                <div class="ride-date-block">
                                    <span><?= htmlspecialchars(date('D', strtotime($rideOption['departureDate']))) ?></span>
                                    <strong><?= htmlspecialchars(date('j', strtotime($rideOption['departureDate']))) ?></strong>
                                    <small><?= htmlspecialchars(date('M', strtotime($rideOption['departureDate']))) ?></small>
                                </div>
                                <div class="ride-route-block">
                                    <div class="ride-time-line">
                                        <strong><?= htmlspecialchars(date('g:i A', strtotime($rideOption['arrivalLeavingTime']))) ?></strong>
                                        <span><?= htmlspecialchars($rideOption['direction'] === 'To' ? 'Heading to campus' : 'Leaving campus') ?></span>
                                    </div>
                                    <div class="ride-route" aria-label="Route from <?= htmlspecialchars($routeFrom) ?> to <?= htmlspecialchars($routeTo) ?>">
                                        <strong><?= htmlspecialchars($routeFrom) ?></strong><span aria-hidden="true"></span><strong><?= htmlspecialchars($routeTo) ?></strong>
                                    </div>
                                </div>
                            </div>
                            <div class="ride-option-details">
                                <div class="ride-detail"><span>Driver</span><strong><?= htmlspecialchars($rideOption['driverName']) ?></strong></div>
                                <div class="ride-detail"><span>Seats left</span><strong><?= (int) $rideOption['seatsLeft'] ?> <?= (int) $rideOption['seatsLeft'] === 1 ? 'seat' : 'seats' ?></strong></div>
                                <div class="ride-detail ride-fee"><span>Fee per seat</span><strong>RM <?= number_format((float) $rideOption['fee'], 2) ?></strong></div>
                            </div>
                            <div class="ride-option-actions">
                                <?php if ($alreadyRequested): ?>
                                    <span class="request-hint">Request already sent</span>
                                <?php elseif ($timeConflict): ?>
                                    <span class="request-hint">You have another booking at this time</span>
                                <?php elseif (!$bookingWindowOpen): ?>
                                    <span class="request-hint">Seat requests open on Monday</span>
                                <?php else: ?>
                                    <form method="post" class="seat-request-form">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                                        <input type="hidden" name="action" value="request_seat">
                                        <input type="hidden" name="rideID" value="<?= htmlspecialchars($rideOption['rideID']) ?>">
                                        <input type="hidden" name="station" value="<?= htmlspecialchars($selectedStationID) ?>">
                                        <button class="nav-btn request-seat-btn" type="submit">Request a seat</button>
                                    </form>
                                <?php endif; ?>
                                <button class="nav-btn loyal-request-btn" type="button" data-open-loyal data-driver-id="<?= htmlspecialchars($rideOption['driverID']) ?>" data-driver-name="<?= htmlspecialchars($rideOption['driverName']) ?>">Request loyal ride</button>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="find-empty-state results-empty">
                    <h3>No rides match these filters</h3>
                    <p>Try another weekday, direction, or earliest time. We only show approved drivers with open seats at your station.</p>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</main>

<dialog class="loyal-dialog" id="loyalDialog" aria-labelledby="loyal-dialog-title">
    <form method="post" class="loyal-form">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
        <input type="hidden" name="action" value="request_loyal">
        <input type="hidden" name="driverID" id="loyalDriverID">
        <input type="hidden" name="station" value="<?= htmlspecialchars($selectedStationID) ?>">
        <p class="find-card-kicker">A REGULAR RIDE</p>
        <h2 id="loyal-dialog-title">Request a weekly ride</h2>
        <p class="loyal-dialog-copy">Ask <strong id="loyalDriverName">this driver</strong> to pick you up each week. The arrangement starts only after the driver approves.</p>
        <label class="filter-field"><span>Weekday</span>
            <select name="day" required>
                <option value="">Choose a weekday</option>
                <?php foreach ($weekdays as $weekday): ?><option value="<?= htmlspecialchars($weekday) ?>"><?= htmlspecialchars($weekday) ?></option><?php endforeach; ?>
            </select>
        </label>
        <label class="filter-field"><span>Pick-up time</span><input type="time" name="time" required></label>
        <label class="filter-field"><span>Direction</span>
            <select name="direction" required>
                <option value="">Choose direction</option>
                <option value="To">To APU</option>
                <option value="From">From APU</option>
            </select>
        </label>
        <div class="dialog-actions">
            <button class="nav-btn dialog-cancel" type="button" data-close-dialog>Cancel</button>
            <button class="nav-btn request-seat-btn" type="submit">Send request</button>
        </div>
    </form>
</dialog>

<?php include '../includes/footer.php'; ?>