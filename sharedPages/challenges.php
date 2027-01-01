<?php
    session_start();

    if(!isset($requiredRole) || !isset($_SESSION['role']) || $_SESSION['role'] != $requiredRole){
        header('Location: ../login.php');
        exit;
    }

    include("../dbconn.php");

    $userID = $_SESSION['userID'];
    $role = $requiredRole;

    function newID($conn, $table, $column, $prefix, $digits){
        $resultLast = mysqli_query($conn, "SELECT MAX({$column}) AS lastID FROM {$table}");
        $last = mysqli_fetch_assoc($resultLast)['lastID'];
        if($last == null){
            $number = 1;
        }
        else{
            $number = (int)substr($last, strlen($prefix)) + 1;
        }
        return $prefix . str_pad($number, $digits, '0', STR_PAD_LEFT);
    }

    function challengeTotal($conn, $challengeID, $startDate, $endDate){
        $queryTotal = "SELECT ROUND(COALESCE(SUM(s.distance * st.co2KgPerKm),0),2) AS total
                        FROM booking b
                        JOIN ride r ON r.rideID = b.rideID
                        JOIN station s ON s.stationID = r.stationID
                        JOIN setting st ON st.settingID = 'SET01'
                        LEFT JOIN challenger cd ON cd.challengeID = '{$challengeID}' AND cd.userID = r.driverID
                        LEFT JOIN challenger cp ON cp.challengeID = '{$challengeID}' AND cp.userID = b.passengerID
                        WHERE b.status = 'Confirmed'
                        AND (cd.challengerID IS NOT NULL OR cp.challengerID IS NOT NULL)
                        AND TIMESTAMP(r.departureDate, r.arrivalLeavingTime) BETWEEN '{$startDate}' AND '{$endDate}'
                        AND TIMESTAMP(r.departureDate, r.arrivalLeavingTime) <= NOW();
                        ";
        $resultTotal = mysqli_query($conn, $queryTotal);
        return mysqli_fetch_assoc($resultTotal)['total'];
    }

    if($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['join']) && isset($_POST['challengeID']) && is_string($_POST['challengeID'])){
        $challengeID = $_POST['challengeID'];

        $stmt = mysqli_prepare($conn, "SELECT challengeID FROM challenge WHERE challengeID = ? AND NOW() BETWEEN startDate AND endDate");
        mysqli_stmt_bind_param($stmt, "s", $challengeID);
        mysqli_stmt_execute($stmt);
        $resultRunning = mysqli_stmt_get_result($stmt);

        $stmt = mysqli_prepare($conn, "SELECT challengerID FROM challenger WHERE challengeID = ? AND userID = ?");
        mysqli_stmt_bind_param($stmt, "ss", $challengeID, $userID);
        mysqli_stmt_execute($stmt);
        $resultJoined = mysqli_stmt_get_result($stmt);

        if(mysqli_num_rows($resultRunning) > 0 && mysqli_num_rows($resultJoined) == 0){
            $challengerID = newID($conn, 'challenger', 'challengerID', 'CR', 8);

            $stmt = mysqli_prepare($conn, "INSERT IGNORE INTO challenger (challengerID, challengeID, userID) VALUES (?, ?, ?)");
            mysqli_stmt_bind_param($stmt, "sss", $challengerID, $challengeID, $userID);
            mysqli_stmt_execute($stmt);
        }

        header('Location: challenges.php');
        exit;
    }

    $stats = [];
    $past = "TIMESTAMP(r.departureDate, r.arrivalLeavingTime) <= NOW()";

    if($role == 'Driver'){
        $queryRides = "SELECT COUNT(DISTINCT r.rideID) AS total
                        FROM ride r
                        JOIN booking b ON b.rideID = r.rideID AND b.status = 'Confirmed'
                        WHERE r.driverID = '{$userID}' AND {$past};
                        ";
        $stats['Rides'] = mysqli_fetch_assoc(mysqli_query($conn, $queryRides))['total'];

        $queryCO2 = "SELECT ROUND(COALESCE(SUM(s.distance * st.co2KgPerKm),0),2) AS total, COUNT(b.bookingID) AS passengers
                        FROM ride r
                        JOIN booking b ON b.rideID = r.rideID AND b.status = 'Confirmed'
                        JOIN station s ON s.stationID = r.stationID
                        JOIN setting st ON st.settingID = 'SET01'
                        WHERE r.driverID = '{$userID}' AND {$past};
                        ";
        $rowCO2 = mysqli_fetch_assoc(mysqli_query($conn, $queryCO2));
        $stats['CO2'] = $rowCO2['total'];
        $stats['Passengers'] = $rowCO2['passengers'];

        $queryPastRides = "SELECT r.rideID, COUNT(b.bookingID) AS booked, d.maxSeat
                            FROM ride r
                            JOIN booking b ON b.rideID = r.rideID AND b.status = 'Confirmed'
                            JOIN driver d ON d.userID = r.driverID
                            WHERE r.driverID = '{$userID}' AND {$past}
                            GROUP BY r.rideID;
                            ";
        $resultPastRides = mysqli_query($conn, $queryPastRides);
        $stats['FullRide'] = 0;
        while($row = mysqli_fetch_assoc($resultPastRides)){
            if($row['booked'] >= $row['maxSeat']){
                $stats['FullRide']++;
            }
        }

        $queryWeeks = "SELECT DATE_FORMAT(r.departureDate, '%x-%v') AS week, COUNT(DISTINCT r.departureDate) AS days
                        FROM ride r
                        JOIN booking b ON b.rideID = r.rideID AND b.status = 'Confirmed'
                        WHERE r.driverID = '{$userID}' AND {$past}
                        GROUP BY week;
                        ";
        $resultWeeks = mysqli_query($conn, $queryWeeks);
        $stats['FullWeek'] = 0;
        while($row = mysqli_fetch_assoc($resultWeeks)){
            if($row['days'] == 5){
                $stats['FullWeek']++;
            }
        }
    }
    else{
        $queryRides = "SELECT COUNT(b.bookingID) AS total, ROUND(COALESCE(SUM(s.distance * st.co2KgPerKm),0),2) AS co2
                        FROM booking b
                        JOIN ride r ON r.rideID = b.rideID
                        JOIN station s ON s.stationID = r.stationID
                        JOIN setting st ON st.settingID = 'SET01'
                        WHERE b.passengerID = '{$userID}' AND b.status = 'Confirmed' AND {$past};
                        ";
        $rowRides = mysqli_fetch_assoc(mysqli_query($conn, $queryRides));
        $stats['Rides'] = $rowRides['total'];
        $stats['CO2'] = $rowRides['co2'];
        $stats['Passengers'] = 0;
        $stats['FullRide'] = 0;

        $queryWeeks = "SELECT DATE_FORMAT(r.departureDate, '%x-%v') AS week, COUNT(DISTINCT r.departureDate) AS days
                        FROM booking b
                        JOIN ride r ON r.rideID = b.rideID
                        WHERE b.passengerID = '{$userID}' AND b.status = 'Confirmed' AND {$past}
                        GROUP BY week;
                        ";
        $resultWeeks = mysqli_query($conn, $queryWeeks);
        $stats['FullWeek'] = 0;
        while($row = mysqli_fetch_assoc($resultWeeks)){
            if($row['days'] == 5){
                $stats['FullWeek']++;
            }
        }
    }

    $queryJoinedCount = "SELECT COUNT(challengerID) AS total FROM challenger WHERE userID = '{$userID}';";
    $stats['Challenges'] = mysqli_fetch_assoc(mysqli_query($conn, $queryJoinedCount))['total'];

    $queryMyChallenges = "SELECT c.challengeID, c.badgeID, c.target, c.startDate, c.endDate
                            FROM challenge c
                            JOIN challenger ch ON ch.challengeID = c.challengeID
                            WHERE ch.userID = '{$userID}';
                            ";
    $resultMyChallenges = mysqli_query($conn, $queryMyChallenges);
    $challengeBadges = [];
    while($row = mysqli_fetch_assoc($resultMyChallenges)){
        if(challengeTotal($conn, $row['challengeID'], $row['startDate'], $row['endDate']) >= $row['target']){
            $challengeBadges[$row['badgeID']] = true;
        }
    }

    $queryAward = "SELECT b.badgeID, b.type, b.target, ub.collectedID
                    FROM badge b
                    LEFT JOIN user_badge ub ON ub.badgeID = b.badgeID AND ub.userID = '{$userID}'
                    WHERE b.role = 'All' OR b.role = '{$role}';
                    ";
    $resultAward = mysqli_query($conn, $queryAward);
    while($row = mysqli_fetch_assoc($resultAward)){
        if($row['collectedID'] == null){
            if($row['type'] == 'Challenge'){
                $reached = isset($challengeBadges[$row['badgeID']]);
            }
            else if(isset($stats[$row['type']])){
                $reached = $stats[$row['type']] >= $row['target'];
            }
            else{
                $reached = false;
            }

            if($reached){
                $collectedID = newID($conn, 'user_badge', 'collectedID', 'CB', 8);
                mysqli_query($conn, "INSERT IGNORE INTO user_badge (collectedID, userID, badgeID, achievedDate) VALUES ('{$collectedID}', '{$userID}', '{$row['badgeID']}', NOW())");
            }
        }
    }

    $pageTitle    = 'Challenges & Badges';
    $activePage   = 'challenges';
    $extraCss     = ['style/driver.css'];

    include '../includes/head.php';
    include '../includes/header.php';
