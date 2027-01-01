<?php
$requiredRole = 'Admin';
$pageTitle    = 'Dashboard';
$activePage   = 'dashboard';
$extraCss     = ['admin/admin.css'];

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../dbconn.php';
require_once __DIR__ . '/helpers.php';

function db_scalar(mysqli $conn, string $sql, $default = 0) {
    if ($conn->connect_error) {
        return $default;
    }
    try {
        $res = $conn->query($sql);
        if ($res && $row = $res->fetch_row()) {
            return $row[0] ?? $default;
        }
    } catch (Throwable $e) {
        return $default;
    }
    return $default;
}

function db_rows(mysqli $conn, string $sql): array {
    $rows = [];
    if ($conn->connect_error) {
        return $rows;
    }
    try {
        $res = $conn->query($sql);
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $rows[] = $row;
            }
        }
    } catch (Throwable $e) {
        return $rows;
    }
    return $rows;
}

$hour = (int) date('G');
if ($hour < 12) {
    $greeting = 'Good morning, Admin';
} elseif ($hour < 18) {
    $greeting = 'Good afternoon, Admin';
} else {
    $greeting = 'Good evening, Admin';
}

// CHANGED: Use the existing user, driver, ride and rating tables.
$driversWaiting = (int) db_scalar($conn, "SELECT COUNT(*) FROM `driver` WHERE verifyStatus = 'Pending'");
$pendingReports = (int) db_scalar($conn, "SELECT COUNT(*) FROM `rating` WHERE type = 'Report' AND (status IS NULL OR status = '' OR status = 'Pending')");
$needAttention = (int) db_scalar($conn, "SELECT COUNT(*) FROM `user` WHERE status = 'Suspended'");

// CHANGED: Calculate CO2 using station distance and the existing setting,
// following the confirmed-booking calculation in driver/dashboard.php.
$co2Base = "SELECT COALESCE(SUM(s.distance * st.co2KgPerKm), 0)
            FROM `booking` b
            JOIN `ride` r ON r.rideID = b.rideID
            JOIN `station` s ON s.stationID = r.stationID
            JOIN `setting` st ON st.settingID = 'SET01'
            WHERE b.status = 'Confirmed'
            AND TIMESTAMP(r.departureDate, r.arrivalLeavingTime) <= NOW()";
$co2Weekly = (int) round(db_scalar($conn, $co2Base . " AND r.departureDate >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)"));
$co2Monthly = (int) round(db_scalar($conn, $co2Base . " AND r.departureDate >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)"));
$co2Yearly = (int) round(db_scalar($conn, $co2Base . " AND YEAR(r.departureDate) = YEAR(CURDATE())"));

