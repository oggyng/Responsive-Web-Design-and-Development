<?php
$requiredrole = 'Admin';
$pageTitle = 'Reports and Complaints';
$activePage = 'reports';
require_once __DIR__ . '/../dbconn.php';
include "/../includes/header.php";
include "/../includes/footer.php";

$statusFilter = $_GET['status'] ?? 'All';
$search = trim($_GET['q'] ?? '');
$selectedRatingID = trim($_GET['ratingID'] ?? '');
$flashError = '';
$flashSuccess = '';

$allowedStatuses = ['All', 'Pending', 'Resolved'];
if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = 'All';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $postRatingID = trim($_POST['ratingID'] ?? '');

    if ($action === 'update_report_status' && $postRatingID !== '') {
        $newStatus = trim($_POST['status'] ?? '');
        $validDbStatuses = ['Warn', 'Suspend', 'Reviewed'];

        if (!in_array($newStatus, $validDbStatuses, true)) {
            $flashError = "Invalid report action selected.";
        } else {
            $stmt = $conn->prepare("UPDATE `rating` SET status = ? WHERE ratingID = ? AND type = 'Report'");
            $stmt->bind_param("ss", $newStatus, $postRatingID);
            if ($stmt->execute()) {
                $stmt->close();

                if ($newStatus === 'Suspend') {
                    $lookupSql = "
                        SELECT
                            CASE
                                WHEN rt.raterRole = 'Passenger' THEN r.driverID
                                WHEN rt.raterRole = 'Driver' THEN b.passengerID
                                ELSE NULL
                            END AS reportedUserID
                        FROM `rating` rt
                        INNER JOIN `booking` b ON b.bookingID = rt.bookingID
                        INNER JOIN `ride` r ON r.rideID = b.rideID
                        WHERE rt.ratingID = ? AND rt.type = 'Report'
                        LIMIT 1
                    ";
                    $lk = $conn->prepare($lookupSql);
                    $lk->bind_param("s", $postRatingID);
                    $lk->execute();
                    $lkRow = $lk->get_result()->fetch_assoc();
                    $lk->close();

                    if (!empty($lkRow['reportedUserID'])) {
                        $uStmt = $conn->prepare("UPDATE `user` SET status = 'Suspended' WHERE userID = ?");
                        $uStmt->bind_param("s", $lkRow['reportedUserID']);
                        $uStmt->execute();
                        $uStmt->close();
                    }
                }

                header("Location: reports.php?status=" . urlencode($statusFilter) . "&ratingID=" . urlencode($postRatingID) . "&msg=updated");
                exit;
            } else {
                $flashError = "Could not update report: " . $conn->error;
                $stmt->close();
            }
        }
    }
}

if (isset($_GET['msg']) && $_GET['msg'] === 'updated') {
    $flashSuccess = "Report status updated.";
}

$sql = "
    SELECT
        rt.ratingID,
        rt.bookingID,
        rt.stars,
        rt.description,
        rt.raterRole,
        rt.status AS reportStatus,
        b.rideID,
        b.passengerID,
        r.driverID,
        r.departureDate,
        r.arrivalLeavingTime,
        r.direction,
        r.stationID,
        s.stationName,
        CASE
            WHEN rt.raterRole = 'Passenger' THEN b.passengerID
            ELSE r.driverID
        END AS reporterID,
        CASE
            WHEN rt.raterRole = 'Passenger' THEN u_pass.name
            ELSE u_drv.name
        END AS reporterName,
        CASE
            WHEN rt.raterRole = 'Passenger' THEN r.driverID
            ELSE b.passengerID
        END AS reportedID,
        CASE
            WHEN rt.raterRole = 'Passenger' THEN u_drv.name
            ELSE u_pass.name
        END AS reportedName,
        CASE
            WHEN rt.raterRole = 'Passenger' THEN 'Driver'
            ELSE 'Passenger'
        END AS reportedRole,
        u_drv.name AS driverName,
        u_pass.name AS passengerName
    FROM `rating` rt
    INNER JOIN `booking` b ON b.bookingID = rt.bookingID
    INNER JOIN `ride` r ON r.rideID = b.rideID
    LEFT JOIN `user` u_drv ON u_drv.userID = r.driverID
    LEFT JOIN `user` u_pass ON u_pass.userID = b.passengerID
    LEFT JOIN `station` s ON s.stationID = r.stationID
    WHERE rt.type = 'Report'
    ORDER BY rt.ratingID DESC
";

$allReports = [];
$res = $conn->query($sql);
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $allReports[] = $row;
    }
}

