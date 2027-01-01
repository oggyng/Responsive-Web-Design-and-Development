<?php
date_default_timezone_set('Asia/Kuala_Lumpur');

$requiredRole = 'Passenger';
$pageTitle    = 'My Bookings';
$activePage   = 'bookings';
$extraCss     = ['passenger/my-bookings.css'];
$extraJs      = ['passenger/my-bookings.js'];

require '../includes/auth.php';
include '../dbconn.php';
require_once '../includes/notification.php';

$userID = (string) $_SESSION['userID'];
$nowDateTime = date('Y-m-d H:i:s');

if (empty($_SESSION['myBookingsToken'])) {
    $_SESSION['myBookingsToken'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['myBookingsToken'];

function myBookingsFlash(string $type, string $message): void
{
    $_SESSION['myBookingsFlash'] = ['type' => $type, 'message' => $message];
}

function myBookingsNextRatingID(mysqli $conn): string
{
    $result = mysqli_query($conn, "SELECT ratingID FROM rating ORDER BY ratingID DESC LIMIT 1 FOR UPDATE");
    $lastID = $result ? (mysqli_fetch_row($result)[0] ?? null) : null;
    $nextNumber = $lastID ? ((int) substr((string) $lastID, 1) + 1) : 1;
    return 'R' . str_pad((string) $nextNumber, 7, '0', STR_PAD_LEFT);
}

function myBookingsRedirect(): void
{
    header('Location: my-bookings.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = (string) ($_POST['csrf_token'] ?? '');
    $action = (string) ($_POST['action'] ?? '');
    $transactionOpen = false;

    try {
        if (!hash_equals($csrfToken, $submittedToken)) {
            throw new DomainException('Your page expired. Please try again.');
        }

        if ($action === 'cancel_booking') {
            $bookingID = trim((string) ($_POST['bookingID'] ?? ''));
            mysqli_begin_transaction($conn);
            $transactionOpen = true;

            $bookingSql = "SELECT b.bookingID, b.status, r.driverID, r.departureDate, r.arrivalLeavingTime
                           FROM booking b
                           JOIN ride r ON r.rideID = b.rideID
                           WHERE b.bookingID = ? AND b.passengerID = ?
                           FOR UPDATE";
            $bookingStmt = mysqli_prepare($conn, $bookingSql);
            mysqli_stmt_bind_param($bookingStmt, 'ss', $bookingID, $userID);
            mysqli_stmt_execute($bookingStmt);
            $bookingToCancel = mysqli_fetch_assoc(mysqli_stmt_get_result($bookingStmt));
            mysqli_stmt_close($bookingStmt);

            if (!$bookingToCancel || !in_array($bookingToCancel['status'], ['Pending', 'Confirmed'], true)) {
                throw new DomainException('This booking can no longer be cancelled.');
            }
            $rideDateTime = $bookingToCancel['departureDate'] . ' ' . $bookingToCancel['arrivalLeavingTime'];
            if ($rideDateTime < $nowDateTime && $bookingToCancel['status'] !== 'Pending') {
                throw new DomainException('Past rides cannot be cancelled.');
            }

            $ratingCheck = mysqli_prepare($conn, 'SELECT 1 FROM rating WHERE bookingID = ? LIMIT 1');
            mysqli_stmt_bind_param($ratingCheck, 's', $bookingID);
            mysqli_stmt_execute($ratingCheck);
            $hasRating = (bool) mysqli_fetch_assoc(mysqli_stmt_get_result($ratingCheck));
            mysqli_stmt_close($ratingCheck);
            if ($hasRating) {
                throw new DomainException('This booking already has feedback and cannot be removed.');
            }

            $deleteStmt = mysqli_prepare($conn, 'DELETE FROM booking WHERE bookingID = ? AND passengerID = ?');
            mysqli_stmt_bind_param($deleteStmt, 'ss', $bookingID, $userID);
            mysqli_stmt_execute($deleteStmt);
            $deleted = mysqli_stmt_affected_rows($deleteStmt) === 1;
            mysqli_stmt_close($deleteStmt);
            if (!$deleted) {
                throw new DomainException('This booking could not be cancelled. Please refresh and try again.');
            }

            mysqli_commit($conn);
            $transactionOpen = false;
            $rideLabel = date('D, d M', strtotime($bookingToCancel['departureDate'])) . ' ' . date('h:i A', strtotime($bookingToCancel['arrivalLeavingTime']));
            addNotification($conn, $bookingToCancel['driverID'], 'Booking cancelled', 'A passenger cancelled their booking on your ride on ' . $rideLabel . '.');
            myBookingsFlash('success', 'Booking cancelled. The seat is available again.');
        } elseif ($action === 'cancel_loyal') {
            $loyalID = trim((string) ($_POST['loyalID'] ?? ''));
            $loyalInfoStmt = mysqli_prepare($conn, 'SELECT driverID, day, time FROM loyal WHERE loyalID = ? AND passengerID = ?');
            mysqli_stmt_bind_param($loyalInfoStmt, 'ss', $loyalID, $userID);
            mysqli_stmt_execute($loyalInfoStmt);
            $loyalInfo = mysqli_fetch_assoc(mysqli_stmt_get_result($loyalInfoStmt));
            mysqli_stmt_close($loyalInfoStmt);
            $loyalStmt = mysqli_prepare($conn, "UPDATE loyal SET status = 'Cancelled'
                                               WHERE loyalID = ? AND passengerID = ?
                                                 AND status IN ('Pending', 'Ongoing')");
            mysqli_stmt_bind_param($loyalStmt, 'ss', $loyalID, $userID);
            mysqli_stmt_execute($loyalStmt);
            $cancelled = mysqli_stmt_affected_rows($loyalStmt) === 1;
            mysqli_stmt_close($loyalStmt);
            if (!$cancelled) {
                throw new DomainException('This weekly ride is no longer active.');
            }
            addNotification($conn, $loyalInfo['driverID'], 'Loyal ride ended', 'A passenger ended the weekly ride on ' . $loyalInfo['day'] . ' at ' . date('H:i', strtotime($loyalInfo['time'])) . '.');
            myBookingsFlash('success', 'Weekly ride ended.');
        } elseif ($action === 'submit_rating') {
            $bookingID = trim((string) ($_POST['bookingID'] ?? ''));
            $type = (string) ($_POST['type'] ?? '');
            $description = trim((string) ($_POST['description'] ?? ''));
            $stars = (int) ($_POST['stars'] ?? 0);

            if (!in_array($type, ['Review', 'Report'], true)) {
                throw new DomainException('Choose Review or Report.');
            }
            if ($type === 'Review' && ($stars < 1 || $stars > 5)) {
                throw new DomainException('Choose a star rating for your review.');
            }
            if ($type === 'Report' && $description === '') {
                throw new DomainException('Please describe what happened in your report.');
            }
            if (mb_strlen($description) > 150) {
                throw new DomainException('Keep your comment within 150 characters.');
            }

            mysqli_begin_transaction($conn);
            $transactionOpen = true;
            $completedSql = "SELECT b.bookingID, r.departureDate, r.arrivalLeavingTime
                             FROM booking b
                             JOIN ride r ON r.rideID = b.rideID
                             WHERE b.bookingID = ? AND b.passengerID = ? AND b.status = 'Confirmed'
                             FOR UPDATE";
            $completedStmt = mysqli_prepare($conn, $completedSql);
            mysqli_stmt_bind_param($completedStmt, 'ss', $bookingID, $userID);
            mysqli_stmt_execute($completedStmt);
            $completedBooking = mysqli_fetch_assoc(mysqli_stmt_get_result($completedStmt));
            mysqli_stmt_close($completedStmt);
            if (!$completedBooking || ($completedBooking['departureDate'] . ' ' . $completedBooking['arrivalLeavingTime']) >= $nowDateTime) {
                throw new DomainException('Feedback is available after a confirmed ride is completed.');
            }

            $priorFeedbackStmt = mysqli_prepare($conn, "SELECT 1 FROM rating WHERE bookingID = ? AND raterRole = 'Passenger' LIMIT 1");
            mysqli_stmt_bind_param($priorFeedbackStmt, 's', $bookingID);
            mysqli_stmt_execute($priorFeedbackStmt);
            $hasPriorFeedback = (bool) mysqli_fetch_assoc(mysqli_stmt_get_result($priorFeedbackStmt));
            mysqli_stmt_close($priorFeedbackStmt);
            if ($hasPriorFeedback) {
                throw new DomainException('You have already sent feedback for this ride.');
            }

            $ratingID = myBookingsNextRatingID($conn);
            $storedStars = $type === 'Report' ? 0.0 : (float) $stars;
            $storedDescription = $description === '' ? null : $description;
            $insertRating = mysqli_prepare($conn, 'INSERT INTO rating (ratingID, bookingID, stars, type, description, raterRole, status)
                                                   VALUES (?, ?, ?, ?, ?, \'Passenger\', NULL)');
            mysqli_stmt_bind_param($insertRating, 'ssdss', $ratingID, $bookingID, $storedStars, $type, $storedDescription);
            mysqli_stmt_execute($insertRating);
            mysqli_stmt_close($insertRating);
            mysqli_commit($conn);
            $transactionOpen = false;
            myBookingsFlash('success', $type === 'Report' ? 'Your report was sent to the team.' : 'Thanks for sharing your ride review.');
        } else {
            throw new DomainException('That action is not available.');
        }
    } catch (DomainException $e) {
        if ($transactionOpen) {
            mysqli_rollback($conn);
        }
        myBookingsFlash('error', $e->getMessage());
    } catch (Throwable $e) {
        if ($transactionOpen) {
            mysqli_rollback($conn);
        }
        myBookingsFlash('error', 'We could not complete that action. Please try again.');
    }

    myBookingsRedirect();
}

// Passenger bookings
$bookingSql = "SELECT b.bookingID, b.status, r.departureDate, r.arrivalLeavingTime, r.direction,
                      s.stationName, driverUser.name AS driverName, d.carPlateNumber,
                      COALESCE(d.preferredPrice,
                          ROUND(s.distance *
                              (SELECT fuelUseLPer100km FROM setting ORDER BY settingID LIMIT 1) / 100 *
                              (SELECT petrolPricePerLitre FROM setting ORDER BY settingID LIMIT 1), 2)
                      ) AS fee,
                      EXISTS (SELECT 1 FROM rating ownRating
                              WHERE ownRating.bookingID = b.bookingID AND ownRating.raterRole = 'Passenger') AS hasPassengerFeedback
               FROM booking b
               JOIN ride r ON r.rideID = b.rideID
               JOIN station s ON s.stationID = r.stationID
               JOIN user driverUser ON driverUser.userID = r.driverID
               JOIN driver d ON d.userID = r.driverID
               WHERE b.passengerID = ?
               ORDER BY r.departureDate, r.arrivalLeavingTime";
$bookingStmt = mysqli_prepare($conn, $bookingSql);
mysqli_stmt_bind_param($bookingStmt, 's', $userID);
mysqli_stmt_execute($bookingStmt);
$bookingResult = mysqli_stmt_get_result($bookingStmt);
$bookingGroups = ['upcoming' => [], 'pending' => [], 'completed' => [], 'declined' => []];
while ($booking = mysqli_fetch_assoc($bookingResult)) {
    $rideDateTime = $booking['departureDate'] . ' ' . $booking['arrivalLeavingTime'];
    if ($booking['status'] === 'Pending') {
        $group = 'pending';
    } elseif ($booking['status'] === 'Rejected') {
        $group = 'declined';
    } else {
        $group = $rideDateTime >= $nowDateTime ? 'upcoming' : 'completed';
    }
    $bookingGroups[$group][] = $booking;
}
mysqli_stmt_close($bookingStmt);
usort($bookingGroups['completed'], static fn(array $a, array $b): int => strcmp($b['departureDate'] . $b['arrivalLeavingTime'], $a['departureDate'] . $a['arrivalLeavingTime']));

// Loyal rides
$loyalSql = "SELECT l.loyalID, l.day, l.time, l.direction, l.status, driverUser.name AS driverName
             FROM loyal l
             JOIN user driverUser ON driverUser.userID = l.driverID
             WHERE l.passengerID = ?
             ORDER BY CASE l.status WHEN 'Ongoing' THEN 1 WHEN 'Pending' THEN 2 ELSE 3 END,
                      FIELD(l.day, 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'), l.time";
$loyalStmt = mysqli_prepare($conn, $loyalSql);
mysqli_stmt_bind_param($loyalStmt, 's', $userID);
mysqli_stmt_execute($loyalStmt);
$loyalResult = mysqli_stmt_get_result($loyalStmt);
$loyalRides = [];
while ($loyalRide = mysqli_fetch_assoc($loyalResult)) {
    $loyalRides[] = $loyalRide;
}
mysqli_stmt_close($loyalStmt);

$flash = $_SESSION['myBookingsFlash'] ?? null;
unset($_SESSION['myBookingsFlash']);
$e = static fn($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');

$renderBookingCard = static function (array $booking, string $group) use ($csrfToken, $e): void {
    $routeFrom = $booking['direction'] === 'To' ? $booking['stationName'] : 'APU';
    $routeTo = $booking['direction'] === 'To' ? 'APU' : $booking['stationName'];
    $rideStatus = match ($group) {
        'upcoming' => 'Confirmed',
        'pending' => 'Pending',
        'completed' => 'Completed',
        default => 'Declined',
    };
    ?>
    <article class="booking-card<?= $group === 'declined' ? ' is-declined' : '' ?>">
        <div class="booking-date" aria-label="<?= $e(date('l, j F Y', strtotime($booking['departureDate']))) ?>">
            <span><?= $e(date('D', strtotime($booking['departureDate']))) ?></span>
            <strong><?= $e(date('j', strtotime($booking['departureDate']))) ?></strong>
            <small><?= $e(date('M', strtotime($booking['departureDate']))) ?></small>
        </div>
        <div class="booking-info">
            <div class="booking-time-row">
                <strong><?= $e(date('g:i A', strtotime($booking['arrivalLeavingTime']))) ?></strong>
                <span><?= $booking['direction'] === 'To' ? 'Heading to campus' : 'Leaving campus' ?></span>
            </div>
            <div class="booking-route" aria-label="Route from <?= $e($routeFrom) ?> to <?= $e($routeTo) ?>">
                <strong><?= $e($routeFrom) ?></strong><span aria-hidden="true">&#8594;</span><strong><?= $e($routeTo) ?></strong>
            </div>
            <div class="booking-meta">
                <span>Driver <strong><?= $e($booking['driverName']) ?></strong></span>
                <span>Fee per seat <strong>RM <?= number_format((float) $booking['fee'], 2) ?></strong></span>
                <?php if (!empty($booking['carPlateNumber'])): ?><span>Car <strong><?= $e($booking['carPlateNumber']) ?></strong></span><?php endif; ?>
            </div>
        </div>
        <div class="booking-actions">
            <span class="booking-status status-<?= $e(strtolower($group)) ?>"><?= $e($rideStatus) ?></span>
            <?php if (in_array($group, ['upcoming', 'pending'], true)): ?>
                <form method="post" data-confirm-cancel="booking">
                    <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>">
                    <input type="hidden" name="action" value="cancel_booking">
                    <input type="hidden" name="bookingID" value="<?= $e($booking['bookingID']) ?>">
                    <button class="nav-btn booking-cancel" type="submit">Cancel</button>
                </form>
            <?php elseif ($group === 'completed' && empty($booking['hasPassengerFeedback'])): ?>
                <button class="nav-btn booking-review" type="button" data-open-rating data-booking-id="<?= $e($booking['bookingID']) ?>">Feedback</button>
            <?php elseif ($group === 'completed'): ?>
                <span class="feedback-sent">Feedback sent</span>
            <?php endif; ?>
        </div>
    </article>
    <?php
};

include '../includes/head.php';
include '../includes/header.php';
?>

<main class="role-main my-bookings-page">
    <section class="bookings-heading">
        <div>
            <p class="bookings-eyebrow">YOUR CPU RIDE DESK</p>
            <h1 class="bookings-title">My Bookings</h1>
            <p class="bookings-intro">Keep your campus rides, requests, and weekly plans in one place.</p>
        </div>
    </section>

    <?php if ($flash): ?>
        <p class="booking-flash is-<?= $e($flash['type']) ?>" role="status"><?= $e($flash['message']) ?></p>
    <?php endif; ?>

    <section class="booking-overview" aria-label="Booking overview">
        <div class="overview-note"><span class="overview-mark" aria-hidden="true">&#10022;</span><div><p class="bookings-eyebrow">A QUICK LOOK</p><h2>Your next chapter on the road</h2></div></div>
        <div class="overview-stats">
            <div><strong><?= count($bookingGroups['upcoming']) ?></strong><span>Upcoming</span></div>
            <div><strong><?= count($bookingGroups['pending']) ?></strong><span>Awaiting</span></div>
            <div><strong><?= count($bookingGroups['completed']) ?></strong><span>Completed</span></div>
        </div>
    </section>

    <section class="booking-section" aria-labelledby="booking-list-title">
        <div class="section-heading">
            <div><p class="bookings-eyebrow">YOUR TRIPS</p><h2 id="booking-list-title">Every ride, all together</h2></div>
            <span class="section-side-note">Your bookings at a glance</span>
        </div>

        <div class="booking-tabs" role="tablist" aria-label="Filter bookings">
            <button class="nav-btn booking-tab is-active" id="tab-upcoming" type="button" role="tab" aria-selected="true" aria-controls="panel-upcoming" data-booking-tab="upcoming">Upcoming</button>
            <button class="nav-btn booking-tab" id="tab-pending" type="button" role="tab" aria-selected="false" aria-controls="panel-pending" tabindex="-1" data-booking-tab="pending">Pending</button>
            <button class="nav-btn booking-tab" id="tab-completed" type="button" role="tab" aria-selected="false" aria-controls="panel-completed" tabindex="-1" data-booking-tab="completed">Completed</button>
            <button class="nav-btn booking-tab" id="tab-declined" type="button" role="tab" aria-selected="false" aria-controls="panel-declined" tabindex="-1" data-booking-tab="declined">Declined</button>
        </div>

        <?php
        $tabCopy = [
            'upcoming' => ['Upcoming rides', 'Confirmed rides that are still ahead of you.'],
            'pending' => ['Waiting for a driver', 'Requests stay here until the driver responds.'],
            'completed' => ['Ride memories', 'Completed rides can be reviewed or reported here.'],
            'declined' => ['Request updates', 'Requests the driver could not accept.'],
        ];
        foreach ($tabCopy as $group => [$panelTitle, $panelDescription]):
        ?>
            <div class="booking-panel" id="panel-<?= $e($group) ?>" role="tabpanel" aria-labelledby="tab-<?= $e($group) ?>" data-booking-panel="<?= $e($group) ?>"<?= $group !== 'upcoming' ? ' hidden' : '' ?>>
                <div class="panel-heading"><div><h3><?= $e($panelTitle) ?> <span class="panel-count"><?= count($bookingGroups[$group]) ?></span></h3><p><?= $e($panelDescription) ?></p></div></div>
                <?php if ($bookingGroups[$group]): ?>
                    <div class="booking-list"><?php foreach ($bookingGroups[$group] as $booking) { $renderBookingCard($booking, $group); } ?></div>
                <?php else: ?>
                    <div class="booking-empty">
                        <span class="empty-route" aria-hidden="true"><i></i><b>&#8594;</b><i></i></span>
                        <h3><?= $group === 'upcoming' ? 'Your next ride starts here' : 'Nothing to show just yet' ?></h3>
                        <p><?= $group === 'upcoming' ? 'Find an available seat and add a little more ease to your campus commute.' : 'When you have a ride in this section, it will appear here.' ?></p>
                        <?php if ($group === 'upcoming'): ?><a href="find-ride.php" class="nav-btn">Browse available rides <span aria-hidden="true">&#8594;</span></a><?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </section>

    <section class="loyal-section" aria-labelledby="loyal-title">
        <div class="section-heading loyal-heading">
            <div><p class="bookings-eyebrow">THE REGULAR ROUTE</p><h2 id="loyal-title">Loyal rides</h2><p class="loyal-intro">Your recurring plans with a familiar driver.</p></div>
            <span class="loyal-count"><?= count(array_filter($loyalRides, static fn(array $ride): bool => $ride['status'] !== 'Cancelled')) ?> active</span>
        </div>
        <?php if ($loyalRides): ?>
            <div class="loyal-list">
                <?php foreach ($loyalRides as $loyalRide):
                    $loyalFrom = $loyalRide['direction'] === 'To' ? 'Your station' : 'APU';
                    $loyalTo = $loyalRide['direction'] === 'To' ? 'APU' : 'Your station';
                ?>
                    <article class="loyal-card<?= $loyalRide['status'] === 'Cancelled' ? ' is-cancelled' : '' ?>">
                        <div class="loyal-icon" aria-hidden="true">
                            <svg class="loyal-gem-icon" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M10.5 3 8 9l4 13 4-13-2.5-6" />
                                <path d="M17 3a2 2 0 0 1 1.6.8l3 4a2 2 0 0 1 .013 2.382l-7.99 10.986a2 2 0 0 1-3.247 0l-7.99-10.986A2 2 0 0 1 2.4 7.8l2.998-3.997A2 2 0 0 1 7 3z" />
                                <path d="M2 9h20" />
                            </svg>
                        </div>
                        <div class="loyal-info">
                            <div class="loyal-title-row"><h3><?= $e($loyalRide['day']) ?> <span>&middot;</span> <?= $e(date('g:i A', strtotime($loyalRide['time']))) ?></h3><span class="loyal-status status-<?= $e(strtolower($loyalRide['status'])) ?>"><?= $e($loyalRide['status']) ?></span></div>
                            <p><?= $e($loyalFrom) ?> <span class="loyal-arrow" aria-hidden="true">&#8594;</span> <?= $e($loyalTo) ?> <span class="loyal-driver">with <?= $e($loyalRide['driverName']) ?></span></p>
                        </div>
                        <?php if (in_array($loyalRide['status'], ['Pending', 'Ongoing'], true)): ?>
                            <form method="post" data-confirm-cancel="loyal">
                                <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>">
                                <input type="hidden" name="action" value="cancel_loyal">
                                <input type="hidden" name="loyalID" value="<?= $e($loyalRide['loyalID']) ?>">
                                <button class="nav-btn loyal-cancel" type="submit"><?= $loyalRide['status'] === 'Pending' ? 'Cancel request' : 'End loyal ride' ?></button>
                            </form>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="loyal-empty"><p>No loyal rides yet.</p><a href="find-ride.php">Find a ride to start a regular routine <span aria-hidden="true">&#8594;</span></a></div>
        <?php endif; ?>
    </section>
</main>

<dialog class="feedback-dialog" id="feedbackDialog" aria-labelledby="feedback-title">
    <form method="post" class="feedback-form" data-feedback-form>
        <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>">
        <input type="hidden" name="action" value="submit_rating">
        <input type="hidden" name="bookingID" id="feedbackBookingID">
        <div class="feedback-dialog-heading"><div><p class="bookings-eyebrow">CLOSE THE LOOP</p><h2 id="feedback-title">How was your ride?</h2></div><span class="feedback-spark" aria-hidden="true"><svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12.983 21.186a1 1 0 0 1-1.966 0 10 10 0 0 0-8.203-8.203 1 1 0 0 1 0-1.966 10 10 0 0 0 8.203-8.203 1 1 0 0 1 1.966 0 10 10 0 0 0 8.203 8.203 1 1 0 0 1 0 1.966 10 10 0 0 0-8.203 8.203" /></svg></span></div>
        <p class="feedback-intro">Your feedback helps keep every campus ride thoughtful and safe.</p>
        <fieldset class="feedback-type">
            <legend>Choose what you want to send</legend>
            <label><input type="radio" name="type" value="Review" checked data-feedback-type><span>Review</span></label>
            <label><input type="radio" name="type" value="Report" data-feedback-type><span>Report</span></label>
        </fieldset>
        <div class="star-field" data-star-field>
            <span class="field-label">Your rating</span>
            <div class="star-options" role="group" aria-label="Choose one to five stars">
                <?php for ($star = 1; $star <= 5; $star++): ?>
                    <label class="star-option" data-star-option>
                        <input type="radio" name="stars" value="<?= $star ?>" aria-label="<?= $star ?> <?= $star === 1 ? 'star' : 'stars' ?>">
                        <span aria-hidden="true">&#9733;</span>
                    </label>
                <?php endfor; ?>
            </div>
        </div>
        <p class="report-guidance" data-report-guidance hidden>Tell the campus team what happened. Reports are sent for review, not shown as public star ratings.</p>
        <label class="feedback-comment"><span data-description-label>Comment <small>(optional)</small></span><textarea name="description" rows="4" maxlength="150" placeholder="Share a little about the ride..." data-description></textarea><small class="character-count"><span data-character-count>0</span>/150</small></label>
        <div class="feedback-actions"><button class="nav-btn feedback-cancel" type="button" data-close-feedback>Maybe later</button><button class="nav-btn feedback-submit" type="submit">Send feedback <span aria-hidden="true">&#8594;</span></button></div>
    </form>
</dialog>

<?php include '../includes/footer.php'; ?>
