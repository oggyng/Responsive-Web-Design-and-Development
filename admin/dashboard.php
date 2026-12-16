<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$requiredRole = 'Admin';
$pageTitle    = 'Dashboard';
$activePage   = 'dashboard';
$base         = '../';
$extraCss     = ['admin/admin.css'];

require_once __DIR__ . '/../dbconn.php';

function db_scalar(mysqli $conn, string $sql, $default = 0) {
    if (!($conn instanceof mysqli) || $conn->connect_error) {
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
    if (!($conn instanceof mysqli) || $conn->connect_error) {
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

function initials(string $name): string {
    $parts = preg_split('/\s+/', trim($name));
    $out = '';
    foreach (array_slice($parts, 0, 2) as $p) {
        if ($p !== '') {
            $out .= strtoupper(mb_substr($p, 0, 1));
        }
    }
    return $out !== '' ? $out : 'U';
}

$hour = (int) date('G');
if ($hour < 12) {
    $greeting = 'Good morning, Admin';
} elseif ($hour < 18) {
    $greeting = 'Good afternoon, Admin';
} else {
    $greeting = 'Good evening, Admin';
}

// =========================================================================
// UPDATE TABLE & COLUMN NAMES BELOW TO MATCH YOUR EXACT cpu_carpool SCHEMA
// =========================================================================

$driversWaiting = (int) db_scalar($conn, "SELECT COUNT(*) FROM drivers WHERE status = 'Pending'", 0);
$pendingReports = (int) db_scalar($conn, "SELECT COUNT(*) FROM reports WHERE status = 'Pending'", 0);
$needAttention  = (int) db_scalar($conn, "SELECT COUNT(*) FROM users WHERE status = 'Flagged' OR status = 'Suspended'", 0);

$co2Weekly  = (int) db_scalar($conn, "SELECT COALESCE(SUM(co2_kg), 0) FROM rides WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)", 0);
$co2Monthly = (int) db_scalar($conn, "SELECT COALESCE(SUM(co2_kg), 0) FROM rides WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)", 0);
$co2Yearly  = (int) db_scalar($conn, "SELECT COALESCE(SUM(co2_kg), 0) FROM rides WHERE YEAR(created_at) = YEAR(CURDATE())", 0);

$weeklyRides = [];
$dbWeekly = db_rows(
    $conn,
    "SELECT YEARWEEK(ride_date, 1) AS yw, COUNT(*) AS total
     FROM rides
     GROUP BY yw
     ORDER BY yw ASC
     LIMIT 8"
);
foreach ($dbWeekly as $r) {
    $weeklyRides[] = (int) $r['total'];
}
$maxRide = !empty($weeklyRides) ? max(1, max($weeklyRides)) : 1;

$newRegistrations = (int) db_scalar($conn, "SELECT COUNT(*) FROM users WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)", 0);
$lastWeekRegs     = (int) db_scalar($conn, "SELECT COUNT(*) FROM users WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 14 DAY) AND created_at < DATE_SUB(CURDATE(), INTERVAL 7 DAY)", 0);
$regDiff          = $newRegistrations - $lastWeekRegs;
$regDiffText      = ($regDiff >= 0 ? "+{$regDiff}" : (string) $regDiff) . " from last week";

$drvVerified = (int) db_scalar($conn, "SELECT COUNT(*) FROM drivers WHERE status = 'Verified'", 0);
$drvRejected = (int) db_scalar($conn, "SELECT COUNT(*) FROM drivers WHERE status = 'Rejected'", 0);
$drvPending  = (int) db_scalar($conn, "SELECT COUNT(*) FROM drivers WHERE status = 'Pending'", 0);
$drvTotal    = max(1, $drvVerified + $drvRejected + $drvPending);

$repResolved = (int) db_scalar($conn, "SELECT COUNT(*) FROM reports WHERE status = 'Resolved'", 0);
$repPending  = (int) db_scalar($conn, "SELECT COUNT(*) FROM reports WHERE status = 'Pending'", 0);
$repTotal    = max(1, $repResolved + $repPending);

$usrActive    = (int) db_scalar($conn, "SELECT COUNT(*) FROM users WHERE status = 'Active'", 0);
$usrSuspended = (int) db_scalar($conn, "SELECT COUNT(*) FROM users WHERE status = 'Suspended'", 0);
$usrTotal     = max(1, $usrActive + $usrSuspended);

$d1End = round(($drvVerified / $drvTotal) * 100, 2);
$d2End = round((($drvVerified + $drvRejected) / $drvTotal) * 100, 2);
$driverGradient = "conic-gradient(var(--p1) 0% {$d1End}%, var(--p2) {$d1End}% {$d2End}%, var(--p3) {$d2End}% 100%)";

$r1End = round(($repResolved / $repTotal) * 100, 2);
$reportGradient = "conic-gradient(var(--p1) 0% {$r1End}%, var(--p2) {$r1End}% 100%)";

$u1End = round(($usrActive / $usrTotal) * 100, 2);
$userGradient = "conic-gradient(var(--p1) 0% {$u1End}%, var(--p2) {$u1End}% 100%)";

$annRows      = db_rows($conn, "SELECT * FROM announcements ORDER BY 1 DESC LIMIT 1");
$announcement = $annRows[0] ?? null;

$latestReports = db_rows($conn, "SELECT * FROM reports ORDER BY 1 DESC LIMIT 5");

include __DIR__ . '/../includes/head.php';
include __DIR__ . '/../includes/header.php';
?>
<style>
  /* Keep header/nav items horizontal and icons properly sized */
  header.main-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    padding: 12px 24px;
    flex-wrap: wrap;
  }
  header.main-header .logo-container {
    display: flex;
    align-items: center;
    gap: 8px;
  }
  header.main-header .nav-logo,
  header.main-header img {
    width: 32px;
    height: 32px;
    object-fit: contain;
  }
  header.main-header .header-center {
    display: flex;
    align-items: center;
    gap: 16px;
    flex-wrap: wrap;
  }
  header.main-header .mobile-only {
    display: none;
  }
  header.main-header .header-right {
    display: flex;
    align-items: center;
    gap: 10px;
  }
  header.main-header svg {
    width: 20px;
    height: 20px;
    display: block;
  }
  header.main-header .user-menu[hidden] {
    display: none;
  }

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
    *, *::before, *::after {
    box-sizing: border-box;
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

  /* Animated pie ring with static center label */
  .pie {
    -webkit-mask-image: none;
    mask-image: none;
    background: transparent;
    border: 0;
  }
  main.play .pie {
    animation: none;
  }
  .pie-ring {
    position: absolute;
    inset: 0;
    border-radius: 50%;
    -webkit-mask-image: conic-gradient(#000 var(--r), transparent 0);
    mask-image: conic-gradient(#000 var(--r), transparent 0);
  }
  main.play .pie-ring {
    animation: sweep 1.2s ease-out both;
  }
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
            $barPx = $count > 0 ? max(14, (int) round(($count / $maxRide) * 90)) : 4;
            $weekLabel = 'W' . ($idx + 1);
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
      <h3 style="margin:0 0 8px; color:var(--hd); font-size:16px; font-weight:800;">New registrations</h3>
      <div class="big"><?= (int)$newRegistrations ?></div>
      <div class="up" style="margin-top:6px;"><?= htmlspecialchars($regDiffText) ?></div>
    </div>

    <div class="card">
      <h3 style="margin:0 0 8px; color:var(--hd); font-size:16px; font-weight:800;">Needs attention</h3>
      <div class="big"><?= (int)$needAttention ?></div>
      <p class="sub" style="margin:6px 0 0;">users with low ratings or repeated reports</p>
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

  <section class="card">
    <h3 style="margin:0 0 8px; color:var(--hd); font-size:16px; font-weight:800;">Latest announcement</h3>
    <?php if ($announcement): ?>
      <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
        <strong style="color:var(--hd);"><?= htmlspecialchars((string)($announcement['title'] ?? '')) ?></strong>
        <span class="tag"><?= htmlspecialchars((string)($announcement['audience'] ?? '')) ?></span>
      </div>
      <p style="margin:6px 0;"><?= htmlspecialchars((string)($announcement['message'] ?? '')) ?></p>
      <small style="color:var(--mu);"><?= htmlspecialchars(substr((string)($announcement['created_at'] ?? ''), 0, 10)) ?></small>
    <?php else: ?>
      <p class="sub" style="margin:0;">No announcements in database.</p>
    <?php endif; ?>
  </section>

  <section class="card">
    <h3 style="margin:0 0 10px; color:var(--hd); font-size:16px; font-weight:800;">Latest reports</h3>
    <?php if (!empty($latestReports)): ?>
      <?php foreach ($latestReports as $rep):
        $reporter = (string)($rep['reporter_name'] ?? 'User');
        $reported = (string)($rep['reported_name'] ?? 'Member');
        $reason   = (string)($rep['reason'] ?? '');
        $status   = (string)($rep['status'] ?? 'Pending');
      ?>
        <a href="reports.php?id=<?= (int)($rep['id'] ?? 0) ?>" class="lr" style="display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap; text-decoration:none; color:inherit;">
          <div style="display:flex; align-items:center; flex-wrap:wrap; gap:4px;">
            <span class="av"><?= htmlspecialchars(initials($reporter)) ?></span>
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

  const userMenuBtn = document.getElementById('userMenuBtn');
  const userMenu = document.getElementById('userMenu');
  if (userMenuBtn && userMenu) {
    userMenuBtn.addEventListener('click', (e) => {
      e.stopPropagation();
      const isHidden = userMenu.hasAttribute('hidden');
      if (isHidden) {
        userMenu.removeAttribute('hidden');
        userMenuBtn.setAttribute('aria-expanded', 'true');
      } else {
        userMenu.setAttribute('hidden', '');
        userMenuBtn.setAttribute('aria-expanded', 'false');
      }
    });
    document.addEventListener('click', () => {
      userMenu.setAttribute('hidden', '');
      userMenuBtn.setAttribute('aria-expanded', 'false');
    });
  }
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>