$pendingCount = 0;
$resolvedCount = 0;
foreach ($allReports as $rItem) {
    $stVal = trim((string)($rItem['reportStatus'] ?? ''));
    if ($stVal === '' || strcasecmp($stVal, 'Pending') === 0) {
        $pendingCount++;
    } else {
        $resolvedCount++;
    }
}
$totalCount = count($allReports);

$filteredReports = array_values(array_filter($allReports, function ($rep) use ($statusFilter, $search) {
    $stVal = trim((string)($rep['reportStatus'] ?? ''));
    $isPending = ($stVal === '' || strcasecmp($stVal, 'Pending') === 0);

    if ($statusFilter === 'Pending') {
        $matchesStatus = $isPending;
    } elseif ($statusFilter === 'Resolved') {
        $matchesStatus = !$isPending;
    } else {
        $matchesStatus = true;
    }

    $haystack = strtolower(
        ($rep['ratingID'] ?? '') . ' ' .
        ($rep['bookingID'] ?? '') . ' ' .
        ($rep['rideID'] ?? '') . ' ' .
        ($rep['driverID'] ?? '') . ' ' .
        ($rep['driverName'] ?? '') . ' ' .
        ($rep['passengerID'] ?? '') . ' ' .
        ($rep['passengerName'] ?? '') . ' ' .
        ($rep['reporterID'] ?? '') . ' ' .
        ($rep['reporterName'] ?? '') . ' ' .
        ($rep['reportedID'] ?? '') . ' ' .
        ($rep['reportedName'] ?? '') . ' ' .
        ($rep['description'] ?? '')
    );
    $matchesSearch = ($search === '') || (strpos($haystack, strtolower($search)) !== false);

    return $matchesStatus && $matchesSearch;
}));

$activeReport = null;
if ($selectedRatingID !== '') {
    foreach ($filteredReports as $fr) {
        if ($fr['ratingID'] === $selectedRatingID) {
            $activeReport = $fr;
            break;
        }
    }
}
if ($activeReport === null && !empty($filteredReports)) {
    $activeReport = $filteredReports[0];
}

