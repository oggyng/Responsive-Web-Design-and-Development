<?php
    session_start();
    // test page
    $requiredRole = 'Driver';
    $pageTitle    = 'My rides';
    $activePage   = 'rides';
    $extraCss = ['style/driver.css'];

    require_once '../includes/auth.php';
    include('../dbconn.php');

    if(isset($_POST['addRide'])){
        $nextMonday = date_create('next monday');
        if(date('w')==0){
            date_modify($nextMonday, '+7 days');
        }

        $dayIndex = -1;
        for($i=0;$i<5;$i++){
            $checkDate = clone $nextMonday;
            date_modify($checkDate, "+{$i} days");
            if(date_format($checkDate, 'Y-m-d') == $_POST['selectDay']){
                $dayIndex = $i;
            }
        }

        $hour = $_POST['selectTimeHr'];
        $minute = $_POST['selectTimeMin'];
        $direction = $_POST['selectDirection'];

        if(date('w')==0){
            $_SESSION['rideMessage'] = 'Adding rides is closed on Sunday. Please come back on Monday.';
        }
        else if($dayIndex == -1){
            $_SESSION['rideMessage'] = 'Please choose a day from next week.';
        }
        else if($hour < 7 || $hour > 18 || ($minute != '00' && $minute != '15' && $minute != '30' && $minute != '45')){
            $_SESSION['rideMessage'] = 'Please choose a valid time.';
        }
        else if($direction != 'To' && $direction != 'From'){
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
                $resultLast = mysqli_query($conn, "SELECT MAX(rideID) AS lastID FROM ride");
                $last = mysqli_fetch_assoc($resultLast)['lastID'];
                if($last == null){
                    $number = 1;
                }
                else{
                    $number = (int)substr($last, 2) + 1;
                }
                $newID = 'RD' . str_pad($number, 7, '0', STR_PAD_LEFT);

                $resultStation = mysqli_query($conn, "SELECT stationID FROM user WHERE userID = '{$_SESSION['userID']}'");
                $stationID = mysqli_fetch_assoc($resultStation)['stationID'];

                $stmt = mysqli_prepare($conn, "INSERT INTO ride (rideID, driverID, departureDate, arrivalLeavingTime, direction, stationID) VALUES (?, ?, ?, ?, ?, ?)");
                mysqli_stmt_bind_param($stmt, "ssssss", $newID, $_SESSION['userID'], $date, $time, $direction, $stationID);
                mysqli_stmt_execute($stmt);

                $_SESSION['rideMessage'] = 'Ride slot added.';
                header("Location: my-rides.php?week=next&day={$dayIndex}");
                exit;
            }
        }

        header('Location: my-rides.php');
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
                include('../dbconn.php');

                if(isset($_GET['week']) && $_GET['week'] == 'next'){
                    $week = 'next';
                }
                else{
                    $week = 'this';
                }

                $todayNum = date('N') - 1;
                if(isset($_GET['day']) && $_GET['day'] >= 0 && $_GET['day'] <= 4){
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
                            $direction = "<i class='fa fa-train' title='{$row['stationName']}'></i> <i class='fas fa-arrow-right'></i> <i class='fas fa-building'></i>";
                        }
                        else{
                            $direction = "<i class='fas fa-building'></i> <i class='fas fa-arrow-right'></i> <i class='fa fa-train' title='{$row['stationName']}'></i>";
                        }

                        $time = date_format($rideTime, 'h:i A');

                        echo "<div class='boxContainer' style='display: block;'>";
                        if($rideCount > 1){
                            echo "<h4>Ride {$rideNum}</h4>";
                        }

                        echo
                        "<div class='infoRow'><span>Time</span><b>{$time}</b></div>
                        <div class='infoRow'><span>Direction</span><b>{$direction}</b></div>
                        <div class='infoRow'><span>Station</span><b>{$row['stationName']}</b></div>
                        <div class='infoRow'><span>Seats</span><b>{$confirmed}/{$row['maxSeat']}</b></div>
                        <div class='infoRow'><span>Status</span><b>{$status}</b></div>";

                        echo "</div>";
                    }
                }
                else{
                    echo "<p class='emptyNote'>No ride on this day</p>";
                }
            ?>
        </div>
    </div>
</main>
<?php include '../includes/footer.php'; ?>