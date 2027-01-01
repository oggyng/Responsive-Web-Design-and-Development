<?php
    date_default_timezone_set('Asia/Kuala_Lumpur');

    $requiredRole = 'Analytic';
    $pageTitle    = 'Reports';
    $activePage   = 'reports';
    $extraCss     = ['analytic/analytic.css'];

    require_once '../includes/auth.php';
    require_once '../dbconn.php';

    // Default date range: last 70 days up to today
    $defaultStart = date('Y-m-d', strtotime('-70 days'));
    $defaultEnd   = date('Y-m-d');

    $startDate = $defaultStart;
    if (isset($_GET['startDate']) && $_GET['startDate'] != '') {
        $checkStart = date_create($_GET['startDate']);
        if ($checkStart) {
            $startDate = date_format($checkStart, 'Y-m-d');
        }
    }

    $endDate = $defaultEnd;
    if (isset($_GET['endDate']) && $_GET['endDate'] != '') {
        $checkEnd = date_create($_GET['endDate']);
        if ($checkEnd) {
            $endDate = date_format($checkEnd, 'Y-m-d');
        }
    }

    $dateError = '';
    if ($endDate < $startDate) {
        $dateError = 'End date must be on or after start date. Showing default range instead.';
        $startDate = $defaultStart;
        $endDate   = $defaultEnd;
    }

    $reportLabels = [
        'full'      => 'Full Sustainability Report',
        'co2'       => 'CO2 Savings Report',
        'station'   => 'Station Activity Report',
        'challenge' => 'Challenge Performance Report',
    ];

    $reportType = 'full';
    if (isset($_GET['reportType']) && is_string($_GET['reportType']) && isset($reportLabels[$_GET['reportType']])) {
        $reportType = $_GET['reportType'];
    }
    $reportLabel = $reportLabels[$reportType];

    $startDT = $startDate . ' 00:00:00';
    $endDT   = $endDate . ' 23:59:59';

    // Helper function: count CO2 saved by participants of one challenge (Rule R22)
    function getChallengeProgress($conn, $challengeID, $cStart, $cEnd) {
        $sql = "SELECT ROUND(COALESCE(SUM(s.distance * st.co2KgPerKm), 0), 2) AS totalCO2
                FROM booking b
                JOIN ride r ON r.rideID = b.rideID
                JOIN station s ON s.stationID = r.stationID
                JOIN setting st ON st.settingID = 'SET01'
                WHERE b.status = 'Confirmed'
                  AND TIMESTAMP(r.departureDate, r.arrivalLeavingTime) BETWEEN ? AND ?
                  AND TIMESTAMP(r.departureDate, r.arrivalLeavingTime) <= NOW()
                  AND (
                      b.passengerID IN (SELECT userID FROM challenger WHERE challengeID = ?)
                      OR r.driverID IN (SELECT userID FROM challenger WHERE challengeID = ?)
                  )";

        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($stmt, 'ssss', $cStart, $cEnd, $challengeID, $challengeID);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $row = mysqli_fetch_assoc($result);
        mysqli_stmt_close($stmt);

        return (float) $row['totalCO2'];
    }

    // Decide which report sections to show
    $showLineChart  = ($reportType == 'full' || $reportType == 'co2');
    $showBarChart   = ($reportType == 'full' || $reportType == 'station');
    $showChallenges = ($reportType == 'full' || $reportType == 'challenge');

    // 1. Load challenges in the selected date range (for Full & Challenge Performance reports)
    $challengeList = [];
    $challengeTotalCO2 = 0;
    $targetsReached = 0;
    $uniqueChParticipants = 0;

    if ($showChallenges) {
        $sqlChallenges = "SELECT c.challengeID, c.name, c.description, c.target, c.startDate, c.endDate,
                                 b.name AS badgeName, b.iconPath,
                                 COUNT(DISTINCT ch.challengerID) AS participants
                          FROM challenge c
                          JOIN badge b ON b.badgeID = c.badgeID
                          LEFT JOIN challenger ch ON ch.challengeID = c.challengeID
                          WHERE c.startDate <= ? AND c.endDate >= ?
                          GROUP BY c.challengeID, c.name, c.description, c.target, c.startDate, c.endDate, b.name, b.iconPath
                          ORDER BY c.startDate DESC";

        $stmtCh = mysqli_prepare($conn, $sqlChallenges);
        mysqli_stmt_bind_param($stmtCh, 'ss', $endDT, $startDT);
        mysqli_stmt_execute($stmtCh);
        $resCh = mysqli_stmt_get_result($stmtCh);

        $nowTime = time();

        while ($row = mysqli_fetch_assoc($resCh)) {
            $co2 = getChallengeProgress($conn, $row['challengeID'], $row['startDate'], $row['endDate']);
            $target = (int) $row['target'];

            $pct = 0;
            if ($target > 0) {
                $pct = round(($co2 / $target) * 100);
                if ($pct > 100) {
                    $pct = 100;
                }
            }

            $cStartTime = strtotime($row['startDate']);
            $cEndTime   = strtotime($row['endDate']);

            if ($nowTime < $cStartTime) {
                $statusLabel = 'Upcoming';
            } elseif ($co2 >= $target) {
                $statusLabel = 'Target reached';
                $targetsReached = $targetsReached + 1;
            } elseif ($nowTime <= $cEndTime) {
                $statusLabel = 'In progress';
            } else {
                $statusLabel = 'Ended';
            }

            $row['co2Saved']     = $co2;
            $row['target']       = $target;
            $row['participants'] = (int) $row['participants'];
            $row['pct']          = $pct;
            $row['statusLabel']  = $statusLabel;

            $challengeTotalCO2 = $challengeTotalCO2 + $co2;
            $challengeList[] = $row;
        }
        mysqli_stmt_close($stmtCh);

        // Count unique participants who joined challenges in this date range
        $sqlUnique = "SELECT COUNT(DISTINCT ch.userID) AS totalParticipants
                      FROM challenge c
                      JOIN challenger ch ON ch.challengeID = c.challengeID
                      WHERE c.startDate <= ? AND c.endDate >= ?";

        $stmtUnique = mysqli_prepare($conn, $sqlUnique);
        mysqli_stmt_bind_param($stmtUnique, 'ss', $endDT, $startDT);
        mysqli_stmt_execute($stmtUnique);
        $rowUnique = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtUnique));
        $uniqueChParticipants = (int) $rowUnique['totalParticipants'];
        mysqli_stmt_close($stmtUnique);
    }

    // 2. CO2 saved per week (Line chart) - Rule R20: confirmed bookings on completed rides
    $weeklyData = [];
    $linePoints = [];
    $polyPoints = '';
    $totalWeeks = 0;
    $padLeft    = 52;
    $padRight   = 24;
    $padTop     = 24;
    $padBottom  = 38;
    $chartW     = 600 - $padLeft - $padRight;
    $chartH     = 240 - $padTop - $padBottom;
    $maxCO2     = 1;

    if ($showLineChart) {
        $sqlWeekly = "SELECT DATE_SUB(r.departureDate, INTERVAL WEEKDAY(r.departureDate) DAY) AS weekStart,
                             ROUND(COALESCE(SUM(s.distance * st.co2KgPerKm), 0), 2) AS co2Saved,
                             COUNT(DISTINCT r.rideID) AS ridesCount,
                             COUNT(b.bookingID) AS tripsCount
                      FROM booking b
                      JOIN ride r ON r.rideID = b.rideID
                      JOIN station s ON s.stationID = r.stationID
                      JOIN setting st ON st.settingID = 'SET01'
                      WHERE b.status = 'Confirmed'
                        AND r.departureDate BETWEEN ? AND ?
                        AND TIMESTAMP(r.departureDate, r.arrivalLeavingTime) <= NOW()
                      GROUP BY weekStart
                      ORDER BY weekStart ASC";

        $stmtWeekly = mysqli_prepare($conn, $sqlWeekly);
        mysqli_stmt_bind_param($stmtWeekly, 'ss', $startDate, $endDate);
        mysqli_stmt_execute($stmtWeekly);
        $resWeekly = mysqli_stmt_get_result($stmtWeekly);

        while ($row = mysqli_fetch_assoc($resWeekly)) {
            $weeklyData[] = [
                'week'  => date_format(date_create($row['weekStart']), 'd/m'),
                'full'  => date_format(date_create($row['weekStart']), 'd/m/Y'),
                'co2'   => (float) $row['co2Saved'],
                'rides' => (int) $row['ridesCount'],
                'trips' => (int) $row['tripsCount'],
            ];
        }
        mysqli_stmt_close($stmtWeekly);

        // Prepare line chart coordinates in PHP
        $maxCO2 = 0;
        foreach ($weeklyData as $w) {
            if ($w['co2'] > $maxCO2) {
                $maxCO2 = $w['co2'];
            }
        }
        if ($maxCO2 == 0) {
            $maxCO2 = 1;
        }
        $maxCO2 = ceil($maxCO2 * 1.15);

        $totalWeeks = count($weeklyData);
        for ($i = 0; $i < $totalWeeks; $i++) {
            if ($totalWeeks == 1) {
                $xPos = $padLeft + ($chartW / 2);
            } else {
                $xPos = $padLeft + ($chartW / ($totalWeeks - 1)) * $i;
            }
            $yPos = $padTop + $chartH - ($weeklyData[$i]['co2'] / $maxCO2) * $chartH;

            $xPos = round($xPos, 1);
            $yPos = round($yPos, 1);

            $linePoints[] = [
                'x'     => $xPos,
                'y'     => $yPos,
                'week'  => $weeklyData[$i]['week'],
                'full'  => $weeklyData[$i]['full'],
                'co2'   => $weeklyData[$i]['co2'],
                'rides' => $weeklyData[$i]['rides'],
                'trips' => $weeklyData[$i]['trips'],
            ];
            $polyPoints .= $xPos . ',' . $yPos . ' ';
        }
    }

    // 3. Rides by station (Bar chart)
    $stationData = [];
    $maxStationRides = 1;

    if ($showBarChart) {
        $sqlStations = "SELECT s.stationName,
                               COUNT(DISTINCT r.rideID) AS totalRides,
                               COUNT(b.bookingID) AS totalBookings,
                               ROUND(COALESCE(SUM(s.distance * st.co2KgPerKm), 0), 2) AS co2Saved
                        FROM booking b
                        JOIN ride r ON r.rideID = b.rideID
                        JOIN station s ON s.stationID = r.stationID
                        JOIN setting st ON st.settingID = 'SET01'
                        WHERE b.status = 'Confirmed'
                          AND r.departureDate BETWEEN ? AND ?
                          AND TIMESTAMP(r.departureDate, r.arrivalLeavingTime) <= NOW()
                        GROUP BY s.stationID, s.stationName
                        ORDER BY totalRides DESC, s.stationName ASC";

        $stmtStations = mysqli_prepare($conn, $sqlStations);
        mysqli_stmt_bind_param($stmtStations, 'ss', $startDate, $endDate);
        mysqli_stmt_execute($stmtStations);
        $resStations = mysqli_stmt_get_result($stmtStations);

        while ($row = mysqli_fetch_assoc($resStations)) {
            $row['totalRides']    = (int) $row['totalRides'];
            $row['totalBookings'] = (int) $row['totalBookings'];
            $row['co2Saved']      = (float) $row['co2Saved'];
            if ($row['totalRides'] > $maxStationRides) {
                $maxStationRides = $row['totalRides'];
            }
            $stationData[] = $row;
        }
        mysqli_stmt_close($stmtStations);
    }

    // 4. Overall summary numbers
    $sqlSummary = "SELECT COUNT(DISTINCT r.rideID) AS totalRides,
                          COUNT(b.bookingID) AS totalTrips,
                          COUNT(DISTINCT r.driverID) AS activeDrivers,
                          ROUND(COALESCE(SUM(s.distance), 0), 1) AS totalDistance,
                          ROUND(COALESCE(SUM(s.distance * st.co2KgPerKm), 0), 2) AS totalCO2
                   FROM booking b
                   JOIN ride r ON r.rideID = b.rideID
                   JOIN station s ON s.stationID = r.stationID
                   JOIN setting st ON st.settingID = 'SET01'
                   WHERE b.status = 'Confirmed'
                     AND r.departureDate BETWEEN ? AND ?
                     AND TIMESTAMP(r.departureDate, r.arrivalLeavingTime) <= NOW()";

    $stmtSummary = mysqli_prepare($conn, $sqlSummary);
    mysqli_stmt_bind_param($stmtSummary, 'ss', $startDate, $endDate);
    mysqli_stmt_execute($stmtSummary);
    $summary = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtSummary));
    mysqli_stmt_close($stmtSummary);

    $totalRides    = (int) $summary['totalRides'];
    $totalTrips    = (int) $summary['totalTrips'];
    $activeDrivers = (int) $summary['activeDrivers'];
    $totalDistance = (float) $summary['totalDistance'];
    $totalCO2      = (float) $summary['totalCO2'];

    if ($totalRides > 0) {
        $avgCO2PerRide = round($totalCO2 / $totalRides, 2);
    } else {
        $avgCO2PerRide = 0;
    }

    if (count($stationData) > 0) {
        $topStationTxt = $stationData[0]['stationName'] . ' (' . $stationData[0]['totalRides'] . ' rides)';
    } else {
        $topStationTxt = 'None';
    }

    // Choose 4 summary metrics based on report type
    if ($reportType == 'co2') {
        $metrics = [
            ['Total CO2 saved',           number_format($totalCO2, 2) . ' kg'],
            ['Average CO2 per ride',      number_format($avgCO2PerRide, 2) . ' kg'],
            ['Total shared distance',     number_format($totalDistance, 1) . ' km'],
            ['Confirmed passenger trips', $totalTrips],
        ];
    } elseif ($reportType == 'station') {
        $metrics = [
            ['Active stations',           count($stationData)],
            ['Top station',               $topStationTxt],
            ['Completed rides',           $totalRides],
            ['Active drivers',            $activeDrivers],
        ];
    } elseif ($reportType == 'challenge') {
        $metrics = [
            ['Challenges in period',      count($challengeList)],
            ['Unique participants',       $uniqueChParticipants],
            ['Challenge CO2 saved',       number_format($challengeTotalCO2, 2) . ' kg'],
            ['Targets reached',           $targetsReached . ' / ' . count($challengeList)],
        ];
    } else {
        $metrics = [
            ['Total CO2 saved',           number_format($totalCO2, 2) . ' kg'],
            ['Completed rides',           $totalRides],
            ['Confirmed passenger trips', $totalTrips],
            ['Top station',               $topStationTxt],
        ];
    }

    $displayStart = date_format(date_create($startDate), 'd/m/Y');
    $displayEnd   = date_format(date_create($endDate), 'd/m/Y');

    include '../includes/head.php';
    include '../includes/header.php';
