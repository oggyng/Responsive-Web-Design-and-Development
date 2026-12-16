<?php
date_default_timezone_set('Asia/Kuala_Lumpur');
if(session_status() === PHP_SESSION_NONE){
  session_start();
}
require_once 'dbcon.php';
$requiredrole = 'Admin';
$pageTitle = 'Users';
$activePage = 'users';
require_once __DIR__ . '/../dbconn.php';
include "/../includes/header.php";
include "/../includes/footer.php";

$tab = $_GET['tab'] ?? 'manage';
$allowedTabs = ['manage', 'create', 'history'];
if (!in_array($tab, $allowedTabs, true)) {
    $tab = 'manage';
}

$search = trim($_GET['q'] ?? '');
$roleFilter = $_GET['role'] ?? 'All';
$flashError = '';
$flashSuccess = '';

function sanitize_log_field(string $val): string {
    return str_replace(["\t", "\r", "\n"], ' ', trim($val));
}

function current_log_week(): string {
    // Finds the start date (YYYY-MM-DD) of the current Wednesday-to-Tuesday cycle
    $ts = (date('l') === 'Wednesday')
        ? strtotime('today')
        : strtotime('last Wednesday');
    return date('Y-m-d', $ts);
}

function sync_weekly_log_file(string $logPath): void {
    $weekKey = current_log_week();
    $headerLine = "#WEEK:" . $weekKey . "\n";

    if (!is_file($logPath)) {
        file_put_contents($logPath, $headerLine, LOCK_EX);
        return;
    }

    $handle = fopen($logPath, 'c+');
    if ($handle === false) {
        return;
    }

    if (flock($handle, LOCK_EX)) {
        $firstLine = fgets($handle);
        if (trim((string)$firstLine) !== '#WEEK:' . $weekKey) {
            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, $headerLine);
        }
        fflush($handle);
        flock($handle, LOCK_UN);
    }
    fclose($handle);
}

function append_admin_log(string $action, string $targetID, string $targetName, string $source, string $details): void {
    $logPath = __DIR__ . '/admin_action_log.txt';
    sync_weekly_log_file($logPath);

    $line = implode("\t", [
        date('Y-m-d H:i:s'),
        sanitize_log_field($action),
        sanitize_log_field($targetID),
        sanitize_log_field($targetName),
        sanitize_log_field($source),
        sanitize_log_field($details),
    ]) . "\n";

    file_put_contents($logPath, $line, FILE_APPEND | LOCK_EX);
}

