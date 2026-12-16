<?php
$requiredRole = 'Admin';
$pageTitle    = 'Driver Verification';
$activePage   = 'verify';
$base         = '../';
$extraCss     = ['admin/admin.css'];

require_once __DIR__ . '/../dbconn.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $userId = trim($_POST['user_id'] ?? '');

    if ($action === 'approve_driver' && $userId !== '') {
        $today = date('Y-m-d');
        $stmt = $conn->prepare("UPDATE `driver` SET `verifyStatus` = 'Approved', `verifyReason` = NULL, `verifiedDate` = ? WHERE `userID` = ?");
        $stmt->bind_param('ss', $today, $userId);
        $stmt->execute();

        $uStmt = $conn->prepare("UPDATE `user` SET `status` = 'Active' WHERE `userID` = ?");
        $uStmt->bind_param('s', $userId);
        $uStmt->execute();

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
        $stmt = $conn->prepare("UPDATE `driver` SET `verifyStatus` = 'Rejected', `verifyReason` = ?, `verifiedDate` = ? WHERE `userID` = ?");
        $stmt->bind_param('sss', $reason, $today, $userId);
        $stmt->execute();

        header("Location: driver-verification.php?tab=Pending");
        exit;
    }

    if ($action === 'set_pending' && $userId !== '') {
        $stmt = $conn->prepare("UPDATE `driver` SET `verifyStatus` = 'Pending', `verifyReason` = NULL, `verifiedDate` = NULL WHERE `userID` = ?");
        $stmt->bind_param('s', $userId);
        $stmt->execute();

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

function getInitials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name));
    $initials = '';
    foreach ($parts as $p) {
        if ($p !== '') {
            $initials .= strtoupper(substr($p, 0, 1));
        }
        if (strlen($initials) === 2) break;
    }
    return $initials !== '' ? $initials : 'DR';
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
<link rel="stylesheet" href="admin.css" />
<style>
  main#main.dv-page {
    display: block !important;
    width: 100% !important;
    max-width: 1280px !important;
    margin: 0 auto !important;
    padding: 20px 24px 36px !important;
    box-sizing: border-box !important;
  }
  .dv-page-title {
    margin: 0 0 8px !important;
    font-size: 20px !important;
    font-weight: 800 !important;
    color: var(--hd) !important;
  }
  .dv-tabs {
    display: flex !important;
    gap: 8px !important;
    flex-wrap: wrap !important;
    margin-bottom: 10px !important;
  }
  .dv-tab {
    display: inline-flex !important;
    align-items: center !important;
    padding: 5px 14px !important;
    border-radius: 999px !important;
    text-decoration: none !important;
    font-weight: 700 !important;
    font-size: 13px !important;
    border: 1px solid var(--bd) !important;
    background: var(--chip) !important;
    color: var(--tx) !important;
  }
  .dv-tab.active {
    background: var(--ac) !important;
    color: var(--onac) !important;
    border-color: var(--ac) !important;
  }
  .dv-grid {
    display: grid !important;
    grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
    gap: 20px !important;
    width: 100% !important;
    align-items: start !important;
  }
  @media (max-width: 900px) {
    .dv-grid {
      grid-template-columns: 1fr !important;
    }
  }
  .dv-card {
    width: 100% !important;
    background: var(--card) !important;
    border: 1px solid var(--bd) !important;
    border-radius: 14px !important;
    padding: 12px 16px !important;
    box-shadow: 0 3px 0 var(--shadow) !important;
    box-sizing: border-box !important;
  }
  .dv-head {
    display: flex !important;
    align-items: center !important;
    gap: 8px !important;
    margin-bottom: 8px !important;
  }
  .dv-avatar {
    width: 28px !important;
    height: 28px !important;
    border-radius: 50% !important;
    background: var(--acc) !important;
    border: 1px solid var(--bd) !important;
    color: var(--hd) !important;
    display: inline-flex !important;
    align-items: center !important;
    justify-content: center !important;
    font-size: 11px !important;
    font-weight: 800 !important;
    flex-shrink: 0 !important;
  }
  .dv-name {
    font-size: 15px !important;
    font-weight: 700 !important;
    color: var(--hd) !important;
  }
  .dv-uid {
    font-size: 12.5px !important;
    color: var(--mu) !important;
  }
  .dv-photos {
    display: grid !important;
    grid-template-columns: 1fr 1fr !important;
    gap: 10px !important;
    margin-bottom: 8px !important;
  }
  .dv-photo-slot {
    border: 1px dashed var(--bd) !important;
    border-radius: 10px !important;
    height: 82px !important;
    display: flex !important;
    align-items: center !important;
    justify-content: center !important;
    overflow: hidden !important;
    background: var(--chip) !important;
    cursor: pointer !important;
  }
  .dv-photo-slot img {
    width: 100% !important;
    height: 100% !important;
    object-fit: cover !important;
    display: block !important;
  }
  .dv-photo-placeholder {
    font-size: 12px !important;
    color: var(--mu) !important;
    text-align: center !important;
    padding: 6px !important;
  }
  .dv-photo-caption {
    text-align: center !important;
    font-size: 11px !important;
    color: var(--mu) !important;
    margin-top: 3px !important;
  }
  .dv-meta {
    display: grid !important;
    grid-template-columns: 85px 1fr !important;
    row-gap: 3px !important;
    column-gap: 10px !important;
    font-size: 13px !important;
    margin-bottom: 8px !important;
  }
  .dv-meta-label {
    color: var(--mu) !important;
  }
  .dv-meta-val {
    font-weight: 600 !important;
    color: var(--tx) !important;
  }
  .dv-check-title {
    font-size: 12px !important;
    color: var(--mu) !important;
    font-weight: 600 !important;
    margin-bottom: 4px !important;
  }
  .dv-check-row {
    display: flex !important;
    align-items: center !important;
    gap: 6px !important;
    font-size: 12px !important;
    color: var(--tx) !important;
    margin: 0 0 4px !important;
    cursor: pointer !important;
  }
  .dv-check-row input[type="checkbox"] {
    width: 15px !important;
    height: 15px !important;
    margin: 0 !important;
    accent-color: var(--p1) !important;
  }
  .dv-reason-label {
    display: block !important;
    font-size: 12px !important;
    color: var(--mu) !important;
    font-weight: 600 !important;
    margin: 6px 0 4px !important;
  }
  .dv-textarea {
    width: 100% !important;
    min-height: 38px !important;
    height: 38px !important;
    border-radius: 10px !important;
    padding: 6px 10px !important;
    background: var(--chip) !important;
    border: 1px solid var(--bd) !important;
    color: var(--tx) !important;
    font-family: inherit !important;
    font-size: 12px !important;
    resize: vertical !important;
    box-sizing: border-box !important;
  }
  .dv-hint-err {
    text-align: right !important;
    font-size: 11px !important;
    color: var(--danger) !important;
    min-height: 0 !important;
    margin-top: 2px !important;
  }
  .dv-actions {
    display: flex !important;
    gap: 8px !important;
    margin-top: 4px !important;
    align-items: center !important;
  }
  .dv-btn-approve {
    background: var(--ac) !important;
    color: var(--onac) !important;
    border: 1px solid var(--ac) !important;
    border-radius: 999px !important;
    padding: 5px 14px !important;
    font-size: 12.5px !important;
    font-weight: 700 !important;
    cursor: pointer !important;
  }
  .dv-btn-reject {
    background: transparent !important;
    color: var(--danger) !important;
    border: 1.5px solid var(--danger) !important;
    border-radius: 999px !important;
    padding: 5px 14px !important;
    font-size: 12.5px !important;
    font-weight: 700 !important;
    cursor: pointer !important;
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
          $initials   = getInitials($d['name'] ?? '');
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
<script src="driver-verification.js"></script>
<?php include __DIR__ . '/../includes/footer.php'; ?>