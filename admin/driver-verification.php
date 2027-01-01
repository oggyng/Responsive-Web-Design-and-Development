<?php
$requiredRole = 'Admin';
$pageTitle    = 'Driver Verification';
$activePage   = 'verify';
$extraCss     = ['admin/admin.css'];

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../dbconn.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/../includes/notification.php';

// CHANGED: Resolve a readable target name for the user and driver history log.
function driverVerificationTargetName(mysqli $conn, string $userId): string {
    try {
        $stmt = $conn->prepare("SELECT name FROM `user` WHERE userID = ? LIMIT 1");
        $stmt->bind_param('s', $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        $name = trim((string)($row['name'] ?? ''));
        return $name !== '' ? $name : $userId;
    } catch (Throwable $e) {
        return $userId;
    }
}

function cancelDriverFutureRides(mysqli $conn, string $driverID): void {
    $stmt = $conn->prepare("SELECT b.bookingID, b.passengerID, r.departureDate, r.arrivalLeavingTime
        FROM `booking` b
        JOIN `ride` r ON r.rideID = b.rideID
        WHERE r.driverID = ? AND b.status IN ('Pending', 'Confirmed')
        AND TIMESTAMP(r.departureDate, r.arrivalLeavingTime) > NOW()");
    $stmt->bind_param('s', $driverID);
    $stmt->execute();
    $bookings = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    foreach ($bookings as $b) {
        $cancel = $conn->prepare("UPDATE `booking` SET `status` = 'Cancelled' WHERE `bookingID` = ?");
        $cancel->bind_param('s', $b['bookingID']);
        $cancel->execute();
        $cancel->close();
        $rideLabel = date('D, d M', strtotime($b['departureDate'])) . ' ' . date('h:i A', strtotime($b['arrivalLeavingTime']));
        addNotification($conn, $b['passengerID'], 'Ride cancelled', 'Your ride on ' . $rideLabel . ' was cancelled because the driver is no longer verified.');
    }

    $stmt = $conn->prepare("SELECT `loyalID`, `passengerID`, `day` FROM `loyal` WHERE `driverID` = ? AND `status` IN ('Pending', 'Ongoing')");
    $stmt->bind_param('s', $driverID);
    $stmt->execute();
    $loyals = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    foreach ($loyals as $l) {
        $cancel = $conn->prepare("UPDATE `loyal` SET `status` = 'Cancelled' WHERE `loyalID` = ?");
        $cancel->bind_param('s', $l['loyalID']);
        $cancel->execute();
        $cancel->close();
        addNotification($conn, $l['passengerID'], 'Loyal ride ended', 'Your weekly ride on ' . $l['day'] . ' has ended because the driver is no longer verified.');
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $userId = trim($_POST['user_id'] ?? '');

    if ($action === 'approve_driver' && $userId !== '') {
        $today = date('Y-m-d');
        $targetName = driverVerificationTargetName($conn, $userId);
        $stmt = $conn->prepare("UPDATE `driver` SET `verifyStatus` = 'Approved', `verifyReason` = NULL, `verifiedDate` = ? WHERE `userID` = ?");
        $stmt->bind_param('ss', $today, $userId);
        $stmt->execute();
        $changed = $stmt->affected_rows > 0;
        $stmt->close();

        $uStmt = $conn->prepare("UPDATE `user` SET `status` = 'Active' WHERE `userID` = ? AND `status` <> 'Suspended'");
        $uStmt->bind_param('s', $userId);
        $uStmt->execute();
        $uStmt->close();
        // Notify the driver after approval.
        if ($changed) {
            addNotification($conn, $userId, 'Driver verification approved', 'Your driver verification has been approved.');
            // CHANGED: Record approval in the shared user/driver history.
            append_admin_log('Approved driver verification', $userId, $targetName, 'Driver Verification', 'Verification approved');
        }

        header("Location: driver-verification.php?tab=Pending");
        exit;
    }

    if ($action === 'reject_driver' && $userId !== '') {
        $reason = trim($_POST['verify_reason'] ?? '');
        if ($reason === '') {
            header("Location: driver-verification.php?tab=Pending");
            exit;
        }

        $today = date('Y-m-d');
        $targetName = driverVerificationTargetName($conn, $userId);
        $stmt = $conn->prepare("UPDATE `driver` SET `verifyStatus` = 'Rejected', `verifyReason` = ?, `verifiedDate` = ? WHERE `userID` = ?");
        $stmt->bind_param('sss', $reason, $today, $userId);
        $stmt->execute();
        $changed = $stmt->affected_rows > 0;
        $stmt->close();
        // Include the rejection reason in the driver's notification.
        if ($changed) {
            addNotification($conn, $userId, 'Driver verification rejected', 'Your driver verification was rejected. Reason: ' . $reason);
            cancelDriverFutureRides($conn, $userId);
            // CHANGED: Record rejection and its reason in the shared history.
            append_admin_log('Rejected driver verification', $userId, $targetName, 'Driver Verification', 'Reason: ' . $reason);
        }

        header("Location: driver-verification.php?tab=Pending");
        exit;
    }

    if ($action === 'set_pending' && $userId !== '') {
        $targetName = driverVerificationTargetName($conn, $userId);
        $stmt = $conn->prepare("UPDATE `driver` SET `verifyStatus` = 'Pending', `verifyReason` = NULL, `verifiedDate` = NULL WHERE `userID` = ?");
        $stmt->bind_param('s', $userId);
        $stmt->execute();
        $changed = $stmt->affected_rows > 0;
        $stmt->close();
        if ($changed) {
            addNotification($conn, $userId, 'Driver verification reopened', 'Your driver verification is pending again. Your upcoming rides and weekly rides were cancelled.');
            cancelDriverFutureRides($conn, $userId);
            // CHANGED: Record re-opening a driver's verification in the shared history.
            append_admin_log('Returned driver verification to Pending', $userId, $targetName, 'Driver Verification', 'Verification moved to Pending');
        }

        header("Location: driver-verification.php?tab=Pending");
        exit;
    }
}

$tab = $_GET['tab'] ?? 'Pending';
if (!in_array($tab, ['Pending', 'Approved', 'Rejected'], true)) {
    $tab = 'Pending';
}

$counts = ['Pending' => 0, 'Approved' => 0, 'Rejected' => 0];
$countRes = $conn->query("SELECT `verifyStatus`, COUNT(*) AS total FROM `driver` GROUP BY `verifyStatus`");
if ($countRes) {
    while ($cRow = $countRes->fetch_assoc()) {
        $st = $cRow['verifyStatus'] ?? '';
        if (isset($counts[$st])) {
            $counts[$st] = (int)$cRow['total'];
        }
    }
}

$drivers = [];
$sql = "SELECT
            d.`userID`,
            d.`carPlateNumber`,
            d.`carImagePath`,
            d.`driverLicenseImagePath`,
            d.`verifyStatus`,
            d.`verifyReason`,
            d.`verifiedDate`,
            d.`maxSeat`,
            d.`preferredPrice`,
            u.`name`,
            u.`gender`,
            u.`phoneNumber`,
            u.`status` AS `userStatus`,
            u.`stationID`,
            s.`stationName`
        FROM `driver` d
        INNER JOIN `user` u ON d.`userID` = u.`userID`
        LEFT JOIN `station` s ON u.`stationID` = s.`stationID`
        WHERE d.`verifyStatus` = ?
        ORDER BY d.`userID` ASC";

$stmt = $conn->prepare($sql);
$stmt->bind_param('s', $tab);
$stmt->execute();
$res = $stmt->get_result();
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $drivers[] = $row;
    }
}

function resolveMediaUrl(string $path, string $base = '../'): string
{
    $clean = trim($path);
    if ($clean === '') {
        return '';
    }
    if (preg_match('#^(https?://|/)#i', $clean)) {
        return $clean;
    }
    $normalized = ltrim(str_replace('\\', '/', $clean), '/');
    if (str_starts_with($normalized, 'Learn/')) {
        $normalized = substr($normalized, 6);
    }
    if (str_starts_with($normalized, '../')) {
        $fsPath = __DIR__ . '/' . $normalized;
        return file_exists($fsPath) ? $normalized : '';
    }
    $fsPath = __DIR__ . '/../' . $normalized;
    return file_exists($fsPath) ? ($base . $normalized) : '';
}

include __DIR__ . '/../includes/head.php';
include __DIR__ . '/../includes/header.php';
?>
<style>
  main#main.dv-page {
    display: block;
    width: 100%;
    max-width: 1280px;
    margin: 0 auto;
    padding: 20px 24px 36px;
  }
  main#main.dv-page .dv-page-title {
    margin: 0 0 8px;
    font-size: 20px;
    font-weight: 800;
    color: var(--hd);
  }
  main#main.dv-page .dv-tabs {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
    margin-bottom: 10px;
  }
  main#main.dv-page .dv-tab {
    display: inline-flex;
    align-items: center;
    padding: 5px 14px;
    border-radius: 999px;
    text-decoration: none;
    font-weight: 700;
    font-size: 13px;
    border: 1px solid var(--bd);
    background: var(--chip);
    color: var(--tx);
  }
  main#main.dv-page .dv-tab.active {
    background: var(--ac);
    color: var(--onac);
    border-color: var(--ac);
  }
  main#main.dv-page .dv-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 20px;
    width: 100%;
    align-items: start;
  }
  @media (max-width: 900px) {
    main#main.dv-page .dv-grid {
      grid-template-columns: 1fr;
    }
  }
  main#main.dv-page .dv-card {
    width: 100%;
    background: var(--card);
    border: 1px solid var(--bd);
    border-radius: 14px;
    padding: 12px 16px;
    box-shadow: 0 3px 0 var(--shadow);
  }
  main#main.dv-page .dv-head {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 8px;
  }
  main#main.dv-page .dv-avatar {
    width: 28px;
    height: 28px;
    border-radius: 50%;
    background: var(--acc);
    border: 1px solid var(--bd);
    color: var(--hd);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 11px;
    font-weight: 800;
    flex-shrink: 0;
  }
  main#main.dv-page .dv-name {
    font-size: 15px;
    font-weight: 700;
    color: var(--hd);
  }
  main#main.dv-page .dv-uid {
    font-size: 12.5px;
    color: var(--mu);
  }
  main#main.dv-page .dv-photos {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 10px;
    margin-bottom: 8px;
  }
  main#main.dv-page .dv-photo-slot {
    border: 1px dashed var(--bd);
    border-radius: 10px;
    height: 82px;
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    background: var(--chip);
    cursor: pointer;
  }
  main#main.dv-page .dv-photo-slot img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
  }
  main#main.dv-page .dv-photo-placeholder {
    font-size: 12px;
    color: var(--mu);
    text-align: center;
    padding: 6px;
  }
  main#main.dv-page .dv-photo-caption {
    text-align: center;
    font-size: 11px;
    color: var(--mu);
    margin-top: 3px;
  }
  main#main.dv-page .dv-meta {
    display: grid;
    grid-template-columns: 85px 1fr;
    row-gap: 3px;
    column-gap: 10px;
    font-size: 13px;
    margin-bottom: 8px;
  }
  main#main.dv-page .dv-meta-label {
    color: var(--mu);
  }
  main#main.dv-page .dv-meta-val {
    font-weight: 600;
    color: var(--tx);
  }
  main#main.dv-page .dv-check-title {
    font-size: 12px;
    color: var(--mu);
    font-weight: 600;
    margin-bottom: 4px;
  }
  main#main.dv-page .dv-check-row {
    display: flex;
    align-items: center;
    gap: 6px;
    font-size: 12px;
    color: var(--tx);
    margin: 0 0 4px;
    cursor: pointer;
  }
  main#main.dv-page .dv-check-row input[type="checkbox"] {
    width: 15px;
    height: 15px;
    margin: 0;
    accent-color: var(--p1);
  }
  main#main.dv-page .dv-reason-label {
    display: block;
    font-size: 12px;
    color: var(--mu);
    font-weight: 600;
    margin: 6px 0 4px;
  }
  main#main.dv-page .dv-textarea {
    width: 100%;
    min-height: 38px;
    height: 38px;
    border-radius: 10px;
    padding: 6px 10px;
    background: var(--chip);
    border: 1px solid var(--bd);
    color: var(--tx);
    font-family: inherit;
    font-size: 12px;
    resize: vertical;
  }
  main#main.dv-page .dv-hint-err {
    text-align: right;
    font-size: 11px;
    color: var(--danger);
    min-height: 0;
    margin-top: 2px;
  }
  main#main.dv-page .dv-actions {
    display: flex;
    gap: 8px;
    margin-top: 4px;
    align-items: center;
  }
  main#main.dv-page .dv-btn-approve {
    background: var(--ac);
    color: var(--onac);
    border: 1px solid var(--ac);
    border-radius: 999px;
    padding: 5px 14px;
    font-size: 12.5px;
    font-weight: 700;
    cursor: pointer;
  }
  main#main.dv-page .dv-btn-reject {
    background: transparent;
    color: var(--danger);
    border: 1.5px solid var(--danger);
    border-radius: 999px;
    padding: 5px 14px;
    font-size: 12.5px;
    font-weight: 700;
    cursor: pointer;
  }
