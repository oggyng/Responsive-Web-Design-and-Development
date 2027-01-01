<?php
// =====================================================================
// passenger/dashboard.php 
// =====================================================================
date_default_timezone_set('Asia/Kuala_Lumpur');

$requiredRole = 'Passenger';
$pageTitle    = 'Dashboard';
$activePage   = 'dashboard';
$extraCss     = ['passenger/dashboard.css'];
$extraJs      = ['passenger/dashboard.js'];

require '../includes/auth.php';
include '../dbconn.php';

$userID       = $_SESSION['userID'];
$fullName     = $_SESSION['name'] ?? 'Passenger';
$nowDateTime  = date('Y-m-d H:i:s');
$windowOpen   = date('N') <= 6;
$hour         = (int) date('G');
$greeting     = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');

// Upcoming confirmed or pending booking 
$rideSql = "SELECT r.departureDate, r.arrivalLeavingTime, r.direction,
                   s.stationName, u.name AS driverName, b.status
            FROM booking b
            JOIN ride r ON r.rideID = b.rideID
            JOIN station s ON s.stationID = r.stationID
            JOIN user u ON u.userID = r.driverID
            WHERE b.passengerID = ?
              AND b.status IN ('Confirmed', 'Pending')
              AND CONCAT(r.departureDate, ' ', r.arrivalLeavingTime) >= ?
            ORDER BY r.departureDate, r.arrivalLeavingTime
            LIMIT 1";
$rideStmt = mysqli_prepare($conn, $rideSql);
mysqli_stmt_bind_param($rideStmt, 'ss', $userID, $nowDateTime);
mysqli_stmt_execute($rideStmt);
$ride = mysqli_fetch_assoc(mysqli_stmt_get_result($rideStmt));
mysqli_stmt_close($rideStmt);

if ($ride) {
    $from = $ride['direction'] === 'To' ? $ride['stationName'] : 'APU';
    $to   = $ride['direction'] === 'To' ? 'APU' : $ride['stationName'];
}

// Personal monthly ride and CO2 comparisons 
$monthStart     = date('Y-m-01');
$nextMonthStart = date('Y-m-01', strtotime('first day of next month'));
$previousStart  = date('Y-m-01', strtotime('first day of last month'));

$statsSql = "SELECT
                SUM(CASE WHEN r.departureDate >= ? AND r.departureDate < ? THEN 1 ELSE 0 END) AS ridesThisMonth,
                SUM(CASE WHEN r.departureDate >= ? AND r.departureDate < ? THEN 1 ELSE 0 END) AS ridesLastMonth,
                SUM(CASE WHEN r.departureDate >= ? AND r.departureDate < ? THEN s.distance * COALESCE((SELECT co2KgPerKm FROM setting ORDER BY settingID LIMIT 1), 0) ELSE 0 END) AS co2ThisMonth,
                SUM(CASE WHEN r.departureDate >= ? AND r.departureDate < ? THEN s.distance * COALESCE((SELECT co2KgPerKm FROM setting ORDER BY settingID LIMIT 1), 0) ELSE 0 END) AS co2LastMonth
            FROM booking b
            JOIN ride r ON r.rideID = b.rideID
            JOIN station s ON s.stationID = r.stationID
            WHERE b.passengerID = ?
              AND b.status = 'Confirmed'
              AND CONCAT(r.departureDate, ' ', r.arrivalLeavingTime) < ?";
$statsStmt = mysqli_prepare($conn, $statsSql);
mysqli_stmt_bind_param(
    $statsStmt,
    'ssssssssss',
    $monthStart, $nextMonthStart,
    $previousStart, $monthStart,
    $monthStart, $nextMonthStart,
    $previousStart, $monthStart,
    $userID, $nowDateTime
);
mysqli_stmt_execute($statsStmt);
$monthlyStats = mysqli_fetch_assoc(mysqli_stmt_get_result($statsStmt)) ?: [];
mysqli_stmt_close($statsStmt);

$ridesThisMonth = (int) ($monthlyStats['ridesThisMonth'] ?? 0);
$ridesLastMonth = (int) ($monthlyStats['ridesLastMonth'] ?? 0);
$co2ThisMonth   = (float) ($monthlyStats['co2ThisMonth'] ?? 0);
$co2LastMonth   = (float) ($monthlyStats['co2LastMonth'] ?? 0);

// Badges earned by this passenger
$badgeSql = "SELECT
                SUM(CASE WHEN achievedDate >= ? AND achievedDate < ? THEN 1 ELSE 0 END) AS badgesThisMonth,
                SUM(CASE WHEN achievedDate >= ? AND achievedDate < ? THEN 1 ELSE 0 END) AS badgesLastMonth,
                COUNT(*) AS badgesEarned
            FROM user_badge
            JOIN badge ON badge.badgeID = user_badge.badgeID
            WHERE userID = ?
              AND badge.role IN ('All', 'Passenger')";
