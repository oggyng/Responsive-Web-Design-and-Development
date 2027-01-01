<?php
    session_start();
    // test page
    $requiredRole = 'Driver';
    $pageTitle    = 'My rides';
    $activePage   = 'rides';
    $extraCss = ['style/driver.css'];

    require_once '../includes/auth.php';
    include('../dbconn.php');
    require_once '../includes/notification.php';

    $resultVerify = mysqli_query($conn, "SELECT verifyStatus FROM driver WHERE userID = '{$_SESSION['userID']}'");
    $verifyStatus = mysqli_fetch_assoc($resultVerify)['verifyStatus'];

    if(isset($_POST['addRide'])){
        $nextMonday = date_create('next monday');
        if(date('w')==0){
            date_modify($nextMonday, '+7 days');
        }

        $dayIndex = -1;
        for($i=0;$i<5;$i++){
            $checkDate = clone $nextMonday;
            date_modify($checkDate, "+{$i} days");
            if(isset($_POST['selectDay']) && date_format($checkDate, 'Y-m-d') === $_POST['selectDay']){
                $dayIndex = $i;
            }
        }

        $hour = '';
        $minute = '';
        $direction = '';
        if(isset($_POST['selectTimeHr']) && is_string($_POST['selectTimeHr'])){
            $hour = $_POST['selectTimeHr'];
        }
        if(isset($_POST['selectTimeMin']) && is_string($_POST['selectTimeMin'])){
            $minute = $_POST['selectTimeMin'];
        }
        if(isset($_POST['selectDirection']) && is_string($_POST['selectDirection'])){
            $direction = $_POST['selectDirection'];
        }

        $validHour = false;
        for($h=7;$h<=18;$h++){
            if($hour === str_pad($h, 2, '0', STR_PAD_LEFT)){
                $validHour = true;
            }
        }

        if($verifyStatus != 'Approved'){
            $_SESSION['rideMessage'] = 'Your driver account is not verified yet, so you cannot add rides.';
        }
        else if(date('w')==0){
            $_SESSION['rideMessage'] = 'Adding rides is closed on Sunday. Please come back on Monday.';
        }
        else if($dayIndex == -1){
            $_SESSION['rideMessage'] = 'Please choose a day from next week.';
        }
        else if(!$validHour || ($minute !== '00' && $minute !== '15' && $minute !== '30' && $minute !== '45')){
            $_SESSION['rideMessage'] = 'Please choose a valid time.';
        }
        else if($direction !== 'To' && $direction !== 'From'){
            $_SESSION['rideMessage'] = 'Please choose a direction.';
        }
        else{
            $date = $_POST['selectDay'];
            $time = $hour . ':' . $minute . ':00';

            $stmt = mysqli_prepare($conn, "SELECT rideID FROM ride WHERE driverID = ? AND departureDate = ? AND direction = ?");
            mysqli_stmt_bind_param($stmt, "sss", $_SESSION['userID'], $date, $direction);
            mysqli_stmt_execute($stmt);
            $resultSame = mysqli_stmt_get_result($stmt);

            if(mysqli_num_rows($resultSame) > 0){
                $_SESSION['rideMessage'] = 'You already have a ride ' . $direction . ' APU on that day.';
            }
            else{
                $resultStation = mysqli_query($conn, "SELECT stationID FROM user WHERE userID = '{$_SESSION['userID']}'");
                $stationID = mysqli_fetch_assoc($resultStation)['stationID'];

                for($try=0;$try<5;$try++){
                    $resultLast = mysqli_query($conn, "SELECT MAX(rideID) AS lastID FROM ride");
                    $last = mysqli_fetch_assoc($resultLast)['lastID'];
                    if($last == null){
                        $number = 1;
                    }
                    else{
                        $number = (int)substr($last, 2) + 1;
                    }
                    $newID = 'RD' . str_pad($number, 7, '0', STR_PAD_LEFT);

                    $stmt = mysqli_prepare($conn, "INSERT IGNORE INTO ride (rideID, driverID, departureDate, arrivalLeavingTime, direction, stationID) VALUES (?, ?, ?, ?, ?, ?)");
                    mysqli_stmt_bind_param($stmt, "ssssss", $newID, $_SESSION['userID'], $date, $time, $direction, $stationID);
                    mysqli_stmt_execute($stmt);
                    if(mysqli_stmt_affected_rows($stmt) == 1){
                        break;
                    }
                }

                $_SESSION['rideMessage'] = 'Ride slot added.';
                header("Location: my-rides.php?week=next&day={$dayIndex}");
                exit;
            }
        }

        header('Location: my-rides.php');
        exit;
    }

    if(isset($_POST['editRide']) || isset($_POST['cancelRide'])){
        $rideID = '';
        if(isset($_POST['rideID']) && is_string($_POST['rideID'])){
            $rideID = $_POST['rideID'];
        }

        $stmt = mysqli_prepare($conn, "SELECT * FROM ride WHERE rideID = ? AND driverID = ?");
        mysqli_stmt_bind_param($stmt, "ss", $rideID, $_SESSION['userID']);
        mysqli_stmt_execute($stmt);
        $ride = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

        $backLink = 'my-rides.php';

        if($ride == null){
            $_SESSION['rideMessage'] = 'Ride not found.';
        }
        else{
            $oldTime = date_create($ride['departureDate'] . ' ' . $ride['arrivalLeavingTime']);
            $oldLabel = date_format($oldTime, 'D, d M h:i A');

            $thisMonday = date_create('monday this week');
            if($ride['departureDate'] >= date_format(date_modify(clone $thisMonday, '+7 days'), 'Y-m-d')){
                $backLink = 'my-rides.php?week=next&day=' . (date_format($oldTime, 'N') - 1);
            }
            else{
                $backLink = 'my-rides.php?week=this&day=' . (date_format($oldTime, 'N') - 1);
            }

            $stmt = mysqli_prepare($conn, "SELECT bookingID, passengerID FROM booking WHERE rideID = ? AND (status = 'Pending' OR status = 'Confirmed')");
            mysqli_stmt_bind_param($stmt, "s", $rideID);
            mysqli_stmt_execute($stmt);
            $resultPassengers = mysqli_stmt_get_result($stmt);
            $passengers = [];
            while($row = mysqli_fetch_assoc($resultPassengers)){
                $passengers[] = $row['passengerID'];
            }

            if(isset($_POST['cancelRide'])){
                if($oldTime <= date_create()){
                    $_SESSION['rideMessage'] = 'This ride has already started, so it cannot be cancelled.';
                }
                else{
                    foreach($passengers as $passengerID){
                        addNotification($conn, $passengerID, 'Ride cancelled', 'Your driver cancelled the ride on ' . $oldLabel . '.');
                    }

                    $stmt = mysqli_prepare($conn, "DELETE FROM booking WHERE rideID = ?");
                    mysqli_stmt_bind_param($stmt, "s", $rideID);
                    mysqli_stmt_execute($stmt);

                    $stmt = mysqli_prepare($conn, "DELETE FROM ride WHERE rideID = ?");
                    mysqli_stmt_bind_param($stmt, "s", $rideID);
                    mysqli_stmt_execute($stmt);

                    $_SESSION['rideMessage'] = 'Ride cancelled. Your passengers have been told.';
                }
            }
            else{
                $hour = '';
                $minute = '';
                $direction = '';
                if(isset($_POST['editHr']) && is_string($_POST['editHr'])){
                    $hour = $_POST['editHr'];
                }
                if(isset($_POST['editMin']) && is_string($_POST['editMin'])){
                    $minute = $_POST['editMin'];
                }
                if(isset($_POST['editDirection']) && is_string($_POST['editDirection'])){
                    $direction = $_POST['editDirection'];
                }

                $validHour = false;
                for($h=7;$h<=18;$h++){
                    if($hour === str_pad($h, 2, '0', STR_PAD_LEFT)){
                        $validHour = true;
                    }
                }

                $stmt = mysqli_prepare($conn, "SELECT rideID FROM ride WHERE driverID = ? AND departureDate = ? AND direction = ? AND rideID <> ?");
                mysqli_stmt_bind_param($stmt, "ssss", $_SESSION['userID'], $ride['departureDate'], $direction, $rideID);
                mysqli_stmt_execute($stmt);
                $resultSame = mysqli_stmt_get_result($stmt);

                if($oldTime < date_create('+48 hours')){
                    $_SESSION['rideMessage'] = 'Rides can only be changed until 48 hours before they start.';
                }
                else if(!$validHour || ($minute !== '00' && $minute !== '15' && $minute !== '30' && $minute !== '45')){
                    $_SESSION['rideMessage'] = 'Please choose a valid time.';
                }
                else if($direction !== 'To' && $direction !== 'From'){
                    $_SESSION['rideMessage'] = 'Please choose a direction.';
                }
                else if(mysqli_num_rows($resultSame) > 0){
                    $_SESSION['rideMessage'] = 'You already have a ride ' . $direction . ' APU on that day.';
                }
                else{
                    $time = $hour . ':' . $minute . ':00';
                    $stmt = mysqli_prepare($conn, "UPDATE ride SET arrivalLeavingTime = ?, direction = ? WHERE rideID = ?");
                    mysqli_stmt_bind_param($stmt, "sss", $time, $direction, $rideID);
                    mysqli_stmt_execute($stmt);

                    if($direction == 'To'){
                        $newDirection = 'to APU';
                    }
                    else{
                        $newDirection = 'from APU';
                    }
                    $newLabel = date_format(date_create($ride['departureDate'] . ' ' . $time), 'D, d M h:i A');
                    foreach($passengers as $passengerID){
                        addNotification($conn, $passengerID, 'Ride changed', 'Your ride on ' . $oldLabel . ' is now ' . $newLabel . ' (' . $newDirection . ').');
                    }

                    $_SESSION['rideMessage'] = 'Ride updated. Your passengers have been told.';
                }
            }
        }

        header('Location: ' . $backLink);
        exit;
    }

    include '../includes/head.php';
    include '../includes/header.php';
