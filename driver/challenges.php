<?php
    session_start();

    if(($_SESSION['role'] ?? '') != 'Driver'){
        header('Location: ../login.php');
        exit;
    }

    include("../dbconn.php");

    $userID = $_SESSION['userID'];

    $totalCO2 = "(SELECT ROUND(COALESCE(SUM(s.distance * st.co2KgPerKm),0),2)
                    FROM booking bk
                    JOIN ride r ON r.rideID = bk.rideID
                    JOIN station s ON s.stationID = r.stationID
                    JOIN setting st ON st.settingID = 'SET01'
                    WHERE bk.status = 'Confirmed'
                    AND TIMESTAMP(r.departureDate, r.arrivalLeavingTime) BETWEEN c.startDate AND c.endDate
                    AND TIMESTAMP(r.departureDate, r.arrivalLeavingTime) <= NOW())";

    if($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['join'])){
        $challengeID = $_POST['challengeID'] ?? '';

        $stmt = mysqli_prepare($conn, "SELECT challengeID FROM challenge WHERE challengeID = ? AND NOW() BETWEEN startDate AND endDate");
        mysqli_stmt_bind_param($stmt, "s", $challengeID);
        mysqli_stmt_execute($stmt);
        $running = mysqli_num_rows(mysqli_stmt_get_result($stmt)) > 0;

        $stmt = mysqli_prepare($conn, "SELECT challengerID FROM challenger WHERE challengeID = ? AND userID = ?");
        mysqli_stmt_bind_param($stmt, "ss", $challengeID, $userID);
        mysqli_stmt_execute($stmt);
        $joined = mysqli_num_rows(mysqli_stmt_get_result($stmt)) > 0;

        if($running && !$joined){
            $last = mysqli_fetch_assoc(mysqli_query($conn, "SELECT MAX(challengerID) AS lastID FROM challenger"))['lastID'];
            $newID = 'CR' . str_pad(((int)substr($last ?? 'CR0', 2)) + 1, 8, '0', STR_PAD_LEFT);

            $stmt = mysqli_prepare($conn, "INSERT INTO challenger (challengerID, challengeID, userID) VALUES (?, ?, ?)");
            mysqli_stmt_bind_param($stmt, "sss", $newID, $challengeID, $userID);
            mysqli_stmt_execute($stmt);
        }

        header('Location: challenges.php');
        exit;
    }

    $past = "TIMESTAMP(r.departureDate, r.arrivalLeavingTime) <= NOW()";

    $queryStats = "SELECT
                    (SELECT COUNT(DISTINCT r.rideID) FROM ride r
                        JOIN booking b ON b.rideID = r.rideID AND b.status = 'Confirmed'
                        WHERE r.driverID = '{$userID}' AND {$past}) AS Rides,

                    (SELECT ROUND(COALESCE(SUM(s.distance * st.co2KgPerKm),0),2) FROM ride r
                        JOIN booking b ON b.rideID = r.rideID AND b.status = 'Confirmed'
                        JOIN station s ON s.stationID = r.stationID
                        JOIN setting st ON st.settingID = 'SET01'
                        WHERE r.driverID = '{$userID}' AND {$past}) AS CO2,

                    (SELECT COUNT(b.bookingID) FROM ride r
                        JOIN booking b ON b.rideID = r.rideID AND b.status = 'Confirmed'
                        WHERE r.driverID = '{$userID}' AND {$past}) AS Passengers,

                    (SELECT COUNT(*) FROM (
                        SELECT r.rideID FROM ride r
                        JOIN booking b ON b.rideID = r.rideID AND b.status = 'Confirmed'
                        JOIN driver d ON d.userID = r.driverID
                        WHERE r.driverID = '{$userID}' AND {$past}
                        GROUP BY r.rideID
                        HAVING COUNT(b.bookingID) >= MAX(d.maxSeat)) fullRides) AS FullRide,

                    (SELECT COUNT(*) FROM (
                        SELECT YEARWEEK(r.departureDate, 1) FROM ride r
                        JOIN booking b ON b.rideID = r.rideID AND b.status = 'Confirmed'
                        WHERE r.driverID = '{$userID}' AND {$past} AND WEEKDAY(r.departureDate) < 5
                        GROUP BY YEARWEEK(r.departureDate, 1)
                        HAVING COUNT(DISTINCT r.departureDate) = 5) weeks) AS FullWeek,

                    (SELECT COUNT(*) FROM challenger WHERE userID = '{$userID}') AS Challenges;
                    ";
    $stats = mysqli_fetch_assoc(mysqli_query($conn, $queryStats));

    $queryChallengeDone = "SELECT c.badgeID, c.target, {$totalCO2} AS total
                            FROM challenge c
                            JOIN challenger ch ON ch.challengeID = c.challengeID
                            WHERE ch.userID = '{$userID}';
                            ";
    $resultChallengeDone = mysqli_query($conn, $queryChallengeDone);
    $challengeBadges = [];
    while($row = mysqli_fetch_assoc($resultChallengeDone)){
        if($row['total'] >= $row['target']){
            $challengeBadges[] = $row['badgeID'];
        }
    }

    $queryNotOwned = "SELECT b.badgeID, b.type, b.target FROM badge b
                        WHERE b.role IN ('All', 'Driver')
                        AND b.badgeID NOT IN (SELECT badgeID FROM user_badge WHERE userID = '{$userID}');
                        ";
    $resultNotOwned = mysqli_query($conn, $queryNotOwned);
    while($row = mysqli_fetch_assoc($resultNotOwned)){
        if($row['type'] == 'Challenge'){
            $reached = in_array($row['badgeID'], $challengeBadges);
        }
        else{
            $reached = $stats[$row['type']] >= $row['target'];
        }

        if($reached){
            $last = mysqli_fetch_assoc(mysqli_query($conn, "SELECT MAX(collectedID) AS lastID FROM user_badge"))['lastID'];
            $newID = 'CB' . str_pad(((int)substr($last ?? 'CB0', 2)) + 1, 8, '0', STR_PAD_LEFT);
            mysqli_query($conn, "INSERT INTO user_badge (collectedID, userID, badgeID, achievedDate) VALUES ('{$newID}', '{$userID}', '{$row['badgeID']}', NOW())");
        }
    }

    $requiredRole = 'Driver';
    $pageTitle    = 'Challenges & Badges';
    $activePage   = 'challenges';
    $unreadCount  = 3;
    $extraCss = ['style/driver.css'];

    include '../includes/head.php';
    include '../includes/header.php';