function read_admin_logs(): array {
    $logPath = __DIR__ . '/admin_action_log.txt';
    sync_weekly_log_file($logPath);

    if (!is_file($logPath)) {
        return [];
    }

    $lines = file($logPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (!is_array($lines) || empty($lines)) {
        return [];
    }

    $rows = [];
    foreach (array_reverse($lines) as $line) {
        if (strpos($line, '#WEEK:') === 0) {
            continue;
        }
        $parts = explode("\t", $line);
        if (count($parts) < 6) {
            continue;
        }
        $rows[] = [
            'timestamp'  => $parts[0],
            'action'     => $parts[1],
            'targetID'   => $parts[2],
            'targetName' => $parts[3],
            'source'     => $parts[4],
            'details'    => $parts[5],
        ];
    }

    return $rows;
}

$userCols = [];
$colRes = $conn->query("SHOW COLUMNS FROM `user`");
if ($colRes) {
    while ($c = $colRes->fetch_assoc()) {
        $userCols[$c['Field']] = true;
    }
}
$hasRoleCol = isset($userCols['role']);
$hasPassCol = isset($userCols['password']);
$hasDobCol  = isset($userCols['dob']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'edit_user') {
        $userID = trim($_POST['userID'] ?? '');
        $name = trim($_POST['name'] ?? '');
        $phone = trim($_POST['phoneNumber'] ?? '');

        if ($userID === '' || $name === '') {
            $flashError = "Name cannot be empty.";
        } else {
            $stmt = $conn->prepare("UPDATE `user` SET name = ?, phoneNumber = ? WHERE userID = ?");
            $stmt->bind_param("sss", $name, $phone, $userID);
            $stmt->execute();
            $stmt->close();
            $_SESSION['users_flash'] = 'Profile updated.';
            header("Location: users.php?tab=manage");
            exit;

            $phoneDisplay = ($phone !== '') ? $phone : '–';
            append_admin_log(
                'Edited profile',
                $userID,
                $name,
                'Manage Users',
                'Updated name to "' . $name . '" · Contact: ' . $phoneDisplay
            );

            header("Location: users.php?tab=manage&msg=updated");
            exit;
        }
    }

    if ($action === 'toggle_status') {
        $userID = trim($_POST['userID'] ?? '');
        $currentStatus = trim($_POST['currentStatus'] ?? 'Active');
        $newStatus = (strcasecmp($currentStatus, 'Suspended') === 0) ? 'Active' : 'Suspended';

        if ($userID !== '') {
            $targetName = $userID;
            $nStmt = $conn->prepare("SELECT name FROM `user` WHERE userID = ? LIMIT 1");
            if ($nStmt) {
                $nStmt->bind_param("s", $userID);
                $nStmt->execute();
                $nRow = $nStmt->get_result()->fetch_assoc();
                if ($nRow && !empty($nRow['name'])) {
                    $targetName = $nRow['name'];
                }
                $nStmt->close();
                $_SESSION['users_flash'] = ($newStatus === 'Suspended')
                ? 'User suspended.'
                : 'User reactivated.';
            header("Location: users.php?tab=manage");
            exit;
            }

            $stmt = $conn->prepare("UPDATE `user` SET status = ? WHERE userID = ?");
            $stmt->bind_param("ss", $newStatus, $userID);
            $stmt->execute();
            $stmt->close();

            $logAction = ($newStatus === 'Suspended') ? 'Suspended user' : 'Reactivated user';
            append_admin_log(
                $logAction,
                $userID,
                $targetName,
                'Manage Users',
                'Status changed from ' . $currentStatus . ' to ' . $newStatus
            );

            header("Location: users.php?tab=manage&msg=" . strtolower($newStatus));
            exit;
        }
    }

    if ($action === 'create_analytic') {
        $tab = 'create';
        $tpId = strtoupper(trim($_POST['userID'] ?? ''));
        $name = trim($_POST['name'] ?? '');
        $phone = trim($_POST['phoneNumber'] ?? '-');
        $gender = trim($_POST['gender'] ?? 'Other');

        if (!preg_match('/^TP\d{5,6}$/', $tpId) || $name === '') {
            $flashError = "Enter a valid TP ID (e.g. TP00009) and name.";
        } else {
            $chk = $conn->prepare("SELECT userID FROM `user` WHERE userID = ?");
            $chk->bind_param("s", $tpId);
            $chk->execute();
            $exists = $chk->get_result()->fetch_assoc();
            $chk->close();

            if ($exists) {
                $flashError = "That TP ID already exists.";
            } else {
                $status = 'Active';
                $hashedPass = password_hash('Welcome123!', PASSWORD_DEFAULT);

                if ($hasRoleCol && $hasPassCol && $hasDobCol) {
                    $role = 'Analytic';
                    $dob = '2000-01-01';
                    $stmt = $conn->prepare("INSERT INTO `user` (userID, name, gender, phoneNumber, dob, password, role, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                    $stmt->bind_param("ssssssss", $tpId, $name, $gender, $phone, $dob, $hashedPass, $role, $status);
                } elseif ($hasRoleCol && $hasPassCol) {
                    $role = 'Analytic';
                    $stmt = $conn->prepare("INSERT INTO `user` (userID, name, gender, phoneNumber, password, role, status) VALUES (?, ?, ?, ?, ?, ?, ?)");
                    $stmt->bind_param("sssssss", $tpId, $name, $gender, $phone, $hashedPass, $role, $status);
                } elseif ($hasRoleCol) {
                    $role = 'Analytic';
                    $stmt = $conn->prepare("INSERT INTO `user` (userID, name, gender, phoneNumber, role, status) VALUES (?, ?, ?, ?, ?, ?)");
                    $stmt->bind_param("ssssss", $tpId, $name, $gender, $phone, $role, $status);
                } else {
                    $stmt = $conn->prepare("INSERT INTO `user` (userID, name, gender, phoneNumber, status) VALUES (?, ?, ?, ?, ?)");
                    $stmt->bind_param("sssss", $tpId, $name, $gender, $phone, $status);
                }

                if ($stmt->execute()) {
                    $stmt->close();
                    $_SESSION['users_flash'] = 'Analytic account created.';
                    header("Location: users.php?tab=manage");
                    exit;
                    append_admin_log(
                        'Created Analytic account',
                        $tpId,
                        $name,
                        'Create Analytic Account',
                        'Gender: ' . $gender . ' · Contact: ' . ($phone !== '' ? $phone : '-')
                    );

                    header("Location: users.php?tab=manage&msg=created");
                    exit;
                } else {
                    $flashError = "Could not create account: " . $conn->error;
                    $stmt->close();
                }
            }
        }
    }
}

if (isset($_SESSION['users_flash'])) {
    $flashSuccess = (string)$_SESSION['users_flash'];
    unset($_SESSION['users_flash']);
}

$roleExpr = $hasRoleCol
    ? "COALESCE(NULLIF(u.role, ''), IF(EXISTS(SELECT 1 FROM ride r WHERE r.driverID = u.userID), 'Driver', 'Passenger'))"
    : "IF(EXISTS(SELECT 1 FROM ride r WHERE r.driverID = u.userID), 'Driver', 'Passenger')";

// Rating applies to Passenger (when rated by Driver) and Driver (when rated by Passenger).
// Using a derived table avoids row multiplication when a user has multiple rides or bookings.
$sql = "
    SELECT
        u.userID,
        u.name,
        u.gender,
        u.phoneNumber,
        u.status,
        u.stationID,
        s.stationName,
        {$roleExpr} AS userRole,
        ur.avgRating,
        COALESCE(ur.ratingCount, 0) AS ratingCount
    FROM `user` u
    LEFT JOIN station s ON u.stationID = s.stationID
    LEFT JOIN (
        SELECT
            ratedUserID,
            ROUND(AVG(stars), 1) AS avgRating,
            COUNT(*) AS ratingCount
        FROM (
            SELECT
                r.driverID AS ratedUserID,
                rt.stars
            FROM `rating` rt
            INNER JOIN `booking` b ON b.bookingID = rt.bookingID
            INNER JOIN `ride` r ON r.rideID = b.rideID
            WHERE rt.raterRole = 'Passenger'

            UNION ALL

            SELECT
                b.passengerID AS ratedUserID,
                rt.stars
            FROM `rating` rt
            INNER JOIN `booking` b ON b.bookingID = rt.bookingID
            WHERE rt.raterRole = 'Driver'
        ) AS all_ratings
        GROUP BY ratedUserID
    ) AS ur ON ur.ratedUserID = u.userID
    ORDER BY u.name ASC
";

$allUsers = [];
$res = $conn->query($sql);
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $allUsers[] = $row;
    }
}

