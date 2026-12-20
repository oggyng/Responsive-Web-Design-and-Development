<?php
// test page
$requiredRole = 'Driver';
$pageTitle    = 'Dashboard';
$activePage   = 'dashboard'; 
$extraCss = ['style/driver.css', 'passenger/dashboard.css'];

include '../includes/head.php';
include '../includes/header.php';
?>

    <main class="role-main">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <div class="pageContainer">
        <h1>Dashboard</h1>
        <div class="contentContainer">
            <h2>Statistic</h2>
            <?php
                $queryStats = "SELECT COUNT(DISTINCT r.rideID) AS rides, ROUND(COALESCE(SUM(s.distance * st.co2KgPerKm),0),1) AS co2
                                FROM ride r
                                JOIN booking b ON b.rideID = r.rideID AND b.status = 'Confirmed'
                                JOIN station s ON s.stationID = r.stationID
                                JOIN setting st ON st.settingID = 'SET01'
                                WHERE r.driverID = '{$_SESSION['userID']}'
                                AND TIMESTAMP(r.departureDate, r.arrivalLeavingTime) <= NOW();
                                ";
                $stats = mysqli_fetch_assoc(mysqli_query($conn, $queryStats));
                $totalRides = $stats['rides'];
                $totalCO2 = $stats['co2'];

                $queryNextRide = "SELECT name, target FROM badge WHERE type = 'Rides' AND target > {$totalRides} ORDER BY target LIMIT 1;";
                $resultNextRide = mysqli_query($conn, $queryNextRide);
                if(mysqli_num_rows($resultNextRide)>0){
                    $row = mysqli_fetch_assoc($resultNextRide);
                    $ridePct = round($totalRides / $row['target'] * 100);
                    $rideText = ($row['target'] - $totalRides) . " more for " . $row['name'];
                }
                else{
                    $ridePct = 100;
                    $rideText = "All ride badges earned";
                }

                $queryNextCO2 = "SELECT name, target FROM badge WHERE type = 'CO2' AND target > {$totalCO2} ORDER BY target LIMIT 1;";
                $resultNextCO2 = mysqli_query($conn, $queryNextCO2);
                if(mysqli_num_rows($resultNextCO2)>0){
                    $row = mysqli_fetch_assoc($resultNextCO2);
                    $co2Pct = round($totalCO2 / $row['target'] * 100);
                    $co2Text = round($row['target'] - $totalCO2, 1) . " kg more for " . $row['name'];
                }
                else{
                    $co2Pct = 100;
                    $co2Text = "All CO2 badges earned";
                }

                $queryBadges = "SELECT COUNT(b.badgeID) AS total, COUNT(ub.badgeID) AS earned
                                FROM badge b
                                LEFT JOIN user_badge ub ON ub.badgeID = b.badgeID AND ub.userID = '{$_SESSION['userID']}'
                                WHERE b.role = 'All' OR b.role = 'Driver';
                                ";
                $badges = mysqli_fetch_assoc(mysqli_query($conn, $queryBadges));
                $badgePct = round($badges['earned'] / $badges['total'] * 100);
            ?>
            <div class="stats-row">
                <div class="stat">
                    <div class="ring ring-green" style="--pct: <?= $ridePct ?>">
                        <span class="ring-num"><?= $totalRides ?></span>
                    </div>
                    <h3 class="stat-label">Rides</h3>
                    <p class="stat-detail"><?= $rideText ?></p>
                </div>
                <div class="stat">
                    <div class="ring ring-leaf" style="--pct: <?= $co2Pct ?>">
                        <span class="ring-num"><?= $totalCO2 ?><small>kg</small></span>
                    </div>
                    <h3 class="stat-label">CO2 saved</h3>
                    <p class="stat-detail"><?= $co2Text ?></p>
                </div>
                <div class="stat">
                    <div class="ring ring-sun" style="--pct: <?= $badgePct ?>">
                        <span class="ring-num"><?= $badges['earned'] ?></span>
                    </div>
                    <h3 class="stat-label">Badges</h3>
                    <p class="stat-detail"><?= $badges['earned'] ?> of <?= $badges['total'] ?> collected</p>
                </div>
            </div>
            <p class="stats-footnote">The ring fills up as you get closer to your next badge.</p>
        </div>
            
        <div class="contentContainer">
            <h2>Upcoming rides</h2>
            <?php
                include("../dbconn.php");

                $queryRide = "SELECT r.rideID, r.departureDate, r.arrivalLeavingTime, r.direction, s.stationName, COUNT(b.bookingID) AS bookedSeats, d.maxSeat,
                                TIMESTAMPDIFF(MINUTE, NOW(), TIMESTAMP(r.departureDate, r.arrivalLeavingTime)) AS minutesUntil
                                FROM ride r
                                JOIN station s ON s.stationID = r.stationID
                                JOIN driver d ON d.userID = r.driverID
                                LEFT JOIN booking b ON b.rideID = r.rideID AND b.status = 'Confirmed'
                                WHERE r.driverID = '{$_SESSION["userID"]}'
                                AND TIMESTAMPDIFF(MINUTE, NOW(),TIMESTAMP(r.departureDate, r.arrivalLeavingTime)) >= 0
                                GROUP BY r.rideID
                                ORDER BY minutesUntil ASC
                                LIMIT 1;
                            ";
                $resultRide = mysqli_query($conn,$queryRide);
                if(mysqli_num_rows($resultRide)>0){
                    $row = mysqli_fetch_assoc($resultRide);

                    if($row['direction']== 'To'){
                        $direction = "<i class='fa fa-train' title='{$row['stationName']}'></i> <i class='fas fa-arrow-right'></i> <i class='fas fa-building'></i>";
                    }
                    else if($row['direction']== 'From'){
                        $direction = "<i class='fas fa-building'></i> <i class='fas fa-arrow-right'></i> <i class='fa fa-train' title='{$row['stationName']}'></i>";
                    } 

                    $rideDate = date_format(date_create($row['departureDate']), 'D, d M Y');
                    $rideTime = date_format(date_create($row['arrivalLeavingTime']), 'h:i A');

                    echo 
                    "<div class='infoRow'><span>Date</span><b>{$rideDate}</b></div>
                    <div class='infoRow'><span>Time</span><b>{$rideTime}</b></div>
                    <div class='infoRow'><span>Direction</span><b>{$direction}</b></div>
                    <div class='infoRow'><span>Station</span><b>{$row['stationName']}</b></div>
                    <div class='infoRow'><span>Seats</span><b>{$row['bookedSeats']}/{$row['maxSeat']}</b></div>";
                }
                else{
                    echo "No upcoming rides";
                }
            ?>
        </div>

        <div class="contentContainer">
            <h2>Latest notifications</h2>
            <?php 
                $queryNoti = "SELECT topic, description, DATE(publishedDate) AS publishedDate FROM notification 
                                WHERE userID = '{$_SESSION['userID']}' 
                                OR target = 'All' 
                                OR target = 'Driver'
                                ORDER BY publishedDate DESC;
                                ";
                $resultNoti = mysqli_query($conn, $queryNoti);
                if(mysqli_num_rows($resultNoti)>0){
                    $i = 3;
                    while($i>0 && $row = mysqli_fetch_assoc($resultNoti)){
                        echo 
                        "<a href='../sharedPages/notifications.php' style='text-decoration: none; color: inherit;'>
                            <div class='boxContainer'>
                                <div class='boxToLeft'>
                                    <h4>{$row['topic']}</h4>
                                    {$row['description']}
                                </div>
                                <div class='boxToRight'>
                                    {$row['publishedDate']}
                                </div>    
                            </div>
                        </a>";
                        $i--;
                    }
                }
                else{
                    echo "No notifications";
                }
            ?>
        </div>
        
        <div class="contentContainer">
            <h2>On-going challenge</h2>
            <?php
                $queryChallenge = "SELECT * FROM challenge 
                                    WHERE NOW() BETWEEN startDate AND endDate
                                    LIMIT 1;
                                    ";
                $queryTotalTarget = "SELECT ROUND(COALESCE(SUM(s.distance * st.co2KgPerKm),0),2) AS total 
                                        FROM challenge c, ride r, booking b, station s, setting st 
                                        WHERE b.rideID=r.rideID
                                        AND s.stationID=r.stationID 
                                        AND TIMESTAMP(r.departureDate, r.arrivalLeavingTime) BETWEEN c.startDate AND c.endDate 
                                        AND TIMESTAMP(r.departureDate, r.arrivalLeavingTime) <= NOW()
                                        AND b.status = 'Confirmed' 
                                        AND st.settingID = 'SET01' 
                                        AND NOW() BETWEEN c.startDate AND c.endDate;";
                $resultTarget = mysqli_query($conn, $queryTotalTarget);
                $resultChallenge = mysqli_query($conn, $queryChallenge);
                if(mysqli_num_rows($resultTarget)>0){
                    $total = mysqli_fetch_assoc($resultTarget)['total'];
                }
                else{
                    $total = 0;
                }

                if(mysqli_num_rows($resultChallenge)>0){
                    $row = mysqli_fetch_assoc($resultChallenge);
                    $endDate = date_format(date_create($row['endDate']), 'd/m/Y');

                    $queryJoined = "SELECT challengerID FROM challenger WHERE challengeID = '{$row['challengeID']}' AND userID = '{$_SESSION['userID']}';";
                    $joined = mysqli_num_rows(mysqli_query($conn, $queryJoined));

                    if($joined > 0){
                        $joinButton = "<button type='button' class='joinBtn joined' disabled>Joined</button>";
                    }
                    else{
                        $joinButton =
                        "<form action='challenges.php' method='post'>
                            <input type='hidden' name='challengeID' value='{$row['challengeID']}'>
                            <input type='submit' name='join' value='Join challenge' class='joinBtn'>
                        </form>";
                    }

                    echo 
                    "<div class='challengeBox'>
                        <h4>{$row['name']}</h4>
                        <p class='challengeDesc'>{$row['description']}</p>
                        <div class='infoRow'>
                            <span>Total CO2 saved</span>
                            <b>{$total} / {$row['target']} kg</b>
                        </div>
                        <progress value='{$total}' max='{$row['target']}'></progress>
                        <div class='infoRow'>
                            <span>Ends</span>
                            <b>{$endDate}</b>
                        </div>
                        {$joinButton}
                    </div>";
                }
                else{
                    echo "<p class='emptyNote'>No challenge running right now, check back later</p>";
                }
            ?>
        </div>
    </div>
</main>


<?php include '../includes/footer.php'; ?>