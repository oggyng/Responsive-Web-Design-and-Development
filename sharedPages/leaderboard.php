
<?php
    // shared page (Passenger + Driver)
    session_start();
 
    // not logged in -> back to login
    if(empty($_SESSION['role'])){
        header('Location: ../login.php');
        exit;
    }
 
    // only passenger and driver can see the leaderboard, others go back to their own dashboard
    if($_SESSION['role'] != 'Passenger' && $_SESSION['role'] != 'Driver'){
        header('Location: ../' . strtolower($_SESSION['role']) . '/dashboard.php');
        exit;
    }
 
    $requiredRole = $_SESSION['role'];  // use the user's own role so auth.php lets both roles in
    $pageTitle    = 'Leaderboard';
    $activePage   = '';                 // not one of the tabs
    $unreadCount  = 3;                  // test only. Later: count from the database
 
    include '../includes/head.php';
    include '../includes/header.php';
?>
 
<main>
    <div class="pageContainer">
        <h1>Leaderboard</h1>
        <p>See who saved the most CO2 by carpooling</p>
 
        <?php
            // filter tab: All / Passenger / Driver (anything else becomes All)
            $filter = $_GET['role'] ?? 'All';
            if($filter != 'Passenger' && $filter != 'Driver'){
                $filter = 'All';
            }
 
            $tabs = ['All' => 'All', 'Passenger' => 'Passengers', 'Driver' => 'Drivers'];
        ?>
 
        <div class="tabContainer">
            <?php
                foreach($tabs as $value => $label){
                    if($value == 'All'){
                        $link = 'leaderboard.php';
                    }
                    else{
                        $link = "leaderboard.php?role={$value}";
                    }
 
                    if($value == $filter){
                        echo "<a href='{$link}' class='tabBtn active'>{$label}</a>";
                    }
                    else{
                        echo "<a href='{$link}' class='tabBtn'>{$label}</a>";
                    }
                }
            ?>
        </div>
 
        <div class="contentContainer">
            <?php
                include("../dbconn.php");
 
                if($filter == 'All'){
                    $roleCondition = "u.role IN ('Passenger', 'Driver')";
                }
                else{
                    $roleCondition = "u.role = '{$filter}'";   // safe: $filter can only be Passenger or Driver
                }
 
                // CO2 per booking = station distance x co2KgPerKm
                // passenger gets it for their own bookings, driver gets it for every booking on their rides
                // only confirmed bookings on rides that already happened
                $queryRank = "SELECT u.userID, u.name, u.role, u.profilePicturePath,
                                ROUND(COALESCE(SUM(t.co2),0),2) AS totalCO2
                                FROM user u
                                LEFT JOIN (
                                    SELECT b.passengerID AS userID, s.distance * st.co2KgPerKm AS co2
                                    FROM booking b
                                    JOIN ride r ON r.rideID = b.rideID
                                    JOIN station s ON s.stationID = r.stationID
                                    JOIN setting st ON st.settingID = 'SET01'
                                    WHERE b.status = 'Confirmed'
                                    AND TIMESTAMP(r.departureDate, r.arrivalLeavingTime) <= NOW()
 
                                    UNION ALL
 
                                    SELECT r.driverID AS userID, s.distance * st.co2KgPerKm AS co2
                                    FROM booking b
                                    JOIN ride r ON r.rideID = b.rideID
                                    JOIN station s ON s.stationID = r.stationID
                                    JOIN setting st ON st.settingID = 'SET01'
                                    WHERE b.status = 'Confirmed'
                                    AND TIMESTAMP(r.departureDate, r.arrivalLeavingTime) <= NOW()
                                ) t ON t.userID = u.userID
                                WHERE {$roleCondition}
                                AND u.status = 'Active'
                                GROUP BY u.userID
                                ORDER BY totalCO2 DESC, u.name ASC;
                            ";
                $resultRank = mysqli_query($conn, $queryRank);
 
                if(mysqli_num_rows($resultRank)>0){
                    $rank = 0;
                    $count = 0;
                    $lastCO2 = null;
                    $myRank = 0;
 
                    while($row = mysqli_fetch_assoc($resultRank)){
                        $count++;
 
                        // same CO2 as the person above = same rank (1, 2, 2, 4)
                        if($row['totalCO2'] != $lastCO2){
                            $rank = $count;
                        }
                        $lastCO2 = $row['totalCO2'];
 
                        $name = htmlspecialchars($row['name']);
 
                        // profile picture, or the first letter of the name if there is none
                        if(!empty($row['profilePicturePath'])){
                            $picture = "<img src='../{$row['profilePicturePath']}' class='rankPicture' alt=''>";
                        }
                        else{
                            $picture = "<span class='rankPicture rankInitial'>" . strtoupper(substr($name, 0, 1)) . "</span>";
                        }
 
                        // highlight my own row
                        if($row['userID'] == $_SESSION['userID']){
                            $myRank = $rank;
                            $rowClass = 'boxContainer rankRow isMe';
                            $name = $name . " (You)";
                        }
                        else{
                            $rowClass = 'boxContainer rankRow';
                        }
 
                        echo
                        "<div class='{$rowClass}'>
                            <div class='boxToLeft'>
                                <span class='rankCircle rank{$rank}'>{$rank}</span>
                                {$picture}
                                <div>
                                    <h4>{$name}</h4>
                                    <span class='roleChip'>{$row['role']}</span>
                                </div>
                            </div>
                            <div class='boxToRight'>
                                {$row['totalCO2']} kg CO2
                            </div>
                        </div>";
                    }
 
                    if($myRank > 0){
                        echo "<p class='myRank'>Your rank: #{$myRank}</p>";
                    }
                }
                else{
                    echo "No users yet";
                }
            ?>
        </div>
    </div>
</main>
 
<?php include '../includes/footer.php'; ?>