?>

<main class="role-main">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <div class="pageContainer">      
        <h1>My Rides</h1>

        <?php
            if(isset($_SESSION['rideMessage'])){
                echo "<p class='flashMsg'>" . htmlspecialchars($_SESSION['rideMessage']) . "</p>";
                unset($_SESSION['rideMessage']);
            }

            if($verifyStatus != 'Approved'){
                echo "<p class='flashMsg closed'>Awaiting admin verification. You can add rides once your driver account is approved.</p>";
            }
        ?>
        <div class="contentContainer">
            <form action="" method="post" class="rideForm">
                <h2>Add ride slot</h2>

                <div class="formGroup">
                    <label class="inputLabel" for="selectDay">Day</label>
                    <select name="selectDay" id="selectDay" required>
                        <option value="" disabled selected hidden>Select a day</option>
                        <?php
                            $nextMonday = date_create('next monday');
                            if(date('w')==0){
                                date_modify($nextMonday, '+7 days');
                            }
                            for($i=0;$i<5;$i++){
                                $optionDate = clone $nextMonday;
                                date_modify($optionDate, "+{$i} days");
                                $value = date_format($optionDate, 'Y-m-d');
                                $label = date_format($optionDate, 'D, d M Y');
                                echo "<option value='{$value}'>{$label}</option>";
                            }
                        ?>
                    </select>
                </div>

                <div class="formGroup">
                    <label class="inputLabel" for="selectTimeHr">Time</label>
                    <div class="timeRow">
                        <select name="selectTimeHr" id="selectTimeHr" required>
                            <option value="" disabled selected hidden>Hour</option>
                            <option value="07">07</option>
                            <option value="08">08</option>
                            <option value="09">09</option>
                            <option value="10">10</option>
                            <option value="11">11</option>
                            <option value="12">12</option>
                            <option value="13">13</option>
                            <option value="14">14</option>
                            <option value="15">15</option>
                            <option value="16">16</option>
                            <option value="17">17</option>
                            <option value="18">18</option>
                        </select>
                        <span>:</span>
                        <select name="selectTimeMin" id="selectTimeMin" required>
                            <option value="" disabled selected hidden>Minute</option>
                            <option value="00">00</option>
                            <option value="15">15</option>
                            <option value="30">30</option>
                            <option value="45">45</option>
                        </select>
                    </div>
                </div>

                <div class="formGroup">
                    <label class="inputLabel" for="selectDirection">Direction</label>
                    <select name="selectDirection" id="selectDirection" required>
                        <option value="" disabled selected hidden>To APU / From APU</option>
                        <option value="To">To APU</option>
                        <option value="From">From APU</option>
                    </select>
                </div>

                <div class="formButtons">
                    <input type="submit" name="addRide" value="Add ride slot" class="addBtn">
                    <input type="reset" value="Reset" class="resetBtn">
                </div>
            </form>
        </div>

        <div class="contentContainer">
            <h2>Rides</h2>
            <?php
                if(isset($_GET['week']) && $_GET['week'] == 'next'){
                    $week = 'next';
                }
                else{
                    $week = 'this';
                }

                $todayNum = date('N') - 1;
                if(isset($_GET['day']) && is_string($_GET['day']) && $_GET['day'] >= '0' && $_GET['day'] <= '4' && strlen($_GET['day']) == 1){
                    $day = (int)$_GET['day'];
                }
                else if($week == 'this' && $todayNum <= 4){
                    $day = $todayNum;
                }
                else{
                    $day = 0;
                }

                $monday = date_create('monday this week');
                if($week == 'next'){
                    date_modify($monday, '+7 days');
                }
                $selectedDate = clone $monday;
                date_modify($selectedDate, "+{$day} days");
                $date = date_format($selectedDate, 'Y-m-d');

                $dayNames = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri'];
            ?>

            <div class="tabContainer">
                <a href="?week=this" class="tabBtn <?php if($week == 'this'){ echo 'active'; } ?>">This week</a>
                <a href="?week=next" class="tabBtn <?php if($week == 'next'){ echo 'active'; } ?>">Next week</a>
            </div>

            <div class="tabContainer">
                <?php
                    for($i=0;$i<5;$i++){
                        if($i == $day){
                            echo "<a href='?week={$week}&day={$i}' class='tabBtn active'>{$dayNames[$i]}</a>";
                        }
                        else{
                            echo "<a href='?week={$week}&day={$i}' class='tabBtn'>{$dayNames[$i]}</a>";
                        }
                    }
                ?>
            </div>

            <h4><?= date_format($selectedDate, 'l, d M Y') ?></h4>

            <?php
                $query = "SELECT * FROM ride r, station s, driver d
                            WHERE r.stationID = s.stationID
                            AND d.userID = r.driverID
                            AND r.driverID = '{$_SESSION['userID']}'
                            AND r.departureDate = '{$date}'
                            ORDER BY r.arrivalLeavingTime;
                ";
                $result = mysqli_query($conn, $query);

                $rideCount = mysqli_num_rows($result);
                $rideNum = 0;

                if($rideCount>0){
                    while($row = mysqli_fetch_assoc($result)){
                        $rideNum++;
                        $confirmed = mysqli_num_rows(mysqli_query($conn, "SELECT bookingID FROM booking WHERE rideID = '{$row['rideID']}' AND status = 'Confirmed'"));
                        $pending = mysqli_num_rows(mysqli_query($conn, "SELECT bookingID FROM booking WHERE rideID = '{$row['rideID']}' AND status = 'Pending'"));

                        $rideTime = date_create($row['departureDate'] . ' ' . $row['arrivalLeavingTime']);
                        $station = htmlspecialchars($row['stationName']);

                        if($rideTime < date_create()){
                            $status = "<span class='seatChip full'>Done</span>";
                        }
                        else if($confirmed >= $row['maxSeat']){
                            $status = "<span class='seatChip full'>Full</span>";
                        }
                        else if($date == date('Y-m-d')){
                            $status = "<span class='seatChip'>Today</span>";
                        }
                        else{
                            $status = "<span class='seatChip'>Open</span>";
                        }

                        if($pending > 0 && $rideTime >= date_create()){
                            $status .= " <span class='seatChip'>{$pending} request(s)</span>";
                        }

                        if($row['direction'] == 'To'){
                            $direction = "<i class='fa fa-train' title='{$station}'></i> <i class='fas fa-arrow-right'></i> <i class='fas fa-building'></i>";
                        }
                        else{
                            $direction = "<i class='fas fa-building'></i> <i class='fas fa-arrow-right'></i> <i class='fa fa-train' title='{$station}'></i>";
                        }

                        $time = date_format($rideTime, 'h:i A');

                        echo "<div class='boxContainer' style='display: block;'>";
                        if($rideCount > 1){
                            echo "<h4>Ride {$rideNum}</h4>";
                        }

                        echo
                        "<div class='infoRow'><span>Time</span><b>{$time}</b></div>
                        <div class='infoRow'><span>Direction</span><b>{$direction}</b></div>
                        <div class='infoRow'><span>Station</span><b>{$station}</b></div>
                        <div class='infoRow'><span>Seats</span><b>{$confirmed}/{$row['maxSeat']}</b></div>
                        <div class='infoRow'><span>Status</span><b>{$status}</b></div>";

                        if($rideTime >= date_create('+48 hours')){
                            $hourOptions = '';
                            for($h=7;$h<=18;$h++){
                                $hourText = str_pad($h, 2, '0', STR_PAD_LEFT);
                                if($hourText == date_format($rideTime, 'H')){
                                    $hourOptions .= "<option value='{$hourText}' selected>{$hourText}</option>";
                                }
                                else{
                                    $hourOptions .= "<option value='{$hourText}'>{$hourText}</option>";
                                }
                            }

                            $minuteOptions = '';
                            $minutes = ['00', '15', '30', '45'];
                            foreach($minutes as $m){
                                if($m == date_format($rideTime, 'i')){
                                    $minuteOptions .= "<option value='{$m}' selected>{$m}</option>";
                                }
                                else{
                                    $minuteOptions .= "<option value='{$m}'>{$m}</option>";
                                }
                            }

                            if($row['direction'] == 'To'){
                                $directionOptions = "<option value='To' selected>To APU</option><option value='From'>From APU</option>";
                            }
                            else{
                                $directionOptions = "<option value='To'>To APU</option><option value='From' selected>From APU</option>";
                            }

                            echo
                            "<form class='rideForm' action='my-rides.php' method='post'>
                                <input type='hidden' name='rideID' value='{$row['rideID']}'>
                                <div class='formGroup'>
                                    <label class='inputLabel'>Change time</label>
                                    <div class='timeRow'>
                                        <select name='editHr'>{$hourOptions}</select>
                                        <span>:</span>
                                        <select name='editMin'>{$minuteOptions}</select>
                                    </div>
                                </div>
                                <div class='formGroup'>
                                    <label class='inputLabel'>Change direction</label>
                                    <select name='editDirection'>{$directionOptions}</select>
                                </div>
                                <div class='formButtons'>
                                    <input type='submit' name='editRide' value='Save changes' class='addBtn'>
                                    <input type='submit' name='cancelRide' value='Cancel ride' class='resetBtn' onclick=\"return confirm('Cancel this ride? Your passengers will be told.')\">
                                </div>
                            </form>";
                        }
                        else if($rideTime > date_create()){
                            echo
                            "<p class='emptyNote'>Less than 48 hours to go, so the time can no longer be changed.</p>
                            <form action='my-rides.php' method='post'>
                                <input type='hidden' name='rideID' value='{$row['rideID']}'>
                                <div class='formButtons'>
                                    <input type='submit' name='cancelRide' value='Cancel ride' class='resetBtn' onclick=\"return confirm('Cancel this ride? Your passengers will be told.')\">
                                </div>
                            </form>";
                        }

                        echo "</div>";
                    }
                }
                else{
                    echo "<p class='emptyNote'>No ride on this day</p>";
                }
            ?>
        </div>

        <div class="contentContainer">
            <?php
                $queryHistory = "SELECT r.rideID, r.departureDate, r.arrivalLeavingTime, r.direction, s.stationName, s.distance, d.maxSeat, st.co2KgPerKm, COUNT(b.bookingID) AS passengers
                                FROM ride r
                                JOIN station s ON s.stationID = r.stationID
                                JOIN driver d ON d.userID = r.driverID
                                JOIN setting st ON st.settingID = 'SET01'
                                LEFT JOIN booking b ON b.rideID = r.rideID AND b.status = 'Confirmed'
                                WHERE r.driverID = '{$_SESSION['userID']}'
                                AND TIMESTAMP(r.departureDate, r.arrivalLeavingTime) <= NOW()
                                GROUP BY r.rideID
                                ORDER BY r.departureDate DESC, r.arrivalLeavingTime DESC;
                                ";
                $resultHistory = mysqli_query($conn, $queryHistory);
                $historyCount = mysqli_num_rows($resultHistory);

                echo "<div class='sectionHead'><h2>Ride history</h2><span class='badgeCount'>{$historyCount} rides</span></div>";

                if($historyCount > 0){
                    echo "<div class='historyList'>";
                    while($row = mysqli_fetch_assoc($resultHistory)){
                        $rideTime = date_create($row['departureDate'] . ' ' . $row['arrivalLeavingTime']);
                        $station = htmlspecialchars($row['stationName']);
                        $co2 = round($row['passengers'] * $row['distance'] * $row['co2KgPerKm'], 2);

                        if($row['direction'] == 'To'){
                            $direction = "{$station} → APU";
                        }
                        else{
                            $direction = "APU → {$station}";
                        }

                        $full = '';
                        if($row['passengers'] >= $row['maxSeat']){
                            $full = " <span class='seatChip full'>Full</span>";
                        }

                        echo
                        "<div class='boxContainer badgeBox'>
                            <div class='boxToLeft'>
                                <div class='badgeIcon dateTile'>
                                    <b>" . date_format($rideTime, 'd') . "</b>
                                    <small>" . date_format($rideTime, 'M') . "</small>
                                </div>
                                <div class='badgeText'>
                                    <h4>" . date_format($rideTime, 'D, h:i A') . "</h4>
                                    {$direction}
                                </div>
                            </div>
                            <div class='boxToRight'>
                                <b>{$row['passengers']}/{$row['maxSeat']} passengers{$full}</b>
                                <small>{$co2} kg CO2 saved</small>
                            </div>
                        </div>";
                    }
                    echo "</div>";
                }
                else{
                    echo "<p class='emptyNote'>No past rides yet</p>";
                }
            ?>
        </div>
    </div>
</main>
<?php include '../includes/footer.php'; ?>