?>

<main>
    <div class="pageContainer">
        <h1>Challenges & Badges</h1>
        <p>Join a challenge with everyone and collect badges as you carpool</p>

        <div class="contentContainer">
            <h2>Current challenge</h2>
            <?php
                $queryChallenge = "SELECT c.challengeID, c.name, c.description, c.target, c.endDate, b.name AS badgeName, b.iconPath,
                                    (SELECT COUNT(*) FROM challenger x WHERE x.challengeID = c.challengeID) AS participants,
                                    (SELECT COUNT(*) FROM challenger x WHERE x.challengeID = c.challengeID AND x.userID = '{$userID}') AS joined,
                                    {$totalCO2} AS total
                                    FROM challenge c
                                    JOIN badge b ON b.badgeID = c.badgeID
                                    WHERE NOW() BETWEEN c.startDate AND c.endDate
                                    ORDER BY c.endDate ASC
                                    LIMIT 1;
                                    ";
                $resultChallenge = mysqli_query($conn, $queryChallenge);

                if(mysqli_num_rows($resultChallenge)>0){
                    $row = mysqli_fetch_assoc($resultChallenge);

                    $name = htmlspecialchars($row['name']);
                    $description = htmlspecialchars($row['description']);
                    $endDate = date('d/m/Y', strtotime($row['endDate']));

                    if($row['joined'] > 0){
                        $joinButton = "<button type='button' class='joinBtn joined' disabled>Joined</button>";
                    }
                    else{
                        $joinButton =
                        "<form action='' method='post'>
                            <input type='hidden' name='challengeID' value='{$row['challengeID']}'>
                            <input type='submit' name='join' value='Join challenge' class='joinBtn'>
                        </form>";
                    }

                    echo
                    "<div class='boxContainer challengeBox'>
                        <div class='boxToLeft'>
                            <h4>{$name}</h4>
                            {$description}<br>
                            <progress value='{$row['total']}' max='{$row['target']}'></progress><br>
                            {$row['total']} / {$row['target']} kg CO2 saved together<br>
                            {$row['participants']} participants<br>
                            Ends on {$endDate}<br>
                            Reward: {$row['badgeName']}
                        </div>
                        <div class='boxToRight'>
                            <img src='../{$row['iconPath']}' class='badgeIcon' alt='{$row['badgeName']}'><br>
                            {$joinButton}
                        </div>
                    </div>";
                }
                else{
                    echo "No challenge running right now, check back later";
                }
            ?>
        </div>

        <div class="contentContainer">
            <?php
                $queryBadge = "SELECT b.badgeID, b.name, b.description, b.type, b.iconPath, b.target, ub.achievedDate
                                FROM badge b
                                LEFT JOIN user_badge ub ON ub.badgeID = b.badgeID AND ub.userID = '{$userID}'
                                WHERE b.role IN ('All', 'Driver')
                                ORDER BY ub.achievedDate IS NULL, ub.achievedDate DESC, b.badgeID ASC;
                                ";
                $resultBadge = mysqli_query($conn, $queryBadge);

                $badges = [];
                $unlocked = 0;
                while($row = mysqli_fetch_assoc($resultBadge)){
                    $badges[] = $row;
                    if($row['achievedDate'] != null){
                        $unlocked++;
                    }
                }
                $totalBadges = count($badges);

                echo "<h2>Badges <span class='badgeCount'>{$unlocked} / {$totalBadges} unlocked</span></h2>";

                if($totalBadges>0){
                    foreach($badges as $row){
                        $name = htmlspecialchars($row['name']);
                        $description = htmlspecialchars($row['description']);

                        if($row['achievedDate'] != null){
                            $boxClass = 'boxContainer badgeBox';
                            $status = "Unlocked<br>" . date('d/m/Y H:i', strtotime($row['achievedDate']));
                        }
                        else{
                            $boxClass = 'boxContainer badgeBox locked';

                            if($row['type'] == 'Challenge'){
                                $status = "Challenge reward";
                            }
                            else{
                                $value = $stats[$row['type']];
                                if($value > $row['target']){
                                    $value = $row['target'];
                                }
                                $status = "<progress value='{$value}' max='{$row['target']}'></progress><br>{$value} / {$row['target']}";
                            }
                        }

                        echo
                        "<div class='{$boxClass}'>
                            <div class='boxToLeft'>
                                <img src='../{$row['iconPath']}' class='badgeIcon' alt=''>
                                <div>
                                    <h4>{$name}</h4>
                                    {$description}
                                </div>
                            </div>
                            <div class='boxToRight'>
                                {$status}
                            </div>
                        </div>";
                    }
                }
                else{
                    echo "No badges yet";
                }
            ?>
        </div>
    </div>
</main>

<?php
    mysqli_close($conn);
    include '../includes/footer.php';
?>