$badgeStmt = mysqli_prepare($conn, $badgeSql);
mysqli_stmt_bind_param($badgeStmt, 'sssss', $monthStart, $nextMonthStart, $previousStart, $monthStart, $userID);
mysqli_stmt_execute($badgeStmt);
$badgeStats = mysqli_fetch_assoc(mysqli_stmt_get_result($badgeStmt)) ?: [];
mysqli_stmt_close($badgeStmt);

$badgesThisMonth = (int) ($badgeStats['badgesThisMonth'] ?? 0);
$badgesLastMonth = (int) ($badgeStats['badgesLastMonth'] ?? 0);
$badgesEarned    = (int) ($badgeStats['badgesEarned'] ?? 0);

$availableStmt = mysqli_prepare($conn, "SELECT COUNT(*) AS total FROM badge WHERE role IN ('All', 'Passenger')");
mysqli_stmt_execute($availableStmt);
$availableBadges = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($availableStmt))['total'] ?? 0);
mysqli_stmt_close($availableStmt);

// The rings show this month's share of the combined current/previous-month total.
$sharePct = static function (float $current, float $previous): int {
    $total = $current + $previous;
    return $total > 0 ? (int) round(($current / $total) * 100) : 0;
};
$ridesPct  = $sharePct((float) $ridesThisMonth, (float) $ridesLastMonth);
$co2Pct    = $sharePct($co2ThisMonth, $co2LastMonth);
$badgesPct = $sharePct((float) $badgesThisMonth, (float) $badgesLastMonth);

// Active campus challenge 
$challengeSql = "SELECT challengeID, name, description, target, startDate, endDate
                 FROM challenge
                 WHERE startDate <= ? AND endDate >= ?
                 ORDER BY startDate DESC
                 LIMIT 1";
$challengeStmt = mysqli_prepare($conn, $challengeSql);
mysqli_stmt_bind_param($challengeStmt, 'ss', $nowDateTime, $nowDateTime);
mysqli_stmt_execute($challengeStmt);
$challenge = mysqli_fetch_assoc(mysqli_stmt_get_result($challengeStmt));
mysqli_stmt_close($challengeStmt);

$challengeJoined = false;
$participants = 0;
$challengeProgress = 0.0;
$challengePct = 0;
if ($challenge) {
    $memberStmt = mysqli_prepare($conn, 'SELECT 1 FROM challenger WHERE challengeID = ? AND userID = ? LIMIT 1');
    mysqli_stmt_bind_param($memberStmt, 'ss', $challenge['challengeID'], $userID);
    mysqli_stmt_execute($memberStmt);
    $challengeJoined = (bool) mysqli_fetch_assoc(mysqli_stmt_get_result($memberStmt));
    mysqli_stmt_close($memberStmt);

    // how many people joined this challenge
    $countStmt = mysqli_prepare($conn, 'SELECT COUNT(*) AS n FROM challenger WHERE challengeID = ?');
    mysqli_stmt_bind_param($countStmt, 's', $challenge['challengeID']);
    mysqli_stmt_execute($countStmt);
    $participants = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($countStmt))['n'] ?? 0);
    mysqli_stmt_close($countStmt);

    // EXISTS counts a confirmed booking once even if both sides joined the challenge.
    $progressSql = "SELECT COALESCE(SUM(s.distance * COALESCE((SELECT co2KgPerKm FROM setting ORDER BY settingID LIMIT 1), 0)), 0) AS co2Progress
                    FROM booking b
                    JOIN ride r ON r.rideID = b.rideID
                    JOIN station s ON s.stationID = r.stationID
                    WHERE b.status = 'Confirmed'
                      AND CONCAT(r.departureDate, ' ', r.arrivalLeavingTime) >= ?
                      AND CONCAT(r.departureDate, ' ', r.arrivalLeavingTime) <= ?
                      AND CONCAT(r.departureDate, ' ', r.arrivalLeavingTime) < ?
                      AND (
                          EXISTS (SELECT 1 FROM challenger c WHERE c.challengeID = ? AND c.userID = b.passengerID)
                          OR EXISTS (SELECT 1 FROM challenger c WHERE c.challengeID = ? AND c.userID = r.driverID)
                      )";
    $progressStmt = mysqli_prepare($conn, $progressSql);
    mysqli_stmt_bind_param($progressStmt, 'sssss', $challenge['startDate'], $challenge['endDate'], $nowDateTime, $challenge['challengeID'], $challenge['challengeID']);
    mysqli_stmt_execute($progressStmt);
    $challengeProgress = (float) (mysqli_fetch_assoc(mysqli_stmt_get_result($progressStmt))['co2Progress'] ?? 0);
    mysqli_stmt_close($progressStmt);

    $challengePct = (int) min(100, round(($challengeProgress / max(1, (float) $challenge['target'])) * 100));
}

