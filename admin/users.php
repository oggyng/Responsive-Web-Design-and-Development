<?php
date_default_timezone_set('Asia/Kuala_Lumpur');
if(session_status() === PHP_SESSION_NONE){
  session_start();
}
$requiredRole = 'Admin';
$pageTitle = 'Users';
$activePage = 'users';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../dbconn.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/../includes/notification.php';

$tab = $_GET['tab'] ?? 'manage';
$allowedTabs = ['manage', 'create', 'history'];
if (!in_array($tab, $allowedTabs, true)) {
    $tab = 'manage';
}

$search = trim($_GET['q'] ?? '');
$roleFilter = $_GET['role'] ?? 'All';
$flashError = '';
$flashSuccess = '';

// CHANGED: Load valid stations for the required user.stationID foreign key.
$analyticStations = [];
$analyticStationResult = $conn->query("SELECT stationID, stationName FROM station ORDER BY stationName");
while ($analyticStation = $analyticStationResult->fetch_assoc()) {
    $analyticStations[$analyticStation['stationID']] = $analyticStation['stationName'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // Notify the user after a profile edit.
    if ($action === 'edit_user') {
        $userID = trim($_POST['userID'] ?? '');
        $name = trim($_POST['name'] ?? '');
        $phone = trim($_POST['phoneNumber'] ?? '');
        if ($userID === '' || $name === '') {
            $flashError = "Name cannot be empty.";
        } else {
            $stmt = $conn->prepare("UPDATE `user` SET name = ?, phoneNumber = ? WHERE userID = ?");
            $stmt->bind_param("sss", $name, $phone, $userID);
            $ok = $stmt->execute();
            $changed = $stmt->affected_rows > 0;
            $stmt->close();
            if ($ok && $changed) {
                $sent = addNotification($conn, $userID, 'Profile updated', 'An administrator updated your profile.');
                append_admin_log('Edited profile', $userID, $name, 'Manage Users', 'Profile updated');
                $_SESSION['users_flash'] = $sent ? 'Profile updated.' : 'Profile updated, but notification could not be sent.';
            } else {
                $_SESSION['users_flash'] = $ok ? 'No profile changes were needed.' : 'Profile update failed.';
            }
            header("Location: users.php?tab=manage");
            exit;
        }
    }

    // Save the status before sending the suspension/reactivation notification.
    if ($action === 'toggle_status') {
        $userID = trim($_POST['userID'] ?? '');
        $currentStatus = trim($_POST['currentStatus'] ?? 'Active');
        $newStatus = strcasecmp($currentStatus, 'Suspended') === 0 ? 'Active' : 'Suspended';
        if ($userID === $_SESSION['userID']) {
            $flashError = "You cannot suspend your own account.";
        } elseif ($userID !== '') {
            $stmt = $conn->prepare("UPDATE `user` SET status = ? WHERE userID = ? AND status = ?");
            $stmt->bind_param("sss", $newStatus, $userID, $currentStatus);
            $ok = $stmt->execute();
            $changed = $stmt->affected_rows > 0;
            $stmt->close();
            if ($ok && $changed) {
                $topic = $newStatus === 'Suspended' ? 'Account suspended' : 'Account reactivated';
                $message = $newStatus === 'Suspended' ? 'Your account has been suspended.' : 'Your account has been reactivated.';
                $sent = addNotification($conn, $userID, $topic, $message);
                append_admin_log($topic, $userID, $userID, 'Manage Users', 'Status changed to ' . $newStatus);
                $_SESSION['users_flash'] = $sent ? $topic . '.' : $topic . ', but notification could not be sent.';
            } else {
                $_SESSION['users_flash'] = 'No status change was made.';
            }
            header("Location: users.php?tab=manage");
            exit;
        }
    }

    if ($action === 'create_analytic') {
        $tab = 'create';
        $tpId = strtoupper(trim($_POST['userID'] ?? ''));
        $name = trim($_POST['name'] ?? '');
        $phone = trim($_POST['phoneNumber'] ?? '-');
        $gender = trim($_POST['gender'] ?? 'Male');
        $stationID = trim($_POST['stationID'] ?? '');

        if (!preg_match('/^TP\d{5,6}$/', $tpId) || $name === '' || !in_array($gender, ['Male', 'Female'], true) || !array_key_exists($stationID, $analyticStations)) {
            $flashError = "Enter a valid TP ID and name, select Male or Female, and choose an existing station.";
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
                $role = 'Analytic';
                $dob = '2000-01-01';
                $hashedPass = password_hash('Welcome123!', PASSWORD_DEFAULT);

                $stmt = $conn->prepare("INSERT INTO `user` (userID, name, gender, phoneNumber, dob, password, role, status, stationID) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->bind_param("sssssssss", $tpId, $name, $gender, $phone, $dob, $hashedPass, $role, $status, $stationID);

                if ($stmt->execute()) {
                    $stmt->close();
                    // Log account creation before redirecting.
                    append_admin_log(
                        'Created Analytic account',
                        $tpId,
                        $name,
                        'Create Analytic Account',
                        'Gender: ' . $gender . ' · Contact: ' . ($phone !== '' ? $phone : '-')
                    );
                    $_SESSION['users_flash'] = 'Analytic account created.';
                    header("Location: users.php?tab=manage");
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

$roleExpr = "COALESCE(NULLIF(u.role, ''), IF(EXISTS(SELECT 1 FROM ride r WHERE r.driverID = u.userID), 'Driver', 'Passenger'))";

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

?>
<?php
$extraCss = ['admin/admin.css'];
include __DIR__ . '/../includes/head.php';
include __DIR__ . '/../includes/header.php';
?>
<style>
  main#main {
    width: 100%;
    max-width: 1800px;
    margin: 0 auto;
    padding: 24px clamp(16px, 3.2vw, 56px);
    font-family: "Patrick Hand", cursive;
  }
  main#main h2, main#main h3, main#main .sub,
  main#main .b, main#main input, main#main select,
  main#main textarea, main#main table {
    font-family: inherit;
  }
  @media (max-width: 800px) {
    main#main { padding: 16px; }
  }
  #modal {
    z-index: 1000;
  }

  #modal .card {
    max-height: calc(100vh - 32px);
    overflow-y: auto;
  }
</style>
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
          <select id="ag" name="gender" style="width:100%" required>
            <option value="Male" <?= (($_POST['gender'] ?? 'Male') === 'Male') ? 'selected' : '' ?>>Male</option>
            <option value="Female" <?= (($_POST['gender'] ?? '') === 'Female') ? 'selected' : '' ?>>Female</option>
          </select>

          <!-- CHANGED: Require a station that exists in the station table. -->
          <label for="ast">Station</label>
          <select id="ast" name="stationID" style="width:100%" required>
            <option value="">Select a station</option>
            <?php foreach ($analyticStations as $stationIDOption => $stationNameOption): ?>
              <option value="<?= htmlspecialchars($stationIDOption, ENT_QUOTES, 'UTF-8') ?>" <?= (($_POST['stationID'] ?? '') === $stationIDOption) ? 'selected' : '' ?>><?= htmlspecialchars($stationNameOption, ENT_QUOTES, 'UTF-8') ?></option>
            <?php endforeach; ?>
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
          <b>Weekly user and driver verification history</b>
          <span class="sub" style="margin:0"> · Includes user account/profile changes and driver verification decisions; resets every Wednesday without affecting database records</span>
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
              <span class="av"><?= htmlspecialchars(adminGetInitials($fu['name'], '?')) ?></span>
              <span class="lr-t">
                <b><?= htmlspecialchars($fu['name']) ?></b><br>
                <span class="sub" style="margin:0"><?= htmlspecialchars($fu['userRole']) ?> · Rating <?= htmlspecialchars($ratingDisplay) ?></span>
              </span>
              <span class="lr-b">
                <span style="display:inline-flex;align-items:center;gap:8px;flex-wrap:wrap">
                  <button
                    type="button"
                    class="b gh"
                    style="margin:0">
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
                  <span class="av"><?= htmlspecialchars(adminGetInitials($u['name'], '?')) ?></span><b><?= htmlspecialchars($u['name']) ?></b><br>
                  <span class="sub" style="margin-left:43px"><?= htmlspecialchars($u['userID']) ?></span>
                </td>
                <td><?= htmlspecialchars($u['userRole']) ?></td>
                <td><?= htmlspecialchars($ratingDisplay) ?></td>
                <td><span class="tag <?= $isActive ? '' : 'bad' ?>"><?= htmlspecialchars($statusText) ?></span></td>
                <td>
                  <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
                    <button
                      type="button"
                      class="b gh"
                      style="margin:0">
                      View
                    </button>
                    <button
                      type="button"
                      class="b js-user-modal"
                      style="margin:0"
                      data-edit="1">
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

  <script src="admin.js"></script>
  <script src="users.js?v=20261210-status-flash-fix"></script>
<?php 
include __DIR__ . '/../includes/footer.php'; ?>