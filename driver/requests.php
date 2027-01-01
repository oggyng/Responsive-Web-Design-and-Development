<?php
    session_start();

    if(!isset($_SESSION['role']) || $_SESSION['role'] != 'Driver'){
        header('Location: ../login.php');
        exit;
    }

    include("../dbconn.php");
    require_once "../includes/notification.php";

    $userID = $_SESSION['userID'];
    $isOpen = date('w') != 0;

    $resultVerify = mysqli_query($conn, "SELECT verifyStatus FROM driver WHERE userID = '{$userID}'");
    $isVerified = mysqli_fetch_assoc($resultVerify)['verifyStatus'] == 'Approved';

    if($_SERVER['REQUEST_METHOD'] == 'POST'){
        $message = '';

        if(isset($_POST['endLoyal']) && isset($_POST['loyalID']) && is_string($_POST['loyalID'])){
            $loyalID = $_POST['loyalID'];

            $stmt = mysqli_prepare($conn, "SELECT loyalID, passengerID, day, time FROM loyal WHERE loyalID = ? AND driverID = ? AND status = 'Ongoing'");
            mysqli_stmt_bind_param($stmt, "ss", $loyalID, $userID);
            mysqli_stmt_execute($stmt);
            $loyal = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

            if($loyal){
                $stmt = mysqli_prepare($conn, "UPDATE loyal SET status = 'Cancelled' WHERE loyalID = ? AND status = 'Ongoing'");
                mysqli_stmt_bind_param($stmt, "s", $loyalID);
                mysqli_stmt_execute($stmt);

                $loyalText = $loyal['day'] . ' ' . date_format(date_create($loyal['time']), 'H:i');
                addNotification($conn, $loyal['passengerID'], 'Loyal ride ended', "Your driver ended the weekly ride on {$loyalText}.");
                $message = 'Loyal ride ended.';
            }
            else{
                $message = 'This loyal ride is no longer active.';
            }
        }
        else if(!$isOpen){
            $message = '';
        }
        else if(!$isVerified){
            $message = 'Your driver account is not verified yet.';
        }
        else if(isset($_POST['choice']) && isset($_POST['bookingID']) && is_string($_POST['bookingID'])
                && ($_POST['choice'] === 'Accept' || $_POST['choice'] === 'Decline')){
            $bookingID = $_POST['bookingID'];

            $stmt = mysqli_prepare($conn, "SELECT b.bookingID, b.rideID, b.passengerID, r.departureDate, r.arrivalLeavingTime, d.maxSeat
                                            FROM booking b
                                            JOIN ride r ON r.rideID = b.rideID
                                            JOIN driver d ON d.userID = r.driverID
                                            WHERE b.bookingID = ?
                                            AND r.driverID = ?
                                            AND b.status = 'Pending'
                                            AND TIMESTAMP(r.departureDate, r.arrivalLeavingTime) >= NOW()");
            mysqli_stmt_bind_param($stmt, "ss", $bookingID, $userID);
            mysqli_stmt_execute($stmt);
            $booking = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

            if($booking){
                $rideText = date_format(date_create($booking['departureDate']), 'd/m/Y') . ' ' . date_format(date_create($booking['arrivalLeavingTime']), 'H:i');

                if($_POST['choice'] == 'Accept'){
                    $stmt = mysqli_prepare($conn, "SELECT COUNT(bookingID) AS confirmed FROM booking WHERE rideID = ? AND status = 'Confirmed'");
                    mysqli_stmt_bind_param($stmt, "s", $booking['rideID']);
                    mysqli_stmt_execute($stmt);
                    $confirmed = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))['confirmed'];

                    if($confirmed < $booking['maxSeat']){
                        $newStatus = 'Confirmed';
                        $message = 'Request accepted.';
                        addNotification($conn, $booking['passengerID'], 'Booking accepted', "Your ride on {$rideText} is confirmed.");
                    }
                    else{
                        $newStatus = 'Rejected';
                        $message = 'This ride is already full, so the request was rejected.';
                        addNotification($conn, $booking['passengerID'], 'Booking rejected', "Sorry, the ride on {$rideText} is full.");
                    }
                }
                else{
                    $newStatus = 'Rejected';
                    $message = 'Request declined.';
                    addNotification($conn, $booking['passengerID'], 'Booking rejected', "Sorry, your request for the ride on {$rideText} was declined.");
                }

                $stmt = mysqli_prepare($conn, "UPDATE booking SET status = ? WHERE bookingID = ? AND status = 'Pending'");
                mysqli_stmt_bind_param($stmt, "ss", $newStatus, $bookingID);
                mysqli_stmt_execute($stmt);

                if($newStatus == 'Confirmed'){
                    $stmt = mysqli_prepare($conn, "SELECT COUNT(bookingID) AS confirmed FROM booking WHERE rideID = ? AND status = 'Confirmed'");
                    mysqli_stmt_bind_param($stmt, "s", $booking['rideID']);
                    mysqli_stmt_execute($stmt);
                    if(mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))['confirmed'] > $booking['maxSeat']){
                        $stmt = mysqli_prepare($conn, "UPDATE booking SET status = 'Pending' WHERE bookingID = ?");
                        mysqli_stmt_bind_param($stmt, "s", $bookingID);
                        mysqli_stmt_execute($stmt);
                        $message = 'Someone else took the last seat just now. Please refresh.';
                    }
                }
            }
            else{
                $message = 'This request is no longer available.';
            }
        }
        else if(isset($_POST['loyalChoice']) && isset($_POST['loyalID']) && is_string($_POST['loyalID'])
                && ($_POST['loyalChoice'] === 'Approve' || $_POST['loyalChoice'] === 'Decline')){
            $loyalID = $_POST['loyalID'];

            $stmt = mysqli_prepare($conn, "SELECT loyalID, passengerID, day, time FROM loyal WHERE loyalID = ? AND driverID = ? AND status = 'Pending'");
            mysqli_stmt_bind_param($stmt, "ss", $loyalID, $userID);
            mysqli_stmt_execute($stmt);
            $loyal = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

            if($loyal){
                $loyalText = $loyal['day'] . ' ' . date_format(date_create($loyal['time']), 'H:i');

                if($_POST['loyalChoice'] == 'Approve'){
                    $newStatus = 'Ongoing';
                    $message = 'Loyal ride approved.';
                    addNotification($conn, $loyal['passengerID'], 'Loyal ride approved', "Your weekly ride on {$loyalText} is approved.");
                }
                else{
                    $newStatus = 'Cancelled';
                    $message = 'Loyal ride declined.';
                    addNotification($conn, $loyal['passengerID'], 'Loyal ride declined', "Sorry, your weekly ride request on {$loyalText} was declined.");
                }

                $stmt = mysqli_prepare($conn, "UPDATE loyal SET status = ? WHERE loyalID = ? AND status = 'Pending'");
                mysqli_stmt_bind_param($stmt, "ss", $newStatus, $loyalID);
                mysqli_stmt_execute($stmt);
            }
            else{
                $message = 'This request is no longer available.';
            }
        }

        $_SESSION['requestMessage'] = $message;
        header('Location: requests.php');
        exit;
    }

    $requiredRole = 'Driver';
    $pageTitle    = 'Requests';
    $activePage   = 'requests';
    $extraCss     = ['style/driver.css'];

    include '../includes/head.php';
    include '../includes/header.php';