?>

<main class="role-main">
    <div class="pageContainer">
        <h1>Challenges & Badges</h1>
        <p class="pageDesc">Join a challenge with everyone and collect badges as you carpool</p>

        <div class="contentContainer">
            <h2>Current challenge</h2>
            <?php
                $queryChallenge = "SELECT c.challengeID, c.name, c.description, c.target, c.startDate, c.endDate, b.name AS badgeName, b.iconPath
                                    FROM challenge c
                                    JOIN badge b ON b.badgeID = c.badgeID
                                    WHERE NOW() BETWEEN c.startDate AND c.endDate
                                    ORDER BY c.endDate ASC
                                    LIMIT 1;
                                    ";
                $resultChallenge = mysqli_query($conn, $queryChallenge);

                if(mysqli_num_rows($resultChallenge)>0){
                    $row = mysqli_fetch_assoc($resultChallenge);

                    $total = challengeTotal($conn, $row['challengeID'], $row['startDate'], $row['endDate']);

                    $queryPeople = "SELECT COUNT(challengerID) AS participants FROM challenger WHERE challengeID = '{$row['challengeID']}';";
                    $participants = mysqli_fetch_assoc(mysqli_query($conn, $queryPeople))['participants'];

                    $queryJoined = "SELECT challengerID FROM challenger WHERE challengeID = '{$row['challengeID']}' AND userID = '{$userID}';";
                    $joined = mysqli_num_rows(mysqli_query($conn, $queryJoined));

                    $name = htmlspecialchars($row['name']);
                    $description = htmlspecialchars($row['description']);
                    $endDate = date_format(date_create($row['endDate']), 'd/m/Y');

                    if($joined > 0){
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
                    "<div class='challengeBox'>
                        <h4>{$name}</h4>
                        <p class='challengeDesc'>{$description}</p>
                        <div class='infoRow'>
                            <span>Total CO2 saved (all participants)</span>
                            <b>{$total} / {$row['target']} kg</b>
                        </div>
                        <progress value='{$total}' max='{$row['target']}'></progress>
                        <div class='infoRow'>
                            <span>Participants</span>
                            <b>{$participants}</b>
                        </div>
                        <div class='infoRow'>
                            <span>Ends</span>
                            <b>{$endDate}</b>
                        </div>
                        <div class='infoRow'>
                            <span>Reward</span>
                            <b class='rewardBadge'><img src='../assets/badge/{$row['iconPath']}' alt=''>" . htmlspecialchars($row['badgeName']) . "</b>
                        </div>
                        {$joinButton}
                    </div>";
                }
                else{
                    echo "<p class='emptyNote'>No challenge running right now, check back later</p>";
                }
            ?>
        </div>

        <div class="contentContainer">
            <?php
                $queryBadge = "SELECT b.badgeID, b.name, b.description, b.type, b.iconPath, b.target, ub.achievedDate
                                FROM badge b
                                LEFT JOIN user_badge ub ON ub.badgeID = b.badgeID AND ub.userID = '{$userID}'
                                WHERE b.role = 'All' OR b.role = '{$role}'
                                ORDER BY ub.achievedDate DESC, b.badgeID ASC;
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

                echo "<div class='sectionHead'><h2>Badges</h2><span class='badgeCount'>{$unlocked} / {$totalBadges} unlocked</span></div>";

                if($totalBadges>0){
                    foreach($badges as $row){
                        $name = htmlspecialchars($row['name']);
                        $description = htmlspecialchars($row['description']);

                        if($row['achievedDate'] != null){
                            $boxClass = 'boxContainer badgeBox';
                            $status = "<b>Unlocked</b><small>" . date_format(date_create($row['achievedDate']), 'd/m/Y H:i') . "</small>";
                        }
                        else{
                            $boxClass = 'boxContainer badgeBox locked';

                            if($row['type'] == 'Challenge'){
                                $status = "<small>Challenge reward</small>";
                            }
                            else if(isset($stats[$row['type']])){
                                $value = $stats[$row['type']];
                                if($value > $row['target']){
                                    $value = $row['target'];
                                }
                                $status = "<progress value='{$value}' max='{$row['target']}'></progress><small>{$value} / {$row['target']}</small>";
                            }
                            else{
                                $status = "<small>Locked</small>";
                            }
                        }

                        echo
                        "<div class='{$boxClass}'>
                            <div class='boxToLeft'>
                                <img src='../assets/badge/{$row['iconPath']}' class='badgeIcon' alt=''>
                                <div class='badgeText'>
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
                    echo "<p class='emptyNote'>No badges yet</p>";
                }
            ?>
        </div>
    </div>
</main>

<?php
    mysqli_close($conn);
    include '../includes/footer.php';
?>