// CHANGED: Group ride departures by week and keep the latest eight weeks.
$dbWeekly = db_rows($conn, "SELECT YEARWEEK(departureDate, 1) AS yw, COUNT(*) AS total
                            FROM `ride` GROUP BY yw ORDER BY yw DESC LIMIT 8");
$weeklyRides = array_reverse($dbWeekly);
$maxRide = max(1, ...array_merge([1], array_map(fn($r) => (int)$r['total'], $weeklyRides)));

// CHANGED: user has no registration date, so show total users instead.
$totalUsers = (int) db_scalar($conn, "SELECT COUNT(*) FROM `user`");
$drvVerified = (int) db_scalar($conn, "SELECT COUNT(*) FROM `driver` WHERE verifyStatus = 'Approved'");
$drvRejected = (int) db_scalar($conn, "SELECT COUNT(*) FROM `driver` WHERE verifyStatus = 'Rejected'");
$drvPending = (int) db_scalar($conn, "SELECT COUNT(*) FROM `driver` WHERE verifyStatus = 'Pending'");
$drvTotal = max(1, $drvVerified + $drvRejected + $drvPending);

// CHANGED: Reports are rating rows with type Report.
$repResolved = (int) db_scalar($conn, "SELECT COUNT(*) FROM `rating` WHERE type = 'Report' AND status IN ('Warn', 'Suspend', 'Reviewed')");
$repPending = $pendingReports;
$repTotal = max(1, $repResolved + $repPending);
$usrActive = (int) db_scalar($conn, "SELECT COUNT(*) FROM `user` WHERE status = 'Active'");
$usrSuspended = (int) db_scalar($conn, "SELECT COUNT(*) FROM `user` WHERE status = 'Suspended'");
$usrTotal = max(1, $usrActive + $usrSuspended);

$d1End = round(($drvVerified / $drvTotal) * 100, 2);
$d2End = round((($drvVerified + $drvRejected) / $drvTotal) * 100, 2);
$driverGradient = "conic-gradient(var(--p1) 0% {$d1End}%, var(--p2) {$d1End}% {$d2End}%, var(--p3) {$d2End}% 100%)";
$r1End = round(($repResolved / $repTotal) * 100, 2);
$reportGradient = "conic-gradient(var(--p1) 0% {$r1End}%, var(--p2) {$r1End}% 100%)";
$u1End = round(($usrActive / $usrTotal) * 100, 2);
$userGradient = "conic-gradient(var(--p1) 0% {$u1End}%, var(--p2) {$u1End}% 100%)";

// CHANGED: The announcement panel was removed because this schema has no announcement table.
$latestReports = db_rows($conn, "SELECT rt.ratingID AS id, rt.description AS reason,
    rt.status, CASE WHEN rt.raterRole = 'Passenger' THEN up.name ELSE ud.name END AS reporter_name,
    CASE WHEN rt.raterRole = 'Passenger' THEN ud.name ELSE up.name END AS reported_name
    FROM `rating` rt
    JOIN `booking` b ON b.bookingID = rt.bookingID
    JOIN `ride` r ON r.rideID = b.rideID
    LEFT JOIN `user` up ON up.userID = b.passengerID
    LEFT JOIN `user` ud ON ud.userID = r.driverID
    WHERE rt.type = 'Report' ORDER BY rt.ratingID DESC LIMIT 5");

include __DIR__ . '/../includes/head.php';
include __DIR__ . '/../includes/header.php';
?>
<style>
  /* Dashboard 2-col and 3-col grids */
  .dash-grid-2 {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 14px;
  }
  .dash-grid-3 {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 14px;
  }
  @media (max-width: 820px) {
    .dash-grid-2,
    .dash-grid-3 {
      grid-template-columns: 1fr;
    }
  }

    html, body {
    max-width: 100%;
    overflow-x: hidden;
    }

    main#dashboardMain {
    width: 100%;
    max-width: 1120px;
    margin: 0 auto;
    padding: 16px 20px;
    display: flex;
    flex-direction: column;
    gap: 14px;
    }

    main#dashboardMain .hero,
    main#dashboardMain .card {
    width: 100%;
    max-width: 100%;
    min-width: 0;
    margin: 0;
    padding: 18px 20px;
    }

    main#dashboardMain h2 {
    margin: 0 0 4px;
    line-height: 1.25;
    }

    main#dashboardMain .big {
    line-height: 1.15;
    }

  /* Bar chart */
  .bars {
    height: 145px;
    align-items: flex-end;
    gap: 10px;
  }
  .bc {
    height: 100%;
    justify-content: flex-end;
    gap: 4px;
  }
  .bar {
    display: block;
    width: 100%;
    min-height: 14px;
    background: #8cc79a;
    border-radius: 8px 8px 0 0;
  }

  /* Keep pie center label static */
  .hole,
  .hole * {
    animation: none !important;
    transform: none !important;
    opacity: 1 !important;
  }

  .period-group {
    display: inline-flex;
    gap: 6px;
    align-items: center;
  }
  .period-btn {
    background: transparent;
    color: var(--mu);
    border: 1px solid transparent;
    border-radius: 99px;
    padding: 5px 14px;
    font: inherit;
    font-size: 13px;
    font-weight: 700;
    cursor: pointer;
  }
  .period-btn.active {
    background: var(--chip);
    color: var(--hd);
    border-color: var(--bd);
  }

  a.chip {
    display: inline-flex;
    align-items: center;
    text-decoration: none;
  }
  