?>

<main class="role-main">
    <div class="pageContainer">
        <!-- Print / PDF Header -->
        <div class="printOnly">
            <h1 style="margin: 0;">CPU - Carpooling University</h1>
            <p style="margin: 4px 0 0;">
                <b><?= htmlspecialchars($reportLabel) ?></b> &middot;
                Date range: <?= $displayStart ?> &ndash; <?= $displayEnd ?> &middot;
                Generated on <?= date('d/m/Y H:i') ?>
            </p>
        </div>

        <h1 class="noPrint">Reports</h1>
        <p class="pageDesc noPrint">Generate sustainability charts and export summaries as PDF</p>

        <?php if ($dateError != ''): ?>
            <p class="flashMsg noPrint"><?= htmlspecialchars($dateError) ?></p>
        <?php endif; ?>

        <!-- 1. Generate Report Form -->
        <div class="contentContainer noPrint">
            <h2>Generate report</h2>
            <form action="reports.php" method="get" class="contact-form rideForm" onsubmit="return validateReportForm()">
                <div class="form-group">
                    <label for="startDate">Date range</label>
                    <div class="dateRangeRow">
                        <input type="date" id="startDate" name="startDate" value="<?= htmlspecialchars($startDate) ?>" required>
                        <span class="dateRangeSep">&ndash;</span>
                        <input type="date" id="endDate" name="endDate" value="<?= htmlspecialchars($endDate) ?>" required>
                    </div>
                </div>

                <div class="form-group">
                    <label for="reportType">Report type</label>
                    <select id="reportType" name="reportType" required>
                        <?php foreach ($reportLabels as $key => $label): ?>
                            <option value="<?= $key ?>" <?= $key == $reportType ? 'selected' : '' ?>>
                                <?= htmlspecialchars($label) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <button type="submit" class="joinBtn">Generate</button>
            </form>
        </div>

        <span class="reportPeriodBadge noPrint">
            <?= htmlspecialchars($reportLabel) ?> &middot; <?= $displayStart ?> &ndash; <?= $displayEnd ?>
        </span>

        <!-- 2. CO2 Saved Per Week (Simple SVG Line Chart) -->
        <?php if ($showLineChart): ?>
            <div class="contentContainer">
                <h2>CO2 saved per week</h2>
                <?php if ($totalWeeks > 0): ?>
                    <div class="chartBox">
                        <svg class="lineSvg" viewBox="0 0 600 240" role="img" aria-label="Line chart showing CO2 saved per week">
                            <!-- Horizontal grid lines and Y-axis labels -->
                            <?php for ($s = 0; $s <= 4; $s++): ?>
                                <?php
                                    $yVal = ($maxCO2 / 4) * $s;
                                    $yPos = round($padTop + $chartH - ($chartH / 4) * $s, 1);
                                    $gridClass = ($s == 0) ? 'chartGridBase' : 'chartGrid';
                                ?>
                                <line x1="<?= $padLeft ?>" y1="<?= $yPos ?>" x2="<?= $padLeft + $chartW ?>" y2="<?= $yPos ?>" class="<?= $gridClass ?>"></line>
                                <text x="<?= $padLeft - 8 ?>" y="<?= $yPos + 4 ?>" text-anchor="end" class="chartLabel"><?= round($yVal) ?> kg</text>
                            <?php endfor; ?>

                            <!-- Connecting line -->
                            <?php if ($totalWeeks > 1): ?>
                                <polyline points="<?= trim($polyPoints) ?>" class="chartLine"></polyline>
                            <?php endif; ?>

                            <!-- Data points and week labels -->
                            <?php foreach ($linePoints as $pt): ?>
                                <text x="<?= $pt['x'] ?>" y="<?= $padTop + $chartH + 22 ?>" text-anchor="middle" class="chartLabel"><?= $pt['week'] ?></text>
                                <text x="<?= $pt['x'] ?>" y="<?= $pt['y'] - 10 ?>" text-anchor="middle" class="chartVal"><?= number_format($pt['co2'], 1) ?></text>
                                <circle cx="<?= $pt['x'] ?>"
                                        cy="<?= $pt['y'] ?>"
                                        r="5.5"
                                        class="chartDot"
                                        onmouseenter="showWeekDetail('<?= $pt['full'] ?>', '<?= number_format($pt['co2'], 2) ?>', <?= $pt['rides'] ?>, <?= $pt['trips'] ?>)"
                                        onclick="showWeekDetail('<?= $pt['full'] ?>', '<?= number_format($pt['co2'], 2) ?>', <?= $pt['rides'] ?>, <?= $pt['trips'] ?>)">
                                </circle>
                            <?php endforeach; ?>
                        </svg>
                        <p class="chartInfo noPrint" id="lineTooltip">Hover or click any point on the chart to inspect that week.</p>
                    </div>
                <?php else: ?>
                    <p class="emptyNote">No completed rides found in this date range.</p>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <!-- 3. Rides by Station (Simple Bar Chart) -->
        <?php if ($showBarChart): ?>
            <div class="contentContainer">
                <h2>Rides by station</h2>
                <?php if (count($stationData) > 0): ?>
                    <div class="chartBox">
                        <div class="barChartGrid">
                            <?php foreach ($stationData as $st): ?>
                                <?php
                                    $barH = round(($st['totalRides'] / $maxStationRides) * 140);
                                    if ($barH < 12) {
                                        $barH = 12;
                                    }
                                    $stName = htmlspecialchars($st['stationName']);
                                ?>
                                <div class="barCol"
                                     data-name="<?= $stName ?>"
                                     data-rides="<?= $st['totalRides'] ?>"
                                     data-bookings="<?= $st['totalBookings'] ?>"
                                     data-co2="<?= number_format($st['co2Saved'], 2) ?>"
                                     onmouseenter="showBarDetail(this)"
                                     onclick="showBarDetail(this)">
                                    <span class="barVal"><?= $st['totalRides'] ?></span>
                                    <div class="barFill" style="height: <?= $barH ?>px;"></div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <div class="barLabels">
                            <?php foreach ($stationData as $st): ?>
                                <span class="barLabel"><?= htmlspecialchars($st['stationName']) ?></span>
                            <?php endforeach; ?>
                        </div>
                        <p class="chartInfo noPrint" id="barTooltip">Hover or tap a bar to view station rides and CO2 saved.</p>
                    </div>
                <?php else: ?>
                    <p class="emptyNote">No station activity found in this date range.</p>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <!-- 4. Challenge Performance Section (for Full Sustainability & Challenge Performance reports) -->
        <?php if ($showChallenges): ?>
            <div class="contentContainer">
                <h2>Challenge performance</h2>
                <?php if (count($challengeList) > 0): ?>
                    <?php foreach ($challengeList as $ch): ?>
                        <?php
                            $cStart = date_format(date_create($ch['startDate']), 'd/m/Y');
                            $cEnd   = date_format(date_create($ch['endDate']), 'd/m/Y');
                            if ($ch['statusLabel'] == 'Target reached') {
                                $chipClass = 'chStatusChip';
                            } else {
                                $chipClass = 'chStatusChip wait';
                            }
                        ?>
                        <div class="chReportItem">
                            <div class="chReportHead">
                                <h4><?= htmlspecialchars($ch['name']) ?></h4>
                                <span class="<?= $chipClass ?>"><?= htmlspecialchars($ch['statusLabel']) ?></span>
                            </div>
                            <p class="challengeDesc"><?= htmlspecialchars($ch['description']) ?></p>
                            <div class="infoRow">
                                <span>Total CO2 saved (<?= $ch['pct'] ?>%)</span>
                                <b><?= number_format($ch['co2Saved'], 2) ?> / <?= $ch['target'] ?> kg</b>
                            </div>
                            <progress value="<?= $ch['co2Saved'] ?>" max="<?= $ch['target'] ?>"></progress>
                            <div class="infoRow">
                                <span>Period</span>
                                <b><?= $cStart ?> &ndash; <?= $cEnd ?></b>
                            </div>
                            <div class="infoRow">
                                <span>Participants</span>
                                <b><?= $ch['participants'] ?></b>
                            </div>
                            <div class="infoRow">
                                <span>Reward badge</span>
                                <b class="rewardBadge">
                                    <img src="../assets/badge/<?= htmlspecialchars($ch['iconPath']) ?>" alt="">
                                    <?= htmlspecialchars($ch['badgeName']) ?>
                                </b>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p class="emptyNote">No challenges found in this date range.</p>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <!-- 4. Summary Card -->
        <div class="contentContainer">
            <h2>Summary</h2>
            <?php foreach ($metrics as $m): ?>
                <div class="infoRow">
                    <span><?= htmlspecialchars($m[0]) ?></span>
                    <b><?= htmlspecialchars($m[1]) ?></b>
                </div>
            <?php endforeach; ?>

            <button type="button" class="exportBtn noPrint" onclick="window.print()">Export PDF</button>
            <p class="exportHint noPrint">Tip: In the print window, choose "Save as PDF" as the destination.</p>
        </div>
    </div>
</main>

<script>
    function validateReportForm() {
        var startVal = document.getElementById('startDate').value;
        var endVal   = document.getElementById('endDate').value;
        if (endVal < startVal) {
            alert('End date must be on or after start date.');
            return false;
        }
        return true;
    }

    function showWeekDetail(weekDate, co2, rides, trips) {
        var box = document.getElementById('lineTooltip');
        if (box) {
            box.textContent = 'Week of ' + weekDate + ': ' + co2 + ' kg CO2 saved (' + rides + ' rides, ' + trips + ' passengers)';
        }
    }

    function showBarDetail(col) {
        var box = document.getElementById('barTooltip');
        if (box) {
            var name     = col.getAttribute('data-name');
            var rides    = col.getAttribute('data-rides');
            var bookings = col.getAttribute('data-bookings');
            var co2      = col.getAttribute('data-co2');
            box.textContent = name + ': ' + rides + ' rides, ' + bookings + ' confirmed passengers, ' + co2 + ' kg CO2 saved';
        }
    }
</script>

<?php
    mysqli_close($conn);
    include '../includes/footer.php';
?>