</style>

<main id="main" class="dv-page">
  <h1 class="dv-page-title">Driver Verification</h1>

  <div class="dv-tabs">
    <a class="dv-tab <?= $tab === 'Pending' ? 'active' : '' ?>" href="driver-verification.php?tab=Pending">
      Pending (<?= $counts['Pending'] ?>)
    </a>
    <a class="dv-tab <?= $tab === 'Approved' ? 'active' : '' ?>" href="driver-verification.php?tab=Approved">
      Approved (<?= $counts['Approved'] ?>)
    </a>
    <a class="dv-tab <?= $tab === 'Rejected' ? 'active' : '' ?>" href="driver-verification.php?tab=Rejected">
      Rejected (<?= $counts['Rejected'] ?>)
    </a>
  </div>

  <?php if (empty($drivers)): ?>
    <div class="dv-card">
      <div class="dv-uid">No <?= htmlspecialchars(strtolower($tab)) ?> driver records found.</div>
    </div>
  <?php else: ?>
    <div class="dv-grid">
      <?php foreach ($drivers as $idx => $d): ?>
        <?php
          $initials   = adminGetInitials($d['name'] ?? '', 'DR');
          $plate      = $d['carPlateNumber'] ?? '';
          $driverName = $d['name'] ?? '';
          $uid        = $d['userID'] ?? '';
          $carUrl     = resolveMediaUrl((string)($d['carImagePath'] ?? ''), $base);
          $licUrl     = resolveMediaUrl((string)($d['driverLicenseImagePath'] ?? ''), $base);
          $chkPlateId = "chk_plate_" . $idx;
          $chkLicId   = "chk_lic_" . $idx;
        ?>
        <div class="dv-card">
          <div class="dv-head">
            <span class="dv-avatar"><?= htmlspecialchars($initials) ?></span>
            <span class="dv-name"><?= htmlspecialchars($driverName) ?></span>
            <span class="dv-uid"><?= htmlspecialchars($uid) ?></span>
          </div>

          <div class="dv-photos">
            <div>
              <div
                class="dv-photo-slot"
                onclick="openDocModal('Car plate photo — <?= htmlspecialchars(addslashes($driverName)) ?>', '<?= htmlspecialchars(addslashes($carUrl)) ?>')"
              >
                <?php if ($carUrl !== ''): ?>
                  <img src="<?= htmlspecialchars($carUrl) ?>" alt="Car plate photo">
                <?php else: ?>
                  <span class="dv-photo-placeholder">Car plate photo</span>
                <?php endif; ?>
              </div>
              <div class="dv-photo-caption">Car plate</div>
            </div>

            <div>
              <div
                class="dv-photo-slot"
                onclick="openDocModal('Driving licence photo — <?= htmlspecialchars(addslashes($driverName)) ?>', '<?= htmlspecialchars(addslashes($licUrl)) ?>')"
              >
                <?php if ($licUrl !== ''): ?>
                  <img src="<?= htmlspecialchars($licUrl) ?>" alt="Driving licence photo">
                <?php else: ?>
                  <span class="dv-photo-placeholder">Driving licence photo</span>
                <?php endif; ?>
              </div>
              <div class="dv-photo-caption">Driving licence</div>
            </div>
          </div>

          <div class="dv-meta">
            <span class="dv-meta-label">Plate no.</span>
            <span class="dv-meta-val"><?= htmlspecialchars($plate) ?></span>

            <span class="dv-meta-label">Seats</span>
            <span class="dv-meta-val"><?= htmlspecialchars((string)($d['maxSeat'] ?? '')) ?></span>

            <span class="dv-meta-label">Price</span>
            <span class="dv-meta-val">RM <?= htmlspecialchars(number_format((float)($d['preferredPrice'] ?? 0), 2)) ?></span>

            <span class="dv-meta-label">Station</span>
            <span class="dv-meta-val"><?= htmlspecialchars($d['stationName'] ?: ($d['stationID'] ?? '')) ?></span>
          </div>

          <?php if ($tab === 'Pending'): ?>
            <div class="dv-check-title">Check before approving</div>
            <label class="dv-check-row" for="<?= $chkPlateId ?>">
              <input type="checkbox" id="<?= $chkPlateId ?>" class="dv-chk-plate">
              <span>Plate in the photo matches <?= htmlspecialchars($plate) ?></span>
            </label>
            <label class="dv-check-row" for="<?= $chkLicId ?>">
              <input type="checkbox" id="<?= $chkLicId ?>" class="dv-chk-lic">
              <span>Licence is valid and matches <?= htmlspecialchars($driverName) ?></span>
            </label>

            <form method="POST" class="dv-verify-form">
              <input type="hidden" name="user_id" value="<?= htmlspecialchars($uid) ?>">
              <label class="dv-reason-label" for="reason_<?= $idx ?>">Reason for rejecting (the driver will see this)</label>
              <textarea
                id="reason_<?= $idx ?>"
                name="verify_reason"
                class="dv-textarea"
                placeholder="e.g. The plate in the photo doesn't match, or the licence has expired..."
              ><?= htmlspecialchars($d['verifyReason'] ?? '') ?></textarea>
              <div class="dv-hint-err"></div>

              <div class="dv-actions">
                <button type="submit" name="action" value="approve_driver" class="dv-btn-approve">Approve</button>
                <button type="submit" name="action" value="reject_driver" class="dv-btn-reject">Reject</button>
              </div>
            </form>
          <?php elseif ($tab === 'Approved'): ?>
            <div class="dv-uid" style="margin-top:8px">
              Status: <b>Approved</b><?= !empty($d['verifiedDate']) ? ' on ' . htmlspecialchars($d['verifiedDate']) : '' ?>
            </div>
            <form method="POST" style="margin-top:12px">
              <input type="hidden" name="action" value="set_pending">
              <input type="hidden" name="user_id" value="<?= htmlspecialchars($uid) ?>">
              <button type="submit" class="b gh">Move to Pending</button>
            </form>
          <?php else: ?>
            <div class="dv-uid" style="margin-top:8px">
              Status: <b>Rejected</b><?= !empty($d['verifiedDate']) ? ' on ' . htmlspecialchars($d['verifiedDate']) : '' ?>
            </div>
            <?php if (!empty($d['verifyReason'])): ?>
              <div class="dv-uid" style="margin-top:4px">Reason: <?= htmlspecialchars($d['verifyReason']) ?></div>
            <?php endif; ?>
            <form method="POST" style="margin-top:12px">
              <input type="hidden" name="action" value="set_pending">
              <input type="hidden" name="user_id" value="<?= htmlspecialchars($uid) ?>">
              <button type="submit" class="b gh">Move to Pending</button>
            </form>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</main>

<div id="modal" onclick="if (event.target == this) closeModal();"><div class="card" id="mc"></div></div>
<div id="toast"></div>
<script src="admin.js"></script>
<script src="driver-verification.js"></script>
<?php include __DIR__ . '/../includes/footer.php'; ?>