</style>

<main id="dashboardMain" class="play">
  <section class="hero">
    <h2><?= htmlspecialchars($greeting) ?></h2>
    <p class="sub" style="margin-bottom: 0;">Here's what's happening on campus today.</p>
    <div class="chips">
      <a href="driver-verification.php" class="chip u w">
        <b><?= (int)$driversWaiting ?></b> drivers waiting
      </a>
      <a href="reports.php" class="chip u d">
        <b><?= (int)$pendingReports ?></b> pending reports
      </a>
      <a href="users.php" class="chip u d">
        <b><?= (int)$needAttention ?></b> need attention
      </a>
    </div>
  </section>

  <section class="dash-grid-2">
    <div class="card">
      <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap; margin-bottom:10px;">
        <h3 style="margin:0; color:var(--hd); font-size:16px; font-weight:800;">CO₂ saved</h3>
        <div class="period-group">
          <button type="button" class="period-btn active" data-kg="<?= (int)$co2Weekly ?>" data-trees="<?= (int)round($co2Weekly / 20) ?>">Weekly</button>
          <button type="button" class="period-btn" data-kg="<?= (int)$co2Monthly ?>" data-trees="<?= (int)round($co2Monthly / 20) ?>">Monthly</button>
          <button type="button" class="period-btn" data-kg="<?= (int)$co2Yearly ?>" data-trees="<?= (int)round($co2Yearly / 20) ?>">Yearly</button>
        </div>
      </div>
      <div id="co2Value" class="big"><?= (int)$co2Weekly ?> kg</div>
      <p id="co2Sub" class="sub" style="margin:6px 0 0;">
        &approx; <?= (int)round($co2Weekly / 20) ?> trees' worth of yearly absorption
      </p>
    </div>

    <div class="card">
      <h3 style="margin:0 0 6px; color:var(--hd); font-size:16px; font-weight:800;">Rides per week</h3>
      <?php if (!empty($weeklyRides)): ?>
        <div class="bars">
          <?php foreach ($weeklyRides as $idx => $count):
            $count = (int)$count['total']; // CHANGED: Read the grouped count.
            $barPx = $count > 0 ? max(14, (int) round(($count / $maxRide) * 90)) : 4;
            $weekLabel = substr((string)$weeklyRides[$idx]['yw'], 0, 4) . '-W' . substr((string)$weeklyRides[$idx]['yw'], 4); // CHANGED
          ?>
            <div class="bc">
              <span><?= (int)$count ?></span>
              <div class="bar" style="height: <?= $barPx ?>px;"></div>
              <span><?= $weekLabel ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      <?php else: ?>
        <p class="sub" style="margin:8px 0 0;">No ride data in database.</p>
      <?php endif; ?>
    </div>
  </section>

  <section class="dash-grid-2">
    <div class="card">
      <h3 style="margin:0 0 8px; color:var(--hd); font-size:16px; font-weight:800;">Total users</h3> <!-- CHANGED: No registration date -->
      <div class="big"><?= (int)$totalUsers ?></div>
      <p class="sub">All registered users</p> <!-- CHANGED -->
    </div>

    <div class="card">
      <h3 style="margin:0 0 8px; color:var(--hd); font-size:16px; font-weight:800;">Suspended users</h3> <!-- CHANGED -->
      <div class="big"><?= (int)$needAttention ?></div>
      <p class="sub" style="margin:6px 0 0;">suspended users</p>
    </div>
  </section>

  <section class="dash-grid-3">
    <div class="card pc">
      <h3 style="margin:0; color:var(--hd); font-size:16px; font-weight:800;">Drivers verified</h3>
      <div class="pie">
        <div class="pie-ring" style="background: <?= htmlspecialchars($driverGradient) ?>;"></div>
        <div class="hole">
          <span><?= (int)$drvVerified ?></span>
          <small>Verified</small>
        </div>
      </div>
      <div class="lg">
        <span><i style="background:var(--p1);"></i>Verified <?= (int)$drvVerified ?></span>
        <span><i style="background:var(--p3);"></i>Rejected <?= (int)$drvRejected ?></span>
        <span><i style="background:var(--p2);"></i>Pending <?= (int)$drvPending ?></span>
      </div>
    </div>

    <div class="card pc">
      <h3 style="margin:0; color:var(--hd); font-size:16px; font-weight:800;">Reports resolved</h3>
      <div class="pie">
        <div class="pie-ring" style="background: <?= htmlspecialchars($reportGradient) ?>;"></div>
        <div class="hole">
          <span><?= (int)$repResolved ?></span>
          <small>Resolved</small>
        </div>
      </div>
      <div class="lg">
        <span><i style="background:var(--p1);"></i>Resolved <?= (int)$repResolved ?></span>
        <span><i style="background:var(--p2);"></i>Pending <?= (int)$repPending ?></span>
      </div>
    </div>

    <div class="card pc">
      <h3 style="margin:0; color:var(--hd); font-size:16px; font-weight:800;">Active users</h3>
      <div class="pie">
        <div class="pie-ring" style="background: <?= htmlspecialchars($userGradient) ?>;"></div>
        <div class="hole">
          <span><?= (int)$usrActive ?></span>
          <small>Active</small>
        </div>
      </div>
      <div class="lg">
        <span><i style="background:var(--p1);"></i>Active <?= (int)$usrActive ?></span>
        <span><i style="background:var(--p2);"></i>Suspended <?= (int)$usrSuspended ?></span>
      </div>
    </div>
  </section>

  <!-- CHANGED: Removed announcement panel with no backing database table. -->

  <section class="card">
    <h3 style="margin:0 0 10px; color:var(--hd); font-size:16px; font-weight:800;">Latest reports</h3>
    <?php if (!empty($latestReports)): ?>
      <?php foreach ($latestReports as $rep):
        $reporter = (string)($rep['reporter_name'] ?? 'User');
        $reported = (string)($rep['reported_name'] ?? 'Member');
        $reason   = (string)($rep['reason'] ?? '');
        $status   = (string)($rep['status'] ?? 'Pending');
      ?>
        <a href="reports.php?ratingID=<?= urlencode((string)($rep['id'] ?? '')) ?>" class="lr" style="display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap; text-decoration:none; color:inherit;">
          <div style="display:flex; align-items:center; flex-wrap:wrap; gap:4px;">
            <span class="av"><?= htmlspecialchars(adminGetInitials($reporter)) ?></span>
            <strong><?= htmlspecialchars($reporter) ?></strong>
            <span>reported</span>
            <strong><?= htmlspecialchars($reported) ?>:</strong>
            <span><?= htmlspecialchars($reason) ?></span>
          </div>
          <span class="tag"><?= htmlspecialchars($status) ?></span>
        </a>
      <?php endforeach; ?>
    <?php else: ?>
      <p class="sub" style="margin:0;">No reports in database.</p>
    <?php endif; ?>
  </section>
</main>

<script>
  const mainEl = document.getElementById('dashboardMain');
  requestAnimationFrame(() => {
    mainEl.classList.remove('play');
    void mainEl.offsetWidth;
    mainEl.classList.add('play');
  });

  const co2Value = document.getElementById('co2Value');
  const co2Sub = document.getElementById('co2Sub');
  document.querySelectorAll('.period-btn').forEach((btn) => {
    btn.addEventListener('click', () => {
      document.querySelectorAll('.period-btn').forEach((b) => b.classList.remove('active'));
      btn.classList.add('active');
      const kg = btn.getAttribute('data-kg');
      const trees = btn.getAttribute('data-trees');
      co2Value.textContent = `${kg} kg`;
      co2Sub.innerHTML = `&approx; ${trees} trees' worth of yearly absorption`;
    });
  });
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>