function formatRideDateShort($dateStr) {
    if (empty($dateStr)) return '–';
    $ts = strtotime($dateStr);
    return $ts ? date('d M', $ts) : $dateStr;
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />
  <title>Reports &amp; Complaints - CarPool University</title>
  <link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;600;800&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="CPU_Admin.css" />
  <style>
    .rep-toolbar {
      display: flex;
      align-items: center;
      gap: 10px;
      flex-wrap: wrap;
      margin-bottom: 14px;
    }
    .rep-split {
        display: grid;
        grid-template-columns: minmax(0, 1.55fr) minmax(300px, 1fr);
        gap: 16px;
        align-items: stretch;
        }
        .rep-scroll-card {
        max-height: 540px;
        overflow-y: auto;
        }
        .rep-scroll-card table.rt th {
        position: sticky;
        top: 0;
        z-index: 2;
        background: var(--card, #182b20);
    }
    @media (max-width: 960px) {
      .rep-split {
        grid-template-columns: 1fr;
      }
    }
    .rep-row-active {
      background: rgba(255, 255, 255, 0.04);
    }
    .rep-detail-row {
      display: flex;
      justify-content: space-between;
      align-items: flex-start;
      gap: 12px;
      padding: 8px 0;
      border-bottom: 1px solid rgba(255, 255, 255, 0.07);
    }
    .rep-detail-k {
      color: var(--muted, #9fb3a8);
      font-size: 13px;
      flex-shrink: 0;
    }
    .rep-detail-v {
      font-weight: 700;
      font-size: 13px;
      text-align: right;
    }
    .rep-quote-box {
      margin-top: 6px;
      padding: 10px 12px;
      border-radius: 10px;
      border: 1px solid rgba(255, 255, 255, 0.12);
      background: rgba(0, 0, 0, 0.16);
      font-size: 13px;
      line-height: 1.45;
    }
  </style>
</head>
<body>
  <main id="main">
    <h2 style="margin-bottom:4px">Reports &amp; Complaints</h2>
    <p class="sub" style="margin-bottom:14px">Review submitted trip reports linked to bookings, rides, drivers, and passengers.</p>

    <?php if ($flashError !== ''): ?>
      <div class="card" style="border-color:var(--danger);color:var(--danger);font-weight:700">
        <?= htmlspecialchars($flashError) ?>
      </div>
    <?php elseif ($flashSuccess !== ''): ?>
      <div class="card" style="border-color:var(--p1);font-weight:700">
        <?= htmlspecialchars($flashSuccess) ?>
      </div>
    <?php endif; ?>

    <form method="GET" action="reports.php" class="rep-toolbar">
      <a href="reports.php?status=Pending&q=<?= urlencode($search) ?>" class="b <?= $statusFilter === 'Pending' ? '' : 'gh' ?>" style="text-decoration:none;margin:0">
        Pending (<?= (int)$pendingCount ?>)
      </a>
      <a href="reports.php?status=Resolved&q=<?= urlencode($search) ?>" class="b <?= $statusFilter === 'Resolved' ? '' : 'gh' ?>" style="text-decoration:none;margin:0">
        Resolved (<?= (int)$resolvedCount ?>)
      </a>
      <a href="reports.php?status=All&q=<?= urlencode($search) ?>" class="b <?= $statusFilter === 'All' ? '' : 'gh' ?>" style="text-decoration:none;margin:0">
        All (<?= (int)$totalCount ?>)
      </a>

      <input type="hidden" name="status" value="<?= htmlspecialchars($statusFilter) ?>" />
      <input id="q" name="q" placeholder="Search rating ID, booking ID, driver, or reason" value="<?= htmlspecialchars($search) ?>" style="margin:0" />
      <button type="submit" class="b gh" style="margin:0">Search</button>
    </form>

    <div class="rep-split">
      <div class="card wrap rep-scroll-card" style="margin:0">
        <table class="rt">
          <tr>
            <th>Rating ID</th>
            <th>Reporter</th>
            <th>Reported user</th>
            <th>Reason</th>
            <th>Ride date</th>
            <th>Stars</th>
            <th>Status</th>
            <th>Actions</th>
          </tr>
          <?php if (empty($filteredReports)): ?>
            <tr><td colspan="8">No report records found.</td></tr>
          <?php else: ?>
            <?php foreach ($filteredReports as $rep): ?>
              <?php
                $rawStatus = trim((string)($rep['reportStatus'] ?? ''));
                $stLabel = ($rawStatus !== '') ? $rawStatus : 'Pending';
                $badgeClass = ($stLabel === 'Suspend') ? 'bad' : '';
                $descText = ($rep['description'] !== null && trim((string)$rep['description']) !== '')
                    ? trim((string)$rep['description'])
                    : '–';
                $rideMeta = ($rep['stationName'] ?? ($rep['stationID'] ?? '–')) . ' · ' . ($rep['departureDate'] ?? '') . ' ' . ($rep['arrivalLeavingTime'] ?? '');
                $isSelected = ($activeReport !== null && $activeReport['ratingID'] === $rep['ratingID']);
              ?>
              <tr class="<?= $isSelected ? 'rep-row-active' : '' ?>">
                <td>
                  <b><?= htmlspecialchars($rep['ratingID']) ?></b><br>
                </td>
                <td>
                  <b><?= htmlspecialchars($rep['reporterID']) ?></b><br>
                  <span class="sub" style="margin:0"><?= htmlspecialchars($rep['reporterName'] ?? '–') ?></span>
                </td>
                <td>
                  <b><?= htmlspecialchars($rep['reportedID']) ?></b><br>
                  <span class="sub" style="margin:0"><?= htmlspecialchars($rep['reportedName'] ?? '–') ?> (<?= htmlspecialchars($rep['reportedRole']) ?>)</span>
                </td>
                <td><?= htmlspecialchars($descText) ?></td>
                <td><?= htmlspecialchars(formatRideDateShort($rep['departureDate'] ?? '')) ?></td>
                <td><?= htmlspecialchars((string)($rep['stars'] ?? '–')) ?> &#9733;</td>
                <td><span class="tag <?= $badgeClass ?>"><?= htmlspecialchars($stLabel) ?></span></td>
                <td>
                  <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
                    <button
                      type="button"
                      class="b gh js-select-report"
                      style="margin:0"
                      data-ratingid="<?= htmlspecialchars($rep['ratingID']) ?>"
                      data-rideid="<?= htmlspecialchars($rep['rideID']) ?>"
                      data-driverid="<?= htmlspecialchars($rep['driverID']) ?>"
                      data-drivername="<?= htmlspecialchars($rep['driverName'] ?? '–') ?>"
                      data-passengerid="<?= htmlspecialchars($rep['passengerID']) ?>"
                      data-passengername="<?= htmlspecialchars($rep['passengerName'] ?? '–') ?>"
                      data-reporterid="<?= htmlspecialchars($rep['reporterID']) ?>"
                      data-reportername="<?= htmlspecialchars($rep['reporterName'] ?? $rep['reporterID']) ?>"
                      data-raterrole="<?= htmlspecialchars($rep['raterRole']) ?>"
                      data-reportedid="<?= htmlspecialchars($rep['reportedID']) ?>"
                      data-reportedname="<?= htmlspecialchars($rep['reportedName'] ?? $rep['reportedID']) ?>"
                      data-reportedrole="<?= htmlspecialchars($rep['reportedRole']) ?>"
                      data-stars="<?= htmlspecialchars((string)($rep['stars'] ?? '–')) ?>"
                      data-description="<?= htmlspecialchars($descText) ?>"
                      data-status="<?= htmlspecialchars($stLabel) ?>"
                      data-rawstatus="<?= htmlspecialchars($rawStatus) ?>"
                      data-ridemeta="<?= htmlspecialchars(trim($rideMeta)) ?>">
                      View
                    </button>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </table>
      </div>

      <div class="card" id="reportDetailCard" style="margin:0">
        <b style="font-size:17px">Report details</b>
        <?php if ($activeReport === null): ?>
          <p class="sub" style="margin-top:10px">Select a report to inspect booking, driver, and reason details.</p>
        <?php else: ?>
          <?php
            $actRawStatus = trim((string)($activeReport['reportStatus'] ?? ''));
            $actStatusLabel = ($actRawStatus !== '') ? $actRawStatus : 'Pending';
            $actDesc = ($activeReport['description'] !== null && trim((string)$activeReport['description']) !== '')
                ? trim((string)$activeReport['description'])
                : '–';
            $actRideMeta = ($activeReport['stationName'] ?? ($activeReport['stationID'] ?? '–')) . ' · ' . ($activeReport['departureDate'] ?? '') . ' ' . ($activeReport['arrivalLeavingTime'] ?? '');
          ?>
          <div style="margin-top:10px">
            <div class="rep-detail-row">
              <span class="rep-detail-k">Rating ID</span>
              <span class="rep-detail-v" id="detRatingID"><?= htmlspecialchars($activeReport['ratingID']) ?></span>
            </div>
            <div class="rep-detail-row">
              <span class="rep-detail-k">Booking &amp; Ride</span>
              <span class="rep-detail-v" id="detBookingRide"><?= htmlspecialchars($activeReport['bookingID'] . ' · ' . $activeReport['rideID']) ?></span>
            </div>
            <div class="rep-detail-row">
              <span class="rep-detail-k">Driver ID</span>
              <span class="rep-detail-v" id="detDriver"><?= htmlspecialchars($activeReport['driverID'] . ' · ' . ($activeReport['driverName'] ?? '–')) ?></span>
            </div>
            <div class="rep-detail-row">
              <span class="rep-detail-k">Reporter</span>
              <span class="rep-detail-v" id="detReporter"><?= htmlspecialchars(($activeReport['reporterName'] ?? $activeReport['reporterID']) . ' · ' . $activeReport['reporterID'] . ' (' . $activeReport['raterRole'] . ')') ?></span>
            </div>
            <div class="rep-detail-row">
              <span class="rep-detail-k">Reported</span>
              <span class="rep-detail-v" id="detReported"><?= htmlspecialchars(($activeReport['reportedName'] ?? $activeReport['reportedID']) . ' · ' . $activeReport['reportedID'] . ' (' . $activeReport['reportedRole'] . ')') ?></span>
            </div>
            <div class="rep-detail-row">
              <span class="rep-detail-k">Ride</span>
              <span class="rep-detail-v" id="detRideMeta"><?= htmlspecialchars(trim($actRideMeta)) ?></span>
            </div>
            <div class="rep-detail-row">
              <span class="rep-detail-k">Stars &amp; Status</span>
              <span class="rep-detail-v" id="detStarsStatus"><?= htmlspecialchars(($activeReport['stars'] ?? '–') . ' / 5 · ' . $actStatusLabel) ?></span>
            </div>
          </div>

          <div style="margin-top:12px">
            <span class="rep-detail-k">Description / Reason</span>
            <div class="rep-quote-box" id="detDescription"><?= htmlspecialchars($actDesc) ?></div>
          </div>

          <form method="POST" action="reports.php?status=<?= urlencode($statusFilter) ?>" class="js-report-action-form" style="margin-top:14px">
            <input type="hidden" name="action" value="update_report_status" />
            <input type="hidden" name="ratingID" id="detFormRatingID" value="<?= htmlspecialchars($activeReport['ratingID']) ?>" />
            <label for="detStatusSelect" style="display:block;margin-bottom:6px">Action status</label>
            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
              <select id="detStatusSelect" name="status" style="margin:0">
                <option value="Warn" <?= $actRawStatus === 'Warn' ? 'selected' : '' ?>>Warn</option>
                <option value="Suspend" <?= $actRawStatus === 'Suspend' ? 'selected' : '' ?>>Suspend</option>
                <option value="Reviewed" <?= $actRawStatus === 'Reviewed' ? 'selected' : '' ?>>Reviewed</option>
              </select>
              <button type="submit" class="b" style="margin:0">Save status</button>
            </div>
          </form>
        <?php endif; ?>
      </div>
    </div>
  </main>

  <script src="reports.js"></script>
</body>
</html>