?>

<main class="role-main">
    <div class="pageContainer">
        <h1>Requests</h1>
        <p class="pageDesc">Accept or decline passengers who want to join your rides</p>

        <?php
            if(!empty($_SESSION['requestMessage'])){
                echo "<p class='flashMsg'>" . htmlspecialchars($_SESSION['requestMessage']) . "</p>";
                unset($_SESSION['requestMessage']);
            }

            if(!$isOpen){
                echo "<p class='flashMsg closed'>Requests are closed on Sunday. You can accept or decline again from Monday 00:00.</p>";
            }

            if(!$isVerified){
                echo "<p class='flashMsg closed'>Awaiting admin verification. You can accept passengers once your driver account is approved.</p>";
            }

            if($isOpen && $isVerified){
                $disabled = '';
            }
            else{
                $disabled = 'disabled';
            }
        ?>

        <div class="contentContainer">
            <h2>Ride requests</h2>
            <?php
                $queryRequest = "SELECT b.bookingID, r.departureDate, r.arrivalLeavingTime, r.direction, s.stationName,
                                    u.name, u.profilePicturePath, d.maxSeat, COUNT(c.bookingID) AS confirmed
                                    FROM booking b
                                    JOIN ride r ON r.rideID = b.rideID
                                    JOIN user u ON u.userID = b.passengerID
                                    JOIN station s ON s.stationID = r.stationID
                                    JOIN driver d ON d.userID = r.driverID
                                    LEFT JOIN booking c ON c.rideID = r.rideID AND c.status = 'Confirmed'
                                    WHERE r.driverID = '{$userID}'
                                    AND b.status = 'Pending'
                                    AND TIMESTAMP(r.departureDate, r.arrivalLeavingTime) >= NOW()
                                    GROUP BY b.bookingID
                                    ORDER BY r.departureDate ASC, r.arrivalLeavingTime ASC;
                                    ";
                $resultRequest = mysqli_query($conn, $queryRequest);

                if(mysqli_num_rows($resultRequest)>0){
                    while($row = mysqli_fetch_assoc($resultRequest)){
                        $name = htmlspecialchars($row['name']);
                        $station = htmlspecialchars($row['stationName']);
                        $date = date_format(date_create($row['departureDate']), 'D, d/m/Y');
                        $time = date_format(date_create($row['arrivalLeavingTime']), 'H:i');

                        if($row['direction'] == 'To'){
                            $direction = "{$station} &rarr; APU";
                        }
                        else{
                            $direction = "APU &rarr; {$station}";
                        }

                        if(!empty($row['profilePicturePath'])){
                            $picture = "<img src='../assets/userPfp/" . htmlspecialchars($row['profilePicturePath']) . "' class='reqPicture' alt=''>";
                        }
                        else{
                            $picture = "<span class='reqPicture reqInitial'>" . strtoupper(substr($name, 0, 1)) . "</span>";
                        }

                        if($row['confirmed'] >= $row['maxSeat']){
                            $seats = "<span class='seatChip full'>Full {$row['confirmed']} / {$row['maxSeat']}</span>";
                            $acceptDisabled = 'disabled';
                        }
                        else{
                            $seats = "<span class='seatChip'>{$row['confirmed']} / {$row['maxSeat']} seats taken</span>";
                            $acceptDisabled = $disabled;
                        }

                        echo
                        "<div class='boxContainer reqRow'>
                            <div class='boxToLeft'>
                                {$picture}
                                <div class='reqInfo'>
                                    <h4>{$name}</h4>
                                    {$date} &middot; {$time}<br>
                                    {$direction}<br>
                                    {$seats}
                                </div>
                            </div>
                            <div class='boxToRight'>
                                <form action='' method='post' class='reqActions'>
                                    <input type='hidden' name='bookingID' value='{$row['bookingID']}'>
                                    <input type='submit' name='choice' value='Accept' class='acceptBtn' {$acceptDisabled}>
                                    <input type='submit' name='choice' value='Decline' class='declineBtn' {$disabled}>
                                </form>
                            </div>
                        </div>";
                    }
                }
                else{
                    echo "<p class='emptyNote'>No pending requests</p>";
                }
            ?>
        </div>

        <div class="contentContainer">
            <h2>Loyal ride requests</h2>
            <?php
                $queryLoyal = "SELECT l.loyalID, l.day, l.time, l.direction, u.name, u.profilePicturePath, s.stationName
                                FROM loyal l
                                JOIN user u ON u.userID = l.passengerID
                                JOIN user me ON me.userID = l.driverID
                                JOIN station s ON s.stationID = me.stationID
                                WHERE l.driverID = '{$userID}'
                                AND l.status = 'Pending'
                                ORDER BY l.day ASC, l.time ASC;
                                ";
                $resultLoyal = mysqli_query($conn, $queryLoyal);

                if(mysqli_num_rows($resultLoyal)>0){
                    while($row = mysqli_fetch_assoc($resultLoyal)){
                        $name = htmlspecialchars($row['name']);
                        $station = htmlspecialchars($row['stationName']);
                        $time = date_format(date_create($row['time']), 'H:i');

                        if($row['direction'] == 'To'){
                            $direction = "{$station} &rarr; APU";
                        }
                        else{
                            $direction = "APU &rarr; {$station}";
                        }

                        if(!empty($row['profilePicturePath'])){
                            $picture = "<img src='../assets/userPfp/" . htmlspecialchars($row['profilePicturePath']) . "' class='reqPicture' alt=''>";
                        }
                        else{
                            $picture = "<span class='reqPicture reqInitial'>" . strtoupper(substr($name, 0, 1)) . "</span>";
                        }

                        echo
                        "<div class='boxContainer reqRow'>
                            <div class='boxToLeft'>
                                {$picture}
                                <div class='reqInfo'>
                                    <h4>{$name} <span class='loyalChip'>Loyal</span></h4>
                                    Every {$row['day']} &middot; {$time}<br>
                                    {$direction}
                                </div>
                            </div>
                            <div class='boxToRight'>
                                <form action='' method='post' class='reqActions'>
                                    <input type='hidden' name='loyalID' value='{$row['loyalID']}'>
                                    <input type='submit' name='loyalChoice' value='Approve' class='acceptBtn' {$disabled}>
                                    <input type='submit' name='loyalChoice' value='Decline' class='declineBtn' {$disabled}>
                                </form>
                            </div>
                        </div>";
                    }
                }
                else{
                    echo "<p class='emptyNote'>No pending loyal requests</p>";
                }
            ?>
        </div>

        <div class="contentContainer">
            <h2>My loyal passengers</h2>
            <?php
                $queryMyLoyal = "SELECT l.loyalID, l.day, l.time, l.direction, u.name, u.profilePicturePath, s.stationName
                                    FROM loyal l
                                    JOIN user u ON u.userID = l.passengerID
                                    JOIN user me ON me.userID = l.driverID
                                    JOIN station s ON s.stationID = me.stationID
                                    WHERE l.driverID = '{$userID}'
                                    AND l.status = 'Ongoing'
                                    ORDER BY l.day ASC, l.time ASC;
                                    ";
                $resultMyLoyal = mysqli_query($conn, $queryMyLoyal);

                if(mysqli_num_rows($resultMyLoyal)>0){
                    while($row = mysqli_fetch_assoc($resultMyLoyal)){
                        $name = htmlspecialchars($row['name']);
                        $station = htmlspecialchars($row['stationName']);
                        $time = date_format(date_create($row['time']), 'H:i');

                        if($row['direction'] == 'To'){
                            $direction = "{$station} &rarr; APU";
                        }
                        else{
                            $direction = "APU &rarr; {$station}";
                        }

                        if(!empty($row['profilePicturePath'])){
                            $picture = "<img src='../assets/userPfp/" . htmlspecialchars($row['profilePicturePath']) . "' class='reqPicture' alt=''>";
                        }
                        else{
                            $picture = "<span class='reqPicture reqInitial'>" . strtoupper(substr($name, 0, 1)) . "</span>";
                        }

                        echo
                        "<div class='boxContainer reqRow'>
                            <div class='boxToLeft'>
                                {$picture}
                                <div class='reqInfo'>
                                    <h4>{$name} <span class='loyalChip'>Ongoing</span></h4>
                                    Every {$row['day']} &middot; {$time}<br>
                                    {$direction}
                                </div>
                            </div>
                            <div class='boxToRight'>
                                <form action='' method='post' class='reqActions' onsubmit=\"return confirm('End this weekly ride?')\">
                                    <input type='hidden' name='loyalID' value='{$row['loyalID']}'>
                                    <input type='submit' name='endLoyal' value='End' class='declineBtn'>
                                </form>
                            </div>
                        </div>";
                    }
                }
                else{
                    echo "<p class='emptyNote'>No loyal passengers yet</p>";
                }
            ?>
        </div>

        <p class="closeNote">Requests close Saturday 11:59 PM</p>
    </div>
</main>

<?php
    mysqli_close($conn);
    include '../includes/footer.php';
?>