<?php
    date_default_timezone_set('Asia/Kuala_Lumpur');

    $requiredRole = 'Analytic';
    $pageTitle    = 'Dashboard';
    $activePage   = 'dashboard';
    $extraCss     = ['analytic/analytic.css'];

    require_once '../includes/auth.php';
    require_once '../dbconn.php';

    $userID = $_SESSION['userID'];

    // Month date boundaries for "vs last month" comparison
    $thisMonthStart = date('Y-m-01');
    $nextMonthStart = date('Y-m-01', strtotime('first day of next month'));
    $lastMonthStart = date('Y-m-01', strtotime('first day of last month'));

    // 1. Statistics: CO2 saved & completed rides (this month vs last month)
    // Rule R20: Confirmed bookings on rides whose date & time have already passed
    $stmtStats = mysqli_prepare($conn, "
        SELECT
            COUNT(DISTINCT CASE WHEN r.departureDate >= ? AND r.departureDate < ? THEN r.rideID END) AS ridesThisMonth,
            COUNT(DISTINCT CASE WHEN r.departureDate >= ? AND r.departureDate < ? THEN r.rideID END) AS ridesLastMonth,
            ROUND(COALESCE(SUM(CASE WHEN r.departureDate >= ? AND r.departureDate < ? THEN s.distance * st.co2KgPerKm ELSE 0 END), 0), 2) AS co2ThisMonth,
            ROUND(COALESCE(SUM(CASE WHEN r.departureDate >= ? AND r.departureDate < ? THEN s.distance * st.co2KgPerKm ELSE 0 END), 0), 2) AS co2LastMonth
        FROM booking b
        JOIN ride r ON r.rideID = b.rideID
        JOIN station s ON s.stationID = r.stationID
        JOIN setting st ON st.settingID = 'SET01'
        WHERE b.status = 'Confirmed'
          AND TIMESTAMP(r.departureDate, r.arrivalLeavingTime) <= NOW()
    ");
    mysqli_stmt_bind_param(
        $stmtStats,
        'ssssssss',
        $thisMonthStart, $nextMonthStart,
        $lastMonthStart, $thisMonthStart,
        $thisMonthStart, $nextMonthStart,
        $lastMonthStart, $thisMonthStart
    );
    mysqli_stmt_execute($stmtStats);
    $stats = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtStats));
    mysqli_stmt_close($stmtStats);

    $ridesThisMonth = (int) ($stats['ridesThisMonth'] ?? 0);
    $ridesLastMonth = (int) ($stats['ridesLastMonth'] ?? 0);
    $co2ThisMonth   = (float) ($stats['co2ThisMonth'] ?? 0);
    $co2LastMonth   = (float) ($stats['co2LastMonth'] ?? 0);

    // Percentage share of this month out of (this month + last month)
    if (($co2ThisMonth + $co2LastMonth) > 0) {
        $co2Pct = (int) round(($co2ThisMonth / ($co2ThisMonth + $co2LastMonth)) * 100);
    } else {
        $co2Pct = 0;
    }

    if (($ridesThisMonth + $ridesLastMonth) > 0) {
        $ridesPct = (int) round(($ridesThisMonth / ($ridesThisMonth + $ridesLastMonth)) * 100);
    } else {
        $ridesPct = 0;
    }

    // 2. Current running challenge (Rule R21 & R22)
    $queryChallenge = "SELECT challengeID, name, description, target, startDate, endDate
                       FROM challenge
                       WHERE NOW() BETWEEN startDate AND endDate
                       ORDER BY startDate DESC
                       LIMIT 1";
    $resultChallenge = mysqli_query($conn, $queryChallenge);
    $currentChallenge = mysqli_fetch_assoc($resultChallenge);

    $challengeCO2 = 0;
    $challengeParticipants = 0;
    $challengePct = 0;

    if ($currentChallenge) {
        $cid   = $currentChallenge['challengeID'];
        $start = $currentChallenge['startDate'];
        $end   = $currentChallenge['endDate'];

        // Count participants who joined
        $stmtPart = mysqli_prepare($conn, "SELECT COUNT(challengerID) AS total FROM challenger WHERE challengeID = ?");
        mysqli_stmt_bind_param($stmtPart, 's', $cid);
        mysqli_stmt_execute($stmtPart);
        $challengeParticipants = (int) mysqli_fetch_assoc(mysqli_stmt_get_result($stmtPart))['total'];
        mysqli_stmt_close($stmtPart);

        // Rule R22: Count each confirmed booking once if passenger OR driver joined
        $stmtProg = mysqli_prepare($conn, "
            SELECT ROUND(COALESCE(SUM(s.distance * st.co2KgPerKm), 0), 2) AS totalCO2
            FROM booking b
            JOIN ride r ON r.rideID = b.rideID
            JOIN station s ON s.stationID = r.stationID
            JOIN setting st ON st.settingID = 'SET01'
            WHERE b.status = 'Confirmed'
              AND TIMESTAMP(r.departureDate, r.arrivalLeavingTime) BETWEEN ? AND ?
              AND TIMESTAMP(r.departureDate, r.arrivalLeavingTime) <= NOW()
              AND (
                  EXISTS (SELECT 1 FROM challenger ch WHERE ch.challengeID = ? AND ch.userID = b.passengerID)
                  OR EXISTS (SELECT 1 FROM challenger ch WHERE ch.challengeID = ? AND ch.userID = r.driverID)
              )
        ");
        mysqli_stmt_bind_param($stmtProg, 'ssss', $start, $end, $cid, $cid);
        mysqli_stmt_execute($stmtProg);
        $challengeCO2 = (float) mysqli_fetch_assoc(mysqli_stmt_get_result($stmtProg))['totalCO2'];
        mysqli_stmt_close($stmtProg);

        if ($currentChallenge['target'] > 0) {
            $challengePct = (int) min(100, round(($challengeCO2 / $currentChallenge['target']) * 100));
        }
    }

    // 3. Top stations (completed rides with confirmed bookings)
    $queryStations = "SELECT s.stationName,
                             COUNT(DISTINCT r.rideID) AS totalRides,
                             COUNT(b.bookingID) AS totalBookings,
                             ROUND(COALESCE(SUM(s.distance * st.co2KgPerKm), 0), 2) AS totalCO2
                      FROM station s
                      JOIN ride r ON r.stationID = s.stationID
                      JOIN booking b ON b.rideID = r.rideID AND b.status = 'Confirmed'
                      JOIN setting st ON st.settingID = 'SET01'
                      WHERE TIMESTAMP(r.departureDate, r.arrivalLeavingTime) <= NOW()
                      GROUP BY s.stationID, s.stationName
                      ORDER BY totalRides DESC, totalCO2 DESC
                      LIMIT 6";
    $resultStations = mysqli_query($conn, $queryStations);
    $topStations = [];
    $maxStationRides = 1;
    $maxStationCO2 = 1;
    while ($row = mysqli_fetch_assoc($resultStations)) {
        $row['totalRides'] = (int) $row['totalRides'];
        $row['totalBookings'] = (int) $row['totalBookings'];
        $row['totalCO2'] = (float) $row['totalCO2'];
        if ($row['totalRides'] > $maxStationRides) {
            $maxStationRides = $row['totalRides'];
        }
        if ($row['totalCO2'] > $maxStationCO2) {
            $maxStationCO2 = $row['totalCO2'];
        }
        $topStations[] = $row;
    }

    // 4. Latest 3 notifications for Analytic
    $stmtNoti = mysqli_prepare($conn, "
        SELECT notificationID, topic, description, publishedDate
        FROM notification
        WHERE userID = ? OR target = 'All' OR target = 'Analytic'
        ORDER BY publishedDate DESC, notificationID DESC
        LIMIT 3
    ");
    mysqli_stmt_bind_param($stmtNoti, 's', $userID);
    mysqli_stmt_execute($stmtNoti);
    $resultNoti = mysqli_stmt_get_result($stmtNoti);
    $notifications = [];
    while ($row = mysqli_fetch_assoc($resultNoti)) {
        $notifications[] = $row;
    }
    mysqli_stmt_close($stmtNoti);

    include '../includes/head.php';
    include '../includes/header.php';
?>

<main class="role-main">
    <div class="pageContainer">
        <h1>Dashboard</h1>
        <p class="pageDesc">Monitor campus carpooling sustainability, challenges, and station activity</p>

        <!-- Statistics Card -->
        <div class="contentContainer">
            <h2>Statistics</h2>
            <div class="stats-row">
                <div class="stat">
                    <div class="ring ring-green" style="--pct: <?= $co2Pct ?>" role="img" aria-label="CO2 saved vs last month <?= $co2Pct ?> percent">
                        <span class="ring-num"><?= $co2Pct ?>%</span>
                    </div>
                    <h3 class="stat-label">CO2 saved vs last month</h3>
                    <p class="stat-detail"><?= number_format($co2ThisMonth, 1) ?> kg this month &middot; <?= number_format($co2LastMonth, 1) ?> kg last month</p>
                </div>

                <div class="stat">
                    <div class="ring ring-leaf" style="--pct: <?= $ridesPct ?>" role="img" aria-label="Rides vs last month <?= $ridesPct ?> percent">
                        <span class="ring-num"><?= $ridesPct ?>%</span>
                    </div>
                    <h3 class="stat-label">Rides vs last month</h3>
                    <p class="stat-detail"><?= $ridesThisMonth ?> this month &middot; <?= $ridesLastMonth ?> last month</p>
                </div>

                <div class="stat">
                    <div class="ring ring-sun" style="--pct: <?= $challengePct ?>" role="img" aria-label="Challenge progress <?= $challengePct ?> percent">
                        <span class="ring-num"><?= $challengePct ?>%</span>
                    </div>
                    <h3 class="stat-label">Challenge progress</h3>
                    <?php if ($currentChallenge): ?>
                        <p class="stat-detail"><?= number_format($challengeCO2, 1) ?> / <?= (int) $currentChallenge['target'] ?> kg</p>
                    <?php else: ?>
                        <p class="stat-detail">No active challenge</p>
                    <?php endif; ?>
                </div>
            </div>
            <p class="stats-footnote">Monthly rings show this month's share compared with last month. Completed rides only.</p>
        </div>

        <!-- Current Challenge Card -->
        <div class="contentContainer">
            <h2>Current challenge</h2>
            <?php if ($currentChallenge): ?>
                <?php
                    $cName = htmlspecialchars($currentChallenge['name']);
                    $cDesc = htmlspecialchars($currentChallenge['description']);
                    $cEnd  = date_format(date_create($currentChallenge['endDate']), 'd/m/Y');
                ?>
                <div class="challengeBox">
                    <h4><?= $cName ?></h4>
                    <p class="challengeDesc"><?= $cDesc ?></p>
                    <div class="infoRow">
                        <span>Total CO2 saved (all participants)</span>
                        <b><?= number_format($challengeCO2, 2) ?> / <?= (int) $currentChallenge['target'] ?> kg</b>
                    </div>
                    <progress value="<?= $challengeCO2 ?>" max="<?= (int) $currentChallenge['target'] ?>"></progress>
                    <div class="infoRow">
                        <span>Participants</span>
                        <b><?= $challengeParticipants ?></b>
                    </div>
                    <div class="infoRow">
                        <span>Ends</span>
                        <b><?= $cEnd ?></b>
                    </div>
                    <a href="challenges.php" class="outlineFullBtn">View challenge</a>
                </div>
            <?php else: ?>
                <p class="emptyNote">No challenge is running right now.</p>
                <a href="challenges.php" class="outlineFullBtn">Create a challenge</a>
            <?php endif; ?>
        </div>

        <!-- Top Stations Bar Chart Card -->
        <div class="contentContainer">
            <div class="chartHeader">
                <h2>Top stations</h2>
                <?php if (count($topStations) > 0): ?>
                    <div class="metricToggle" role="group" aria-label="Chart metric">
                        <button type="button" class="metricBtn active" id="btnShowRides" onclick="switchStationMetric('rides')">Rides</button>
                        <button type="button" class="metricBtn" id="btnShowCO2" onclick="switchStationMetric('co2')">CO2 (kg)</button>
                    </div>
                <?php endif; ?>
            </div>

            <?php if (count($topStations) > 0): ?>
                <div class="barChartBox">
                    <div class="barChartGrid" id="stationBars">
                        <?php foreach ($topStations as $st): ?>
                            <?php
                                $rideHeight = (int) max(10, round(($st['totalRides'] / $maxStationRides) * 145));
                                $co2Height  = (int) max(10, round(($st['totalCO2'] / $maxStationCO2) * 145));
                                $stName     = htmlspecialchars($st['stationName']);
                            ?>
                            <div class="barCol"
                                 data-name="<?= $stName ?>"
                                 data-rides="<?= $st['totalRides'] ?>"
                                 data-bookings="<?= $st['totalBookings'] ?>"
                                 data-co2="<?= number_format($st['totalCO2'], 2) ?>"
                                 data-ride-h="<?= $rideHeight ?>"
                                 data-co2-h="<?= $co2Height ?>"
                                 onmouseenter="showStationDetail(this)"
                                 onclick="showStationDetail(this)">
                                <span class="barVal"><?= $st['totalRides'] ?></span>
                                <div class="barFill" style="height: <?= $rideHeight ?>px;"></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="barLabels">
                        <?php foreach ($topStations as $st): ?>
                            <span class="barLabel"><?= htmlspecialchars($st['stationName']) ?></span>
                        <?php endforeach; ?>
                    </div>
                    <p class="chartTooltip" id="stationTooltip">Hover or tap a station bar to view full details.</p>
                </div>
            <?php else: ?>
                <p class="emptyNote">No completed ride data yet.</p>
            <?php endif; ?>
        </div>

        <!-- Latest Notifications Card -->
        <div class="contentContainer">
            <div class="sectionHead">
                <h2>Latest notifications</h2>
                <a href="../sharedPages/notifications.php" class="viewAllLink">View all</a>
            </div>

            <?php if (count($notifications) > 0): ?>
                <?php foreach ($notifications as $noti): ?>
                    <?php
                        $nTopic = htmlspecialchars($noti['topic']);
                        $nDesc  = htmlspecialchars($noti['description']);
                        $nDate  = date_format(date_create($noti['publishedDate']), 'd/m/Y');
                    ?>
                    <a href="../sharedPages/notifications.php" class="notiLink">
                        <div class="boxContainer notiRow">
                            <div class="boxToLeft">
                                <h4><?= $nTopic ?></h4>
                                <p><?= $nDesc ?></p>
                            </div>
                            <div class="boxToRight">
                                <?= $nDate ?>
                            </div>
                        </div>
                    </a>
                <?php endforeach; ?>
            <?php else: ?>
                <p class="emptyNote">No notifications yet.</p>
            <?php endif; ?>
        </div>
    </div>
</main>

<script>
    function showStationDetail(barEl) {
        var tooltip = document.getElementById('stationTooltip');
        if (!tooltip) {
            return;
        }
        var name     = barEl.getAttribute('data-name');
        var rides    = barEl.getAttribute('data-rides');
        var bookings = barEl.getAttribute('data-bookings');
        var co2      = barEl.getAttribute('data-co2');

        tooltip.textContent = name + ': ' + rides + ' rides, ' + bookings + ' confirmed seats, ' + co2 + ' kg CO2 saved';
    }

    function switchStationMetric(mode) {
        var bars = document.querySelectorAll('#stationBars .barCol');
        var btnRides = document.getElementById('btnShowRides');
        var btnCO2   = document.getElementById('btnShowCO2');

        if (mode === 'co2') {
            btnRides.classList.remove('active');
            btnCO2.classList.add('active');
        } else {
            btnRides.classList.add('active');
            btnCO2.classList.remove('active');
        }

        for (var i = 0; i < bars.length; i++) {
            var col  = bars[i];
            var val  = col.querySelector('.barVal');
            var fill = col.querySelector('.barFill');

            if (mode === 'co2') {
                val.textContent = col.getAttribute('data-co2') + ' kg';
                fill.style.height = col.getAttribute('data-co2-h') + 'px';
            } else {
                val.textContent = col.getAttribute('data-rides');
                fill.style.height = col.getAttribute('data-ride-h') + 'px';
            }
        }
    }
</script>

<?php
    mysqli_close($conn);
    include '../includes/footer.php';
?>