// Latest relevant notices
$noticeSql = "SELECT notificationID, topic, description, publishedDate
              FROM notification
              WHERE target IN ('All', 'Passenger') OR userID = ?
              ORDER BY publishedDate DESC, notificationID DESC
              LIMIT 3";
$noticeStmt = mysqli_prepare($conn, $noticeSql);
mysqli_stmt_bind_param($noticeStmt, 's', $userID);
mysqli_stmt_execute($noticeStmt);
$noticeResult = mysqli_stmt_get_result($noticeStmt);
$notices = [];
while ($notice = mysqli_fetch_assoc($noticeResult)) {
    $notices[] = $notice;
}
mysqli_stmt_close($noticeStmt);

include '../includes/head.php';
include '../includes/header.php';
?>

<main class="role-main dash">
    <section class="dash-welcome">
        <div class="welcome-text">
            <p class="dash-eyebrow">CPU PASSENGER DASHBOARD</p>
            <h1 class="section-title dash-title"><?= htmlspecialchars($greeting) ?>, <?= htmlspecialchars($fullName) ?></h1>
            <p class="dash-intro">A little less traffic, a little more time for you.</p>
            <?php if ($windowOpen): ?>
                <p class="window-pill is-open"><span class="dot"></span>Booking window is open until Saturday, 11:59 PM</p>
            <?php else: ?>
                <p class="window-pill"><span class="dot"></span>Next week's booking opens Monday</p>
            <?php endif; ?>
        </div>
    </section>

    <?php if ($ride): ?>
        <section class="ticket" aria-labelledby="upcoming-title">
            <div class="ticket-main">
                <div class="ticket-topline">
                    <p class="ticket-kicker">YOUR NEXT JOURNEY</p>
                    <span class="pill pill-<?= htmlspecialchars(strtolower($ride['status'])) ?>"><?= htmlspecialchars($ride['status']) ?></span>
                </div>
                <div class="ticket-when">
                    <h2 class="ticket-date" id="upcoming-title"><?= htmlspecialchars(date('D, j M Y', strtotime($ride['departureDate']))) ?></h2>
                    <span class="ticket-time"><?= htmlspecialchars(date('g:i A', strtotime($ride['arrivalLeavingTime']))) ?></span>
                </div>
                <div class="route" aria-label="Route from <?= htmlspecialchars($from) ?> to <?= htmlspecialchars($to) ?>">
                    <div class="route-stop">
                        <span class="route-label">PICK UP</span>
                        <span class="route-name"><?= htmlspecialchars($from) ?></span>
                    </div>
                    <span class="route-connector">to</span>
                    <div class="route-stop route-stop-end">
                        <span class="route-label">DROP OFF</span>
                        <span class="route-name"><?= htmlspecialchars($to) ?></span>
                    </div>
                </div>
            </div>
            <div class="ticket-stub">
                <div class="driver-block">
                    <span class="stub-label">RIDING WITH</span>
                    <span class="stub-value"><?= htmlspecialchars($ride['driverName']) ?></span>
                </div>
                <a class="nav-btn" href="my-bookings.php">View booking</a>
            </div>
        </section>
    <?php else: ?>
        <section class="ticket ride-empty" aria-labelledby="upcoming-title">
            <div class="ticket-main empty-ride-main">
                <p class="ticket-kicker">YOUR NEXT JOURNEY</p>
                <h2 class="card-title" id="upcoming-title">No ride on your calendar yet</h2>
                <p class="empty-copy">Find a seat for next week and make the campus commute a little greener.</p>
                <a class="nav-btn" href="find-ride.php">Browse available rides</a>
            </div>
        </section>
    <?php endif; ?>

    <section class="dash-card stats" aria-labelledby="stats-title">
        <div class="card-head stats-heading">
            <div>
                <p class="card-kicker">SMALL STEPS ADD UP</p>
                <h2 class="card-title" id="stats-title">Statistics</h2>
            </div>
            <a class="card-link" href="challenges.php">See badges <span aria-hidden="true">↗</span></a>
        </div>
        <div class="stats-row">
            <article class="stat">
                <div class="ring ring-green" style="--pct: <?= $ridesPct ?>" role="img" aria-label="<?= $ridesThisMonth ?> rides this month compared with <?= $ridesLastMonth ?> last month">
                    <span class="ring-num"><span data-count="<?= $ridesThisMonth ?>"><?= $ridesThisMonth ?></span></span>
                </div>
                <h3 class="stat-label">Rides</h3>
                <p class="stat-detail">This month <span>·</span> <?= $ridesLastMonth ?> last month</p>
            </article>
            <article class="stat">
                <div class="ring ring-leaf" style="--pct: <?= $co2Pct ?>" role="img" aria-label="<?= number_format($co2ThisMonth, 1) ?> kilograms CO2 saved this month compared with <?= number_format($co2LastMonth, 1) ?> last month">
                    <span class="ring-num"><span data-count="<?= round($co2ThisMonth, 1) ?>" data-decimals="1"><?= number_format($co2ThisMonth, 1) ?></span><small>kg</small></span>
                </div>
                <h3 class="stat-label">CO₂ saved</h3>
                <p class="stat-detail">This month <span>·</span> <?= number_format($co2LastMonth, 1) ?> kg last month</p>
            </article>
            <article class="stat">
                <div class="ring ring-sun" style="--pct: <?= $badgesPct ?>" role="img" aria-label="<?= $badgesThisMonth ?> badges earned this month compared with <?= $badgesLastMonth ?> last month">
                    <span class="ring-num"><span data-count="<?= $badgesThisMonth ?>"><?= $badgesThisMonth ?></span></span>
                </div>
                <h3 class="stat-label">Badges</h3>
                <p class="stat-detail"><?= $badgesEarned ?> of <?= $availableBadges ?> collected</p>
            </article>
        </div>
        <p class="stats-footnote">Each ring shows this month’s share of the last two months. Completed rides and confirmed bookings only.</p>
    </section>

    <section class="dash-card challenge" aria-labelledby="challenge-title">
        <div class="card-head">
            <div>
                <p class="card-kicker">CAMPUS, TOGETHER</p>
                <h2 class="card-title" id="challenge-title">Green challenge</h2>
            </div>
        </div>
        <?php if ($challenge): ?>
            <div class="challenge-copy">
                <h3 class="challenge-name"><?= htmlspecialchars($challenge['name']) ?></h3>
                <p class="challenge-desc"><?= htmlspecialchars($challenge['description']) ?></p>
            </div>
            <div class="challenge-progress-block">
                <div class="progress-meta"><span><span data-count="<?= round($challengeProgress, 1) ?>" data-decimals="1"><?= number_format($challengeProgress, 1) ?></span> kg saved</span><span>Goal <?= number_format((float) $challenge['target'], 0) ?> kg</span></div>
                <div class="progress" role="progressbar" aria-label="Challenge CO2 progress" aria-valuemin="0" aria-valuemax="<?= (int) $challenge['target'] ?>" aria-valuenow="<?= min((float) $challenge['target'], $challengeProgress) ?>">
                    <div class="progress-fill" style="width: <?= $challengePct ?>%"></div>
                </div>
                <p class="challenge-dates"><?= $participants ?> joined <span aria-hidden="true">·</span> <?= htmlspecialchars(date('j M', strtotime($challenge['startDate']))) ?> – <?= htmlspecialchars(date('j M Y', strtotime($challenge['endDate']))) ?></p>
            </div>
            <?php if ($challengeJoined): ?>
                <p class="joined-note"><span aria-hidden="true">✓</span> You’re in! Your confirmed rides add to the shared goal.</p>
            <?php else: ?>
                <p class="challenge-join-copy">Join in and let your confirmed rides count toward the campus goal.</p>
                <a class="nav-btn challenge-join" href="challenges.php">Join this challenge <span aria-hidden="true">→</span></a>
            <?php endif; ?>
        <?php else: ?>
            <div class="empty challenge-empty">
                <p>No campus challenge is running right now.</p>
                <a class="card-link" href="challenges.php">Explore past challenges <span aria-hidden="true">→</span></a>
            </div>
        <?php endif; ?>
    </section>

    <section class="dash-card notifs" aria-labelledby="notices-title">
        <div class="card-head">
            <div>
                <p class="card-kicker">FRESH FROM CPU</p>
                <h2 class="card-title" id="notices-title">Latest notices</h2>
            </div>
            <a class="card-link" href="../sharedPages/notifications.php">All notices <span aria-hidden="true">↗</span></a>
        </div>
        <?php if ($notices): ?>
            <ul class="notif-list">
                <?php foreach ($notices as $notice): ?>
                    <li class="notif-item">
                        <span class="notif-mark" aria-hidden="true"></span>
                        <div class="notif-content">
                            <h3 class="notif-topic"><?= htmlspecialchars($notice['topic']) ?></h3>
                            <p class="notif-desc"><?= htmlspecialchars($notice['description']) ?></p>
                        </div>
                        <time class="notif-date" datetime="<?= htmlspecialchars($notice['publishedDate']) ?>"><?= htmlspecialchars(date('j M', strtotime($notice['publishedDate']))) ?></time>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <p class="empty empty-notices">You’re all caught up. New updates will show up here.</p>
        <?php endif; ?>
    </section>
</main>

<?php include '../includes/footer.php'; ?>
