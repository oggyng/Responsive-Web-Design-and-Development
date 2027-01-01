<?php
    date_default_timezone_set('Asia/Kuala_Lumpur');

    $requiredRole = 'Analytic';
    $pageTitle    = 'Challenges';
    $activePage   = 'challenges';
    $extraCss     = ['analytic/analytic.css'];

    require_once '../includes/auth.php';
    require_once '../dbconn.php';

    // Generate next challengeID in format Cnnnn (e.g. C0004)
    function newChallengeID($conn) {
        $result = mysqli_query($conn, "SELECT MAX(challengeID) AS lastID FROM challenge");
        $last = mysqli_fetch_assoc($result)['lastID'];
        if ($last == null) {
            $num = 1;
        } else {
            $num = (int) substr($last, 1) + 1;
        }
        return 'C' . str_pad($num, 4, '0', STR_PAD_LEFT);
    }

    // Rule R22: Count confirmed bookings once per booking if passenger OR driver joined
    function getChallengeCO2($conn, $challengeID, $startDate, $endDate) {
        $stmt = mysqli_prepare($conn, "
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
        mysqli_stmt_bind_param($stmt, 'ssss', $startDate, $endDate, $challengeID, $challengeID);
        mysqli_stmt_execute($stmt);
        $total = (float) mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))['totalCO2'];
        mysqli_stmt_close($stmt);
        return $total;
    }

    // Count participants for a challenge
    function getParticipantCount($conn, $challengeID) {
        $stmt = mysqli_prepare($conn, "SELECT COUNT(challengerID) AS total FROM challenger WHERE challengeID = ?");
        mysqli_stmt_bind_param($stmt, 's', $challengeID);
        mysqli_stmt_execute($stmt);
        $count = (int) mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))['total'];
        mysqli_stmt_close($stmt);
        return $count;
    }

    // Handle POST actions: create, edit, delete
    if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action'])) {
        $action = $_POST['action'];
        $msg = '';

        // ---- CREATE CHALLENGE ----
        if ($action == 'create') {
            $name        = trim($_POST['name'] ?? '');
            $description = trim($_POST['description'] ?? '');
            $target      = (int) ($_POST['target'] ?? 0);
            $startInput  = trim($_POST['startDate'] ?? '');
            $endInput    = trim($_POST['endDate'] ?? '');
            $badgeID     = trim($_POST['badgeID'] ?? '');

            $startDateTime = $startInput . ' 00:00:00';
            $endDateTime   = $endInput . ' 23:59:59';

            if ($name == '' || $description == '' || $startInput == '' || $endInput == '' || $badgeID == '') {
                $msg = 'Please fill in all fields.';
            } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $startInput) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $endInput)) {
                $msg = 'Please enter valid start and end dates.';
            } elseif (strlen($name) > 30) {
                $msg = 'Title must be 30 characters or less.';
            } elseif (strlen($description) > 150) {
                $msg = 'Description must be 150 characters or less.';
            } elseif ($target <= 0) {
                $msg = 'Target CO2 must be greater than 0.';
            } elseif ($endDateTime <= $startDateTime) {
                $msg = 'End date must be after start date.';
            } else {
                // Rule R21: Only one challenge can run at a time (no overlapping dates)
                $stmtOverlap = mysqli_prepare($conn, "
                    SELECT challengeID FROM challenge
                    WHERE startDate <= ? AND endDate >= ?
                    LIMIT 1
                ");
                mysqli_stmt_bind_param($stmtOverlap, 'ss', $endDateTime, $startDateTime);
                mysqli_stmt_execute($stmtOverlap);
                $hasOverlap = mysqli_num_rows(mysqli_stmt_get_result($stmtOverlap)) > 0;
                mysqli_stmt_close($stmtOverlap);

                // Badge must be an existing Challenge badge not already assigned
                $stmtBadge = mysqli_prepare($conn, "
                    SELECT b.badgeID FROM badge b
                    WHERE b.badgeID = ?
                      AND b.type = 'Challenge'
                      AND b.badgeID NOT IN (SELECT badgeID FROM challenge)
                ");
                mysqli_stmt_bind_param($stmtBadge, 's', $badgeID);
                mysqli_stmt_execute($stmtBadge);
                $badgeValid = mysqli_num_rows(mysqli_stmt_get_result($stmtBadge)) > 0;
                mysqli_stmt_close($stmtBadge);

                if ($hasOverlap) {
                    $msg = 'Dates overlap with an existing challenge. Only one challenge can run at a time.';
                } elseif (!$badgeValid) {
                    $msg = 'Selected badge is not available.';
                } else {
                    $newID = newChallengeID($conn);
                    $stmtIns = mysqli_prepare($conn, "
                        INSERT INTO challenge (challengeID, name, description, target, startDate, endDate, badgeID)
                        VALUES (?, ?, ?, ?, ?, ?, ?)
                    ");
                    mysqli_stmt_bind_param($stmtIns, 'sssisss', $newID, $name, $description, $target, $startDateTime, $endDateTime, $badgeID);
                    if (mysqli_stmt_execute($stmtIns)) {
                        $msg = 'Challenge created successfully.';
                    } else {
                        $msg = 'Could not create challenge. Please try again.';
                    }
                    mysqli_stmt_close($stmtIns);
                }
            }
        }

        // ---- EDIT CHALLENGE ----
        elseif ($action == 'edit') {
            $challengeID = trim($_POST['challengeID'] ?? '');
            $name        = trim($_POST['name'] ?? '');
            $description = trim($_POST['description'] ?? '');
            $target      = (int) ($_POST['target'] ?? 0);
            $startInput  = trim($_POST['startDate'] ?? '');
            $endInput    = trim($_POST['endDate'] ?? '');
            $badgeID     = trim($_POST['badgeID'] ?? '');

            $startDateTime = $startInput . ' 00:00:00';
            $endDateTime   = $endInput . ' 23:59:59';

            if ($challengeID == '' || $name == '' || $description == '' || $startInput == '' || $endInput == '' || $badgeID == '') {
                $msg = 'Please fill in all fields.';
            } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $startInput) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $endInput)) {
                $msg = 'Please enter valid start and end dates.';
            } elseif (strlen($name) > 30) {
                $msg = 'Title must be 30 characters or less.';
            } elseif (strlen($description) > 150) {
                $msg = 'Description must be 150 characters or less.';
            } elseif ($target <= 0) {
                $msg = 'Target CO2 must be greater than 0.';
            } elseif ($endDateTime <= $startDateTime) {
                $msg = 'End date must be after start date.';
            } else {
                // Only allow editing current or upcoming challenges
                $stmtCheck = mysqli_prepare($conn, "SELECT challengeID FROM challenge WHERE challengeID = ? AND endDate >= NOW()");
                mysqli_stmt_bind_param($stmtCheck, 's', $challengeID);
                mysqli_stmt_execute($stmtCheck);
                $existsEditable = mysqli_num_rows(mysqli_stmt_get_result($stmtCheck)) > 0;
                mysqli_stmt_close($stmtCheck);

                // Check overlap with OTHER challenges
                $stmtOverlap = mysqli_prepare($conn, "
                    SELECT challengeID FROM challenge
                    WHERE challengeID != ?
                      AND startDate <= ? AND endDate >= ?
                    LIMIT 1
                ");
                mysqli_stmt_bind_param($stmtOverlap, 'sss', $challengeID, $endDateTime, $startDateTime);
                mysqli_stmt_execute($stmtOverlap);
                $hasOverlap = mysqli_num_rows(mysqli_stmt_get_result($stmtOverlap)) > 0;
                mysqli_stmt_close($stmtOverlap);

                // Badge must be a Challenge badge not used by another challenge
                $stmtBadge = mysqli_prepare($conn, "
                    SELECT b.badgeID FROM badge b
                    WHERE b.badgeID = ?
                      AND b.type = 'Challenge'
                      AND b.badgeID NOT IN (SELECT badgeID FROM challenge WHERE challengeID != ?)
                ");
                mysqli_stmt_bind_param($stmtBadge, 'ss', $badgeID, $challengeID);
                mysqli_stmt_execute($stmtBadge);
                $badgeValid = mysqli_num_rows(mysqli_stmt_get_result($stmtBadge)) > 0;
                mysqli_stmt_close($stmtBadge);

                if (!$existsEditable) {
                    $msg = 'This challenge cannot be edited.';
                } elseif ($hasOverlap) {
                    $msg = 'Dates overlap with another challenge. Only one challenge can run at a time.';
                } elseif (!$badgeValid) {
                    $msg = 'Selected badge is already used by another challenge.';
                } else {
                    $stmtUpd = mysqli_prepare($conn, "
                        UPDATE challenge
                        SET name = ?, description = ?, target = ?, startDate = ?, endDate = ?, badgeID = ?
                        WHERE challengeID = ?
                    ");
                    mysqli_stmt_bind_param($stmtUpd, 'ssissss', $name, $description, $target, $startDateTime, $endDateTime, $badgeID, $challengeID);
                    if (mysqli_stmt_execute($stmtUpd)) {
                        $msg = 'Challenge updated.';
                    } else {
                        $msg = 'Could not update challenge. Please try again.';
                    }
                    mysqli_stmt_close($stmtUpd);
                }
            }
        }

        // ---- DELETE CHALLENGE (Rule R23: only when 0 participants) ----
        elseif ($action == 'delete') {
            $challengeID = trim($_POST['challengeID'] ?? '');

            $stmtCheck = mysqli_prepare($conn, "SELECT challengeID FROM challenge WHERE challengeID = ? AND endDate >= NOW()");
            mysqli_stmt_bind_param($stmtCheck, 's', $challengeID);
            mysqli_stmt_execute($stmtCheck);
            $exists = mysqli_num_rows(mysqli_stmt_get_result($stmtCheck)) > 0;
            mysqli_stmt_close($stmtCheck);

            if (!$exists) {
                $msg = 'Challenge not found or already ended.';
            } else {
                $participants = getParticipantCount($conn, $challengeID);
                if ($participants > 0) {
                    $msg = 'Cannot delete a challenge that already has participants.';
                } else {
                    $stmtDel = mysqli_prepare($conn, "DELETE FROM challenge WHERE challengeID = ?");
                    mysqli_stmt_bind_param($stmtDel, 's', $challengeID);
                    if (mysqli_stmt_execute($stmtDel)) {
                        $msg = 'Challenge deleted.';
                    } else {
                        $msg = 'Could not delete challenge.';
                    }
                    mysqli_stmt_close($stmtDel);
                }
            }
        }

        $_SESSION['challengeMessage'] = $msg;
        header('Location: challenges.php');
        exit;
    }

    // Load Current Challenge
    $queryCurrent = "SELECT c.challengeID, c.name, c.description, c.target, c.startDate, c.endDate,
                            c.badgeID, b.name AS badgeName, b.iconPath
                     FROM challenge c
                     JOIN badge b ON b.badgeID = c.badgeID
                     WHERE NOW() BETWEEN c.startDate AND c.endDate
                     ORDER BY c.startDate DESC
                     LIMIT 1";
    $currentChallenge = mysqli_fetch_assoc(mysqli_query($conn, $queryCurrent));

    // Load Upcoming Challenges
    $queryUpcoming = "SELECT c.challengeID, c.name, c.description, c.target, c.startDate, c.endDate,
                             c.badgeID, b.name AS badgeName, b.iconPath
                      FROM challenge c
                      JOIN badge b ON b.badgeID = c.badgeID
                      WHERE c.startDate > NOW()
                      ORDER BY c.startDate ASC";
    $resUpcoming = mysqli_query($conn, $queryUpcoming);
    $upcomingChallenges = [];
    while ($row = mysqli_fetch_assoc($resUpcoming)) {
        $row['participants'] = getParticipantCount($conn, $row['challengeID']);
        $upcomingChallenges[] = $row;
    }

    // Load Past Challenges
    $queryPast = "SELECT c.challengeID, c.name, c.description, c.target, c.startDate, c.endDate,
                         b.name AS badgeName
                  FROM challenge c
                  JOIN badge b ON b.badgeID = c.badgeID
                  WHERE c.endDate < NOW()
                  ORDER BY c.endDate DESC";
    $resPast = mysqli_query($conn, $queryPast);
    $pastChallenges = [];
    while ($row = mysqli_fetch_assoc($resPast)) {
        $row['co2Saved'] = getChallengeCO2($conn, $row['challengeID'], $row['startDate'], $row['endDate']);
        $pastChallenges[] = $row;
    }

    // Load unused Challenge badges for dropdown
    $queryFreeBadges = "SELECT badgeID, name FROM badge
                        WHERE type = 'Challenge'
                          AND badgeID NOT IN (SELECT badgeID FROM challenge)
                        ORDER BY badgeID ASC";
    $resFreeBadges = mysqli_query($conn, $queryFreeBadges);
    $freeBadges = [];
    while ($row = mysqli_fetch_assoc($resFreeBadges)) {
        $freeBadges[] = $row;
    }

    include '../includes/head.php';
    include '../includes/header.php';
?>

<main class="role-main">
    <div class="pageContainer">
        <h1>Challenges</h1>
        <p class="pageDesc">Create, edit, and track campus-wide CO2 reduction challenges</p>

        <?php
            if (!empty($_SESSION['challengeMessage'])) {
                echo "<p class='flashMsg'>" . htmlspecialchars($_SESSION['challengeMessage']) . "</p>";
                unset($_SESSION['challengeMessage']);
            }
        ?>

        <!-- 1. Current Challenge Card -->
        <div class="contentContainer">
            <h2>Current challenge</h2>
            <?php if ($currentChallenge): ?>
                <?php
                    $cID    = $currentChallenge['challengeID'];
                    $cName  = htmlspecialchars($currentChallenge['name']);
                    $cDesc  = htmlspecialchars($currentChallenge['description']);
                    $cCO2   = getChallengeCO2($conn, $cID, $currentChallenge['startDate'], $currentChallenge['endDate']);
                    $cParts = getParticipantCount($conn, $cID);
                    $cStart = date_format(date_create($currentChallenge['startDate']), 'd/m/Y');
                    $cEnd   = date_format(date_create($currentChallenge['endDate']), 'd/m/Y');
                    $cStartVal = date_format(date_create($currentChallenge['startDate']), 'Y-m-d');
                    $cEndVal   = date_format(date_create($currentChallenge['endDate']), 'Y-m-d');
                ?>
                <div class="challengeBox">
                    <h4><?= $cName ?></h4>
                    <p class="challengeDesc"><?= $cDesc ?></p>
                    <div class="infoRow">
                        <span>Total CO2 saved</span>
                        <b><?= number_format($cCO2, 2) ?> / <?= (int) $currentChallenge['target'] ?> kg</b>
                    </div>
                    <progress value="<?= $cCO2 ?>" max="<?= (int) $currentChallenge['target'] ?>"></progress>
                    <div class="infoRow">
                        <span>Participants</span>
                        <b><?= $cParts ?></b>
                    </div>
                    <div class="infoRow">
                        <span>Start</span>
                        <b><?= $cStart ?></b>
                    </div>
                    <div class="infoRow">
                        <span>End</span>
                        <b><?= $cEnd ?></b>
                    </div>
                    <div class="infoRow">
                        <span>Badge</span>
                        <b class="rewardBadge">
                            <img src="../assets/badge/<?= htmlspecialchars($currentChallenge['iconPath']) ?>" alt="">
                            <?= htmlspecialchars($currentChallenge['badgeName']) ?>
                        </b>
                    </div>

                    <div class="btnRow">
                        <button type="button" class="outlineBtn" onclick="togglePanel('edit-<?= $cID ?>')">Edit</button>
                        <?php if ($cParts > 0): ?>
                            <button type="button" class="outlineBtn dangerBtn" disabled title="Cannot delete while participants have joined">Delete</button>
                        <?php else: ?>
                            <button type="button" class="outlineBtn dangerBtn" onclick="togglePanel('del-<?= $cID ?>')">Delete</button>
                        <?php endif; ?>
                    </div>

                    <?php if ($cParts > 0): ?>
                        <p class="ruleHint">Delete is disabled because <?= $cParts ?> participant(s) have already joined this challenge.</p>
                    <?php endif; ?>

                    <!-- Inline Delete Confirm (only rendered when 0 participants) -->
                    <?php if ($cParts == 0): ?>
                        <div class="confirmPanel" id="del-<?= $cID ?>">
                            <p>Are you sure you want to delete <b><?= $cName ?></b>?</p>
                            <form action="challenges.php" method="post" class="btnRow" style="margin-top: 0;">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="challengeID" value="<?= $cID ?>">
                                <button type="submit" class="addBtn">Yes, delete</button>
                                <button type="button" class="resetBtn" onclick="togglePanel('del-<?= $cID ?>')">Cancel</button>
                            </form>
                        </div>
                    <?php endif; ?>

                    <!-- Inline Edit Form -->
                    <div class="inlinePanel" id="edit-<?= $cID ?>">
                        <h4>Edit challenge</h4>
                        <form action="challenges.php" method="post" class="contact-form rideForm" onsubmit="return validateChallengeForm(this)">
                            <input type="hidden" name="action" value="edit">
                            <input type="hidden" name="challengeID" value="<?= $cID ?>">

                            <div class="form-group">
                                <label for="editName-<?= $cID ?>">Title</label>
                                <input type="text" id="editName-<?= $cID ?>" name="name" maxlength="30" value="<?= $cName ?>" required>
                            </div>

                            <div class="form-group">
                                <label for="editDesc-<?= $cID ?>">Description</label>
                                <textarea id="editDesc-<?= $cID ?>" name="description" rows="3" maxlength="150" required><?= $cDesc ?></textarea>
                            </div>

                            <div class="form-group">
                                <label for="editTarget-<?= $cID ?>">Target CO2 (kg)</label>
                                <input type="number" id="editTarget-<?= $cID ?>" name="target" min="1" value="<?= (int) $currentChallenge['target'] ?>" required>
                            </div>

                            <div class="datePair">
                                <div class="form-group">
                                    <label for="editStart-<?= $cID ?>">Start date</label>
                                    <input type="date" id="editStart-<?= $cID ?>" name="startDate" value="<?= $cStartVal ?>" required>
                                </div>
                                <div class="form-group">
                                    <label for="editEnd-<?= $cID ?>">End date</label>
                                    <input type="date" id="editEnd-<?= $cID ?>" name="endDate" value="<?= $cEndVal ?>" required>
                                </div>
                            </div>

                            <div class="form-group">
                                <label for="editBadge-<?= $cID ?>">Badge reward</label>
                                <select id="editBadge-<?= $cID ?>" name="badgeID" required>
                                    <option value="<?= htmlspecialchars($currentChallenge['badgeID']) ?>" selected>
                                        <?= htmlspecialchars($currentChallenge['badgeName']) ?> (Current)
                                    </option>
                                    <?php foreach ($freeBadges as $fb): ?>
                                        <option value="<?= htmlspecialchars($fb['badgeID']) ?>">
                                            <?= htmlspecialchars($fb['name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="formButtons">
                                <button type="submit" class="addBtn">Save changes</button>
                                <button type="button" class="resetBtn" onclick="togglePanel('edit-<?= $cID ?>')">Cancel</button>
                            </div>
                        </form>
                    </div>
                </div>
            <?php else: ?>
                <p class="emptyNote">No challenge is running right now.</p>
            <?php endif; ?>
        </div>

        <!-- 2. Upcoming Challenges Card (shown when upcoming challenges exist) -->
        <?php if (count($upcomingChallenges) > 0): ?>
            <div class="contentContainer">
                <h2>Upcoming challenges</h2>
                <?php foreach ($upcomingChallenges as $up): ?>
                    <?php
                        $uID       = $up['challengeID'];
                        $uName     = htmlspecialchars($up['name']);
                        $uDesc     = htmlspecialchars($up['description']);
                        $uParts    = $up['participants'];
                        $uStart    = date_format(date_create($up['startDate']), 'd/m/Y');
                        $uEnd      = date_format(date_create($up['endDate']), 'd/m/Y');
                        $uStartVal = date_format(date_create($up['startDate']), 'Y-m-d');
                        $uEndVal   = date_format(date_create($up['endDate']), 'Y-m-d');
                    ?>
                    <div class="upcomingItem">
                        <h4><?= $uName ?></h4>
                        <p class="challengeDesc"><?= $uDesc ?></p>
                        <div class="infoRow">
                            <span>Target CO2</span>
                            <b><?= (int) $up['target'] ?> kg</b>
                        </div>
                        <div class="infoRow">
                            <span>Dates</span>
                            <b><?= $uStart ?> &ndash; <?= $uEnd ?></b>
                        </div>
                        <div class="infoRow">
                            <span>Badge</span>
                            <b class="rewardBadge">
                                <img src="../assets/badge/<?= htmlspecialchars($up['iconPath']) ?>" alt="">
                                <?= htmlspecialchars($up['badgeName']) ?>
                            </b>
                        </div>
                        <div class="infoRow">
                            <span>Participants</span>
                            <b><?= $uParts ?></b>
                        </div>

                        <div class="btnRow">
                            <button type="button" class="outlineBtn" onclick="togglePanel('edit-<?= $uID ?>')">Edit</button>
                            <?php if ($uParts > 0): ?>
                                <button type="button" class="outlineBtn dangerBtn" disabled title="Cannot delete while participants have joined">Delete</button>
                            <?php else: ?>
                                <button type="button" class="outlineBtn dangerBtn" onclick="togglePanel('del-<?= $uID ?>')">Delete</button>
                            <?php endif; ?>
                        </div>

                        <?php if ($uParts == 0): ?>
                            <div class="confirmPanel" id="del-<?= $uID ?>">
                                <p>Are you sure you want to delete <b><?= $uName ?></b>? Its badge will become available again.</p>
                                <form action="challenges.php" method="post" class="btnRow" style="margin-top: 0;">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="challengeID" value="<?= $uID ?>">
                                    <button type="submit" class="addBtn">Yes, delete</button>
                                    <button type="button" class="resetBtn" onclick="togglePanel('del-<?= $uID ?>')">Cancel</button>
                                </form>
                            </div>
                        <?php endif; ?>

                        <div class="inlinePanel" id="edit-<?= $uID ?>">
                            <h4>Edit upcoming challenge</h4>
                            <form action="challenges.php" method="post" class="contact-form rideForm" onsubmit="return validateChallengeForm(this)">
                                <input type="hidden" name="action" value="edit">
                                <input type="hidden" name="challengeID" value="<?= $uID ?>">

                                <div class="form-group">
                                    <label for="editName-<?= $uID ?>">Title</label>
                                    <input type="text" id="editName-<?= $uID ?>" name="name" maxlength="30" value="<?= $uName ?>" required>
                                </div>

                                <div class="form-group">
                                    <label for="editDesc-<?= $uID ?>">Description</label>
                                    <textarea id="editDesc-<?= $uID ?>" name="description" rows="3" maxlength="150" required><?= $uDesc ?></textarea>
                                </div>

                                <div class="form-group">
                                    <label for="editTarget-<?= $uID ?>">Target CO2 (kg)</label>
                                    <input type="number" id="editTarget-<?= $uID ?>" name="target" min="1" value="<?= (int) $up['target'] ?>" required>
                                </div>

                                <div class="datePair">
                                    <div class="form-group">
                                        <label for="editStart-<?= $uID ?>">Start date</label>
                                        <input type="date" id="editStart-<?= $uID ?>" name="startDate" value="<?= $uStartVal ?>" required>
                                    </div>
                                    <div class="form-group">
                                        <label for="editEnd-<?= $uID ?>">End date</label>
                                        <input type="date" id="editEnd-<?= $uID ?>" name="endDate" value="<?= $uEndVal ?>" required>
                                    </div>
                                </div>

                                <div class="form-group">
                                    <label for="editBadge-<?= $uID ?>">Badge reward</label>
                                    <select id="editBadge-<?= $uID ?>" name="badgeID" required>
                                        <option value="<?= htmlspecialchars($up['badgeID']) ?>" selected>
                                            <?= htmlspecialchars($up['badgeName']) ?> (Current)
                                        </option>
                                        <?php foreach ($freeBadges as $fb): ?>
                                            <option value="<?= htmlspecialchars($fb['badgeID']) ?>">
                                                <?= htmlspecialchars($fb['name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="formButtons">
                                    <button type="submit" class="addBtn">Save changes</button>
                                    <button type="button" class="resetBtn" onclick="togglePanel('edit-<?= $uID ?>')">Cancel</button>
                                </div>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <!-- 3. Create Challenge Card -->
        <div class="contentContainer">
            <h2>Create challenge</h2>
            <p class="challengeDesc">Only one challenge can run at a time. New challenge dates cannot overlap existing challenges.</p>

            <form action="challenges.php" method="post" class="contact-form rideForm" onsubmit="return validateChallengeForm(this)">
                <input type="hidden" name="action" value="create">

                <div class="form-group">
                    <label for="createName">Title</label>
                    <input type="text" id="createName" name="name" maxlength="30" placeholder="e.g. Green Campus Month" required>
                </div>

                <div class="form-group">
                    <label for="createDesc">Description</label>
                    <textarea id="createDesc" name="description" rows="3" maxlength="150" placeholder="Describe the shared campus CO2 goal..." oninput="updateDescCount(this)" required></textarea>
                    <span class="charHint" id="descCount">0 / 150</span>
                </div>

                <div class="form-group">
                    <label for="createTarget">Target CO2 (kg)</label>
                    <input type="number" id="createTarget" name="target" min="1" placeholder="e.g. 100" required>
                </div>

                <div class="form-group">
                    <label for="createStart">Start date</label>
                    <input type="date" id="createStart" name="startDate" required>
                </div>

                <div class="form-group">
                    <label for="createEnd">End date</label>
                    <input type="date" id="createEnd" name="endDate" required>
                </div>

                <div class="form-group">
                    <label for="createBadge">Badge reward</label>
                    <select id="createBadge" name="badgeID" required>
                        <?php if (count($freeBadges) > 0): ?>
                            <option value="" disabled selected hidden>Select badge</option>
                            <?php foreach ($freeBadges as $fb): ?>
                                <option value="<?= htmlspecialchars($fb['badgeID']) ?>">
                                    <?= htmlspecialchars($fb['name']) ?> (<?= htmlspecialchars($fb['badgeID']) ?>)
                                </option>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <option value="" disabled selected>No available challenge badges</option>
                        <?php endif; ?>
                    </select>
                </div>

                <?php if (count($freeBadges) > 0): ?>
                    <button type="submit" class="joinBtn">Create challenge</button>
                <?php else: ?>
                    <button type="submit" class="joinBtn joined" disabled>Create challenge</button>
                    <p class="ruleHint">All existing challenge badges are currently assigned to challenges.</p>
                <?php endif; ?>
            </form>
        </div>

        <!-- 4. Past Challenges Card -->
        <div class="contentContainer">
            <h2>Past challenges</h2>
            <?php if (count($pastChallenges) > 0): ?>
                <?php foreach ($pastChallenges as $past): ?>
                    <?php
                        $pName   = htmlspecialchars($past['name']);
                        $pStart  = date_format(date_create($past['startDate']), 'd/m/Y');
                        $pEnd    = date_format(date_create($past['endDate']), 'd/m/Y');
                        $reached = $past['co2Saved'] >= $past['target'];
                    ?>
                    <div class="boxContainer pastBox">
                        <div class="boxToLeft">
                            <h4><?= $pName ?></h4>
                            <p class="pastMeta"><?= $pStart ?> &ndash; <?= $pEnd ?> &middot; <?= number_format($past['co2Saved'], 2) ?> / <?= (int) $past['target'] ?> kg</p>
                            <?php if ($reached): ?>
                                <span class="statusChip">Target reached</span>
                            <?php else: ?>
                                <span class="statusChip ended">Ended</span>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <p class="emptyNote">No past challenges yet.</p>
            <?php endif; ?>
        </div>
    </div>
</main>

<script>
    function togglePanel(panelId) {
        var panel = document.getElementById(panelId);
        if (panel) {
            panel.classList.toggle('open');
        }
    }

    function updateDescCount(textarea) {
        var counter = document.getElementById('descCount');
        if (counter) {
            counter.textContent = textarea.value.length + ' / 150';
        }
    }

    function validateChallengeForm(form) {
        var startInput = form.querySelector('input[name="startDate"]');
        var endInput   = form.querySelector('input[name="endDate"]');
        var target     = form.querySelector('input[name="target"]');

        if (target && parseInt(target.value, 10) <= 0) {
            alert('Target CO2 must be greater than 0.');
            return false;
        }

        if (startInput && endInput && endInput.value < startInput.value) {
            alert('End date must be on or after the start date.');
            return false;
        }

        return true;
    }
</script>

<?php
    mysqli_close($conn);
    include '../includes/footer.php';
?>