// Flagged users: active Driver/Passenger users with at least 1 rating and average under 3.5
$flaggedUsers = array_filter($allUsers, function ($u) {
    $isActive = strcasecmp($u['status'] ?? 'Active', 'Active') === 0;
    $isRatedRole = in_array(strtolower($u['userRole'] ?? ''), ['driver', 'passenger'], true);
    $hasRatings = ((int)($u['ratingCount'] ?? 0)) > 0;
    $lowRating = ($u['avgRating'] !== null && $u['avgRating'] !== '' && (float)$u['avgRating'] < 3.5);
    return $isActive && $isRatedRole && $hasRatings && $lowRating;
});

$filteredUsers = array_filter($allUsers, function ($u) use ($search, $roleFilter) {
    $matchesRole = ($roleFilter === 'All') || (strcasecmp($u['userRole'], $roleFilter) === 0);
    $haystack = strtolower(($u['name'] ?? '') . ' ' . ($u['userID'] ?? '') . ' ' . ($u['phoneNumber'] ?? ''));
    $matchesSearch = ($search === '') || (strpos($haystack, strtolower($search)) !== false);
    return $matchesRole && $matchesSearch;
});

function getInitials($name) {
    $parts = preg_split('/\s+/', trim((string)$name));
    $initials = '';
    foreach (array_slice($parts, 0, 2) as $p) {
        if ($p !== '') {
            $initials .= strtoupper($p[0]);
        }
    }
    return $initials ?: '?';
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />
  <title>Users - CarPool University</title>
  <link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;600;800&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="CPU_Admin.css" />
</head>
<body>
  <main id="main">
    <h2 style="margin-bottom:4px">Users</h2>
    <p class="sub">View and modify user profiles, manage account statuses, or create new Analytic accounts.</p>

    <div class="tabs">
      <a href="users.php?tab=manage" class="b <?= $tab === 'manage' ? '' : 'gh' ?>" style="text-decoration:none">Manage Users</a>
      <a href="users.php?tab=create" class="b <?= $tab === 'create' ? '' : 'gh' ?>" style="text-decoration:none">Create Analytic Account</a>
      <a href="users.php?tab=history" class="b <?= $tab === 'history' ? '' : 'gh' ?>" style="text-decoration:none">History</a>
    </div>

    <?php if ($flashError !== ''): ?>
      <div class="card" style="border-color:var(--danger);color:var(--danger);font-weight:700">
        <?= htmlspecialchars($flashError) ?>
      </div>
    <?php elseif ($flashSuccess !== ''): ?>
      <div id="statusFlash" class="card" style="border-color:var(--p1);font-weight:700">
        <?= htmlspecialchars($flashSuccess) ?>
      </div>
    <?php endif; ?>

    <?php if ($tab === 'create'): ?>
      <div class="card" style="max-width:520px">
        <b>Create Analytic account</b>
        <p class="sub" style="margin:2px 0 0">We’ll set a hashed default password for them.</p>
        <form id="createAnalyticForm" method="POST" action="users.php?tab=create">
          <input type="hidden" name="action" value="create_analytic" />
          <label for="ai">Student ID (TP number)</label>
          <input id="ai" name="userID" placeholder="TP00009" required style="width:100%" value="<?= htmlspecialchars($_POST['userID'] ?? '') ?>" />

          <label for="an">Name</label>
          <input id="an" name="name" required style="width:100%" value="<?= htmlspecialchars($_POST['name'] ?? '') ?>" />

          <label for="ag">Gender</label>
          <select id="ag" name="gender" style="width:100%">
            <option value="Male">Male</option>
            <option value="Female">Female</option>
            <option value="Other">Other</option>
          </select>

          <label for="ap">Contact number</label>
          <input id="ap" name="phoneNumber" placeholder="01x-xxxxxxx" style="width:100%" value="<?= htmlspecialchars($_POST['phoneNumber'] ?? '') ?>" />

          <div id="createAnalyticErr" style="color:var(--danger);font-size:13px;font-weight:600;margin-top:8px"></div>

          <p style="margin-top:16px">
            <button type="submit" class="b">Create account</button>
          </p>
        </form>
      </div>

    <?php elseif ($tab === 'history'): ?>
      <?php $adminLogs = read_admin_logs(); ?>
      <div class="card wrap">
        <div>
          <b>Weekly admin action log</b>
          <span class="sub" style="margin:0"> · Resets every Wednesday without affecting database records</span>
        </div>
        </div>
        <table class="rt rt-log">
          <tr>
            <th>Time</th>
            <th>Action</th>
            <th>Target User</th>
            <th>Source</th>
            <th>Details</th>
          </tr>
          <?php if (empty($adminLogs)): ?>
            <tr><td colspan="5">No admin actions recorded this week.</td></tr>
          <?php else: ?>
            <?php foreach ($adminLogs as $log): ?>
              <?php
                $isBad = (stripos($log['action'], 'suspend') !== false) || (stripos($log['action'], 'warn') !== false);
              ?>
              <tr>
                <td><?= htmlspecialchars($log['timestamp']) ?></td>
                <td>
                  <span class="tag <?= $isBad ? 'bad' : '' ?>">
                    <?= htmlspecialchars($log['action']) ?>
                  </span>
                </td>
                <td>
                  <b><?= htmlspecialchars($log['targetName']) ?></b><br>
                  <span class="sub" style="margin:0"><?= htmlspecialchars($log['targetID']) ?></span>
                </td>
                <td><?= htmlspecialchars($log['source']) ?></td>
                <td><?= htmlspecialchars($log['details']) ?></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </table>
      </div>

    <?php else: ?>
      <?php if (!empty($flaggedUsers)): ?>
        <div class="card">
          <b>Flagged users</b> <span class="sub">(driver or passenger rating under 3.5)</span>
          <?php foreach ($flaggedUsers as $fu): ?>
            <?php $ratingDisplay = number_format((float)$fu['avgRating'], 1); ?>
            <div
              class="lr flag js-user-modal"
              style="cursor:pointer"
              data-edit="0"
              data-userid="<?= htmlspecialchars($fu['userID']) ?>"
              data-name="<?= htmlspecialchars($fu['name']) ?>"
              data-role="<?= htmlspecialchars($fu['userRole']) ?>"
              data-gender="<?= htmlspecialchars($fu['gender'] ?? '–') ?>"
              data-phone="<?= htmlspecialchars($fu['phoneNumber'] ?? '') ?>"
              data-station="<?= htmlspecialchars($fu['stationName'] ?? '–') ?>"
              data-rating="<?= htmlspecialchars($ratingDisplay) ?>">
              <span class="av"><?= htmlspecialchars(getInitials($fu['name'])) ?></span>
              <span class="lr-t">
                <b><?= htmlspecialchars($fu['name']) ?></b><br>
                <span class="sub" style="margin:0"><?= htmlspecialchars($fu['userRole']) ?> · Rating <?= htmlspecialchars($ratingDisplay) ?></span>
              </span>
              <span class="lr-b">
                <span style="display:inline-flex;align-items:center;gap:8px;flex-wrap:wrap">
                  <button
                    type="button"
                    class="b gh js-user-modal"
                    style="margin:0"
                    data-edit="0"
                    data-userid="<?= htmlspecialchars($fu['userID']) ?>"
                    data-name="<?= htmlspecialchars($fu['name']) ?>"
                    data-role="<?= htmlspecialchars($fu['userRole']) ?>"
                    data-gender="<?= htmlspecialchars($fu['gender'] ?? '–') ?>"
                    data-phone="<?= htmlspecialchars($fu['phoneNumber'] ?? '') ?>"
                    data-station="<?= htmlspecialchars($fu['stationName'] ?? '–') ?>"
                    data-rating="<?= htmlspecialchars($ratingDisplay) ?>">
                    View
                  </button>
                  <form method="POST" action="users.php?tab=manage" class="js-status-form" style="display:inline-flex;align-items:center;margin:0">
                    <input type="hidden" name="action" value="toggle_status" />
                    <input type="hidden" name="userID" value="<?= htmlspecialchars($fu['userID']) ?>" />
                    <input type="hidden" name="currentStatus" value="<?= htmlspecialchars($fu['status'] ?? 'Active') ?>" />
                    <button type="submit" class="b dg" style="margin:0">Suspend</button>
                  </form>
                </span>
              </span>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <form method="GET" action="users.php" class="tabs">
        <input type="hidden" name="tab" value="manage" />
        <input id="q" name="q" placeholder="Search name or ID" value="<?= htmlspecialchars($search) ?>" />
        <select id="f" name="role" onchange="this.form.submit()">
          <?php foreach (['All', 'Driver', 'Passenger', 'Analytic'] as $r): ?>
            <option value="<?= $r ?>" <?= $roleFilter === $r ? 'selected' : '' ?>><?= $r ?></option>
          <?php endforeach; ?>
        </select>
        <button type="submit" class="b gh">Search</button>
      </form>

      <div class="card wrap">
        <table class="rt rt-usr">
          <tr>
            <th>User</th>
            <th>Role</th>
            <th>Rating</th>
            <th>Status</th>
            <th>Actions</th>
          </tr>
          <?php if (empty($filteredUsers)): ?>
            <tr><td colspan="5">No users found.</td></tr>
          <?php else: ?>
            <?php foreach ($filteredUsers as $u): ?>
              <?php
                $statusText = $u['status'] ?? 'Active';
                $isActive = strcasecmp($statusText, 'Active') === 0;
                $isRatedRole = in_array(strtolower($u['userRole'] ?? ''), ['driver', 'passenger'], true);
                $hasRatings = $isRatedRole && ((int)($u['ratingCount'] ?? 0)) > 0 && $u['avgRating'] !== null;
                $ratingDisplay = $hasRatings ? number_format((float)$u['avgRating'], 1) : '–';
              ?>
              <tr
                class="js-user-modal"
                style="cursor:pointer"
                data-edit="0"
                data-userid="<?= htmlspecialchars($u['userID']) ?>"
                data-name="<?= htmlspecialchars($u['name']) ?>"
                data-role="<?= htmlspecialchars($u['userRole']) ?>"
                data-gender="<?= htmlspecialchars($u['gender'] ?? '–') ?>"
                data-phone="<?= htmlspecialchars($u['phoneNumber'] ?? '') ?>"
                data-station="<?= htmlspecialchars($u['stationName'] ?? '–') ?>"
                data-rating="<?= htmlspecialchars($ratingDisplay) ?>">
                <td>
                  <span class="av"><?= htmlspecialchars(getInitials($u['name'])) ?></span><b><?= htmlspecialchars($u['name']) ?></b><br>
                  <span class="sub" style="margin-left:43px"><?= htmlspecialchars($u['userID']) ?></span>
                </td>
                <td><?= htmlspecialchars($u['userRole']) ?></td>
                <td><?= htmlspecialchars($ratingDisplay) ?></td>
                <td><span class="tag <?= $isActive ? '' : 'bad' ?>"><?= htmlspecialchars($statusText) ?></span></td>
                <td>
                  <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
                    <button
                      type="button"
                      class="b gh js-user-modal"
                      style="margin:0"
                      data-edit="0"
                      data-userid="<?= htmlspecialchars($u['userID']) ?>"
                      data-name="<?= htmlspecialchars($u['name']) ?>"
                      data-role="<?= htmlspecialchars($u['userRole']) ?>"
                      data-gender="<?= htmlspecialchars($u['gender'] ?? '–') ?>"
                      data-phone="<?= htmlspecialchars($u['phoneNumber'] ?? '') ?>"
                      data-station="<?= htmlspecialchars($u['stationName'] ?? '–') ?>"
                      data-rating="<?= htmlspecialchars($ratingDisplay) ?>">
                      View
                    </button>
                    <button
                      type="button"
                      class="b js-user-modal"
                      style="margin:0"
                      data-edit="1"
                      data-userid="<?= htmlspecialchars($u['userID']) ?>"
                      data-name="<?= htmlspecialchars($u['name']) ?>"
                      data-role="<?= htmlspecialchars($u['userRole']) ?>"
                      data-gender="<?= htmlspecialchars($u['gender'] ?? '–') ?>"
                      data-phone="<?= htmlspecialchars($u['phoneNumber'] ?? '') ?>"
                      data-station="<?= htmlspecialchars($u['stationName'] ?? '–') ?>"
                      data-rating="<?= htmlspecialchars($ratingDisplay) ?>">
                      Edit
                    </button>
                    <form method="POST" action="users.php?tab=manage" class="js-status-form" style="display:inline-flex;align-items:center;margin:0">
                      <input type="hidden" name="action" value="toggle_status" />
                      <input type="hidden" name="userID" value="<?= htmlspecialchars($u['userID']) ?>" />
                      <input type="hidden" name="currentStatus" value="<?= htmlspecialchars($statusText) ?>" />
                      <button type="submit" class="b <?= $isActive ? 'dg' : 'ok' ?>" style="margin:0">
                        <?= $isActive ? 'Suspend' : 'Reactivate' ?>
                      </button>
                    </form>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </table>
      </div>
    <?php endif; ?>
  </main>

  <div id="modal">
    <div class="card" id="mc"></div>
  </div>

  <script src="users.js?v=20261210-status-flash-fix"></script>
</body>
</html>