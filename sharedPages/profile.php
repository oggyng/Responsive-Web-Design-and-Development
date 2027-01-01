<?php
    $sharedRoles  = ['Passenger', 'Driver', 'Admin', 'Analytic'];
    $pageTitle    = 'Profile';
    $activePage   = '';
    $extraCss     = ['style/driver.css'];

    require_once '../includes/auth.php';
    require_once '../dbconn.php';

    $days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'];
    $hasTimetable = ($_SESSION['role'] == 'Passenger' || $_SESSION['role'] == 'Driver');

    $userQuery = "SELECT * FROM user, station
                    WHERE user.stationID = station.stationID
                    AND userID = '{$_SESSION['userID']}';
    ";

    $result = mysqli_query($conn, $userQuery);

    if(mysqli_num_rows($result)>0){
        while($row = mysqli_fetch_assoc($result)){
            $userName = $row['name'];
            $userPhoneNum = $row['phoneNumber'];
            $userStation = $row['stationID'];
            $userCurrentPassword = $row['password'];
            $userTravel = $row['travelDuration'];
            $stationDistance = $row['distance'];
        }
    }

    $isDriver = ($_SESSION['role'] == 'Driver');
    if($isDriver){
        $resultDriver = mysqli_query($conn, "SELECT * FROM driver WHERE userID = '{$_SESSION['userID']}'");
        $driver = mysqli_fetch_assoc($resultDriver);

        $resultSetting = mysqli_query($conn, "SELECT * FROM setting WHERE settingID = 'SET01'");
        $setting = mysqli_fetch_assoc($resultSetting);
        $suggestedFee = round($stationDistance * $setting['fuelUseLPer100km'] / 100 * $setting['petrolPricePerLitre'], 2);
        $minFee = round($suggestedFee * 0.8, 2);
        $maxFee = round($suggestedFee * 1.2, 2);

        $queryBooked = "SELECT COUNT(b.bookingID) AS booked
                        FROM ride r
                        JOIN booking b ON b.rideID = r.rideID AND b.status = 'Confirmed'
                        WHERE r.driverID = '{$_SESSION['userID']}'
                        AND TIMESTAMP(r.departureDate, r.arrivalLeavingTime) > NOW()
                        GROUP BY r.rideID
                        ORDER BY booked DESC
                        LIMIT 1;
                        ";
        $resultBooked = mysqli_query($conn, $queryBooked);
        $mostBooked = 0;
        if(mysqli_num_rows($resultBooked) > 0){
            $mostBooked = mysqli_fetch_assoc($resultBooked)['booked'];
        }
    }

    if(isset($_POST['saveCar']) && $isDriver){
        $newSeat = (int)$_POST['maxSeat'];
        $newFee = trim($_POST['preferredPrice']);

        if($newSeat < 1 || $newSeat > 6){
            $_SESSION['profileMessage'] = 'Seats must be between 1 and 6.';
        }
        else if($newSeat < $mostBooked){
            $_SESSION['profileMessage'] = 'One of your upcoming rides already has ' . $mostBooked . ' passengers, so seats cannot be lower than that.';
        }
        else if($newFee != '' && (!is_numeric($newFee) || $newFee < $minFee || $newFee > $maxFee)){
            $_SESSION['profileMessage'] = 'Fee must be between RM ' . $minFee . ' and RM ' . $maxFee . '.';
        }
        else{
            if($newFee == ''){
                $stmt = mysqli_prepare($conn, "UPDATE driver SET maxSeat = ?, preferredPrice = NULL WHERE userID = ?");
                mysqli_stmt_bind_param($stmt, "is", $newSeat, $_SESSION['userID']);
            }
            else{
                $stmt = mysqli_prepare($conn, "UPDATE driver SET maxSeat = ?, preferredPrice = ? WHERE userID = ?");
                mysqli_stmt_bind_param($stmt, "ids", $newSeat, $newFee, $_SESSION['userID']);
            }
            mysqli_stmt_execute($stmt);
            $_SESSION['profileMessage'] = 'Car details saved.';
        }
        header('Location: profile.php');
        exit;
    }

    if(isset($_POST['saveCarImage']) && $isDriver){
        if(isset($_FILES['carImage']) && $_FILES['carImage']['error'] == 0){
            $fileType = $_FILES['carImage']['type'];
            if($_FILES['carImage']['size'] > 5 * 1024 * 1024){
                $_SESSION['profileMessage'] = 'Car picture must be 5 MB or smaller.';
            }
            else if($fileType == 'image/png' || $fileType == 'image/jpeg' || $fileType == 'image/webp'){
                if($fileType == 'image/png'){
                    $extension = 'png';
                }
                else if($fileType == 'image/jpeg'){
                    $extension = 'jpg';
                }
                else{
                    $extension = 'webp';
                }
                if(!is_dir('../uploads/cars')){
                    mkdir('../uploads/cars', 0755, true);
                }
                $carPath = 'uploads/cars/' . $_SESSION['userID'] . '_' . time() . '.' . $extension;
                move_uploaded_file($_FILES['carImage']['tmp_name'], '../' . $carPath);

                $stmt = mysqli_prepare($conn, "UPDATE driver SET carImagePath = ? WHERE userID = ?");
                mysqli_stmt_bind_param($stmt, "ss", $carPath, $_SESSION['userID']);
                mysqli_stmt_execute($stmt);
                $_SESSION['profileMessage'] = 'Car picture updated.';
            }
            else{
                $_SESSION['profileMessage'] = 'Please choose a PNG, JPG or WEBP picture.';
            }
        }
        else{
            $_SESSION['profileMessage'] = 'Please choose a picture first.';
        }
        header('Location: profile.php');
        exit;
    }

    if(isset($_POST['savePicture'])){
        if(isset($_FILES['selectFile']) && $_FILES['selectFile']['error'] == 0){
            if($_FILES['selectFile']['type'] == 'image/png'){
                $fileName = $_SESSION['userID'] . '.png';
                move_uploaded_file($_FILES['selectFile']['tmp_name'], '../assets/userPfp/' . $fileName);

                $stmt = mysqli_prepare($conn, "UPDATE user SET profilePicturePath = ? WHERE userID = ?");
                mysqli_stmt_bind_param($stmt, "ss", $fileName, $_SESSION['userID']);
                mysqli_stmt_execute($stmt);

                $_SESSION['profile_pic'] = $fileName;
                $_SESSION['profileMessage'] = 'Profile picture updated.';
            }
            else{
                $_SESSION['profileMessage'] = 'Please choose a PNG picture.';
            }
        }
        else{
            $_SESSION['profileMessage'] = 'Please choose a picture first.';
        }
        header('Location: profile.php');
        exit;
    }

    if(isset($_POST['save'])){
        $newName = trim($_POST['name']);
        $newPhoneNum = trim($_POST['phoneNum']);
        $newStation = $_POST['station'];

        $stmt = mysqli_prepare($conn, "UPDATE user SET name = ?, phoneNumber = ?, stationID = ? WHERE userID = ?");
        mysqli_stmt_bind_param($stmt, "ssss", $newName, $newPhoneNum, $newStation, $_SESSION['userID']);
        mysqli_stmt_execute($stmt);

        $_SESSION['name'] = $newName;
        $_SESSION['profileMessage'] = 'Personal details saved.';
        header('Location: profile.php');
        exit;
    }

    if(isset($_POST['updateP'])){
        if(!password_verify($_POST['currentP'], $userCurrentPassword)){
            $_SESSION['profileMessage'] = 'Current password is wrong.';
        }
        else if(strlen($_POST['newP']) < 8){
            $_SESSION['profileMessage'] = 'New password must be at least 8 characters.';
        }
        else if($_POST['newP'] != $_POST['confirmP']){
            $_SESSION['profileMessage'] = 'New password and confirm password do not match.';
        }
        else{
            $newHash = password_hash($_POST['newP'], PASSWORD_DEFAULT);
            $stmt = mysqli_prepare($conn, "UPDATE user SET password = ? WHERE userID = ?");
            mysqli_stmt_bind_param($stmt, "ss", $newHash, $_SESSION['userID']);
            mysqli_stmt_execute($stmt);
            $_SESSION['profileMessage'] = 'Password updated.';
        }
        header('Location: profile.php');
        exit;
    }

    if(isset($_POST['saveTimetable']) && $hasTimetable){
        $timetableError = '';
        $travel = trim($_POST['travelDuration']);
        if($travel != '' && (!is_numeric($travel) || $travel < 0 || $travel > 180)){
            $timetableError = 'Travel time must be between 0 and 180 minutes.';
        }
        for($i=0;$i<5;$i++){
            $start = $_POST['start' . $i];
            $end = $_POST['end' . $i];
            if(($start == '' && $end != '') || ($start != '' && $end == '')){
                $timetableError = 'Please fill in both start and end time for ' . $days[$i] . '.';
            }
            else if($start != '' && $end <= $start){
                $timetableError = 'End time must be after start time for ' . $days[$i] . '.';
            }
        }

        if($timetableError != ''){
            $_SESSION['profileMessage'] = $timetableError;
        }
        else{
            $stmt = mysqli_prepare($conn, "DELETE FROM timetable WHERE userID = ?");
            mysqli_stmt_bind_param($stmt, "s", $_SESSION['userID']);
            mysqli_stmt_execute($stmt);

            if($travel == ''){
                $stmt = mysqli_prepare($conn, "UPDATE user SET travelDuration = NULL WHERE userID = ?");
                mysqli_stmt_bind_param($stmt, "s", $_SESSION['userID']);
            }
            else{
                $travel = (int)$travel;
                $stmt = mysqli_prepare($conn, "UPDATE user SET travelDuration = ? WHERE userID = ?");
                mysqli_stmt_bind_param($stmt, "is", $travel, $_SESSION['userID']);
            }
            mysqli_stmt_execute($stmt);

            for($i=0;$i<5;$i++){
                $start = $_POST['start' . $i];
                $end = $_POST['end' . $i];
                if($start != ''){
                    $resultLast = mysqli_query($conn, "SELECT MAX(timetableID) AS lastID FROM timetable");
                    $last = mysqli_fetch_assoc($resultLast)['lastID'];
                    if($last == null){
                        $number = 1;
                    }
                    else{
                        $number = (int)substr($last, 1) + 1;
                    }
                    $newID = 'T' . str_pad($number, 7, '0', STR_PAD_LEFT);

                    $stmt = mysqli_prepare($conn, "INSERT INTO timetable (timetableID, userID, day, startTime, endTime) VALUES (?, ?, ?, ?, ?)");
                    mysqli_stmt_bind_param($stmt, "sssss", $newID, $_SESSION['userID'], $days[$i], $start, $end);
                    mysqli_stmt_execute($stmt);
                }
            }
            $_SESSION['profileMessage'] = 'Timetable saved.';
        }
        header('Location: profile.php');
        exit;
    }

    $stationResult = mysqli_query($conn, "SELECT * FROM station ORDER BY stationName");

    $startTimes = ['', '', '', '', ''];
    $endTimes = ['', '', '', '', ''];
    $timetableResult = mysqli_query($conn, "SELECT * FROM timetable WHERE userID = '{$_SESSION['userID']}'");
    while($row = mysqli_fetch_assoc($timetableResult)){
        for($i=0;$i<5;$i++){
            if($row['day'] == $days[$i]){
                $startTimes[$i] = date_format(date_create($row['startTime']), 'H:i');
                $endTimes[$i] = date_format(date_create($row['endTime']), 'H:i');
            }
        }
    }

    include '../includes/head.php';
    include '../includes/header.php';
?>

<main class="role-main">
    <div class="pageContainer">
        <h1>Profile</h1>

        <?php
            if(isset($_SESSION['profileMessage'])){
                echo "<p class='flashMsg'>" . htmlspecialchars($_SESSION['profileMessage']) . "</p>";
                unset($_SESSION['profileMessage']);
            }
        ?>

        <div class="contentContainer">
            <div class="boxContainer">
                <div class="boxToLeft">
                    <?php if ($_SESSION['profile_pic']!=''): ?>
                        <img class="reqPicture" src="<?= "../assets/userPfp/".htmlspecialchars($_SESSION['profile_pic']) ?>" alt="Your profile picture" style="width: 100px; height: 100px;">
                    <?php else: ?>
                        <span class='reqPicture reqInitial' style="width: 100px; height: 100px;"><?= strtoupper(substr($_SESSION['name'], 0, 1)) ?></span>
                    <?php endif; ?>
                    <div>
                        <h3><?= htmlspecialchars($_SESSION['name']) ?></h3>
                        <p><?= $_SESSION['userID'] ?></p>
                        <p><?= $_SESSION['role'] ?></p>
                    </div>
                </div>
            </div>

            <form class="contact-form" action="profile.php" method="post" enctype="multipart/form-data">
                <div class="form-group">
                    <label class="inputLabel" for="selectFile">Change profile picture (PNG only)</label>
                    <input type="file" name="selectFile" id="selectFile" accept="image/png" required>
                </div>
                <input class="resetBtn submit-btn" type="submit" name="savePicture" value="Upload picture">
            </form>
        </div>

        <div class="contentContainer">
            <h2>Personal details</h2>
            <form class="rideForm contact-form" action="profile.php" method="post">
                <div class="form-group">
                    <label class="inputLabel" for="name">Full Name</label>
                    <input type="text" name="name" id="name" maxlength="30" value="<?= htmlspecialchars($userName) ?>" required>
                </div>
                <div class="form-group">
                    <label class="inputLabel" for="phoneNum">Phone Number</label>
                    <input type="tel" name="phoneNum" id="phoneNum" maxlength="13" pattern="[0-9+\-]{9,13}" placeholder="e.g. 012-3456789" value="<?= htmlspecialchars($userPhoneNum) ?>" required>
                </div>
                <div class="form-group">
                    <label class="inputLabel" for="station">Station</label>
                    <select name="station" id="station" required>
                        <?php
                            while($row = mysqli_fetch_assoc($stationResult)){
                                if($row['stationID'] == $userStation){
                                    echo "<option value='{$row['stationID']}' selected>{$row['stationName']} ({$row['distance']} km)</option>";
                                }
                                else{
                                    echo "<option value='{$row['stationID']}'>{$row['stationName']} ({$row['distance']} km)</option>";
                                }
                            }
                        ?>
                    </select>
                </div>
                <div class="formButtons">
                    <input class="addBtn" type="submit" name="save" value="Save changes">
                    <input class="resetBtn" type="reset" value="Reset">
                </div>
            </form>
        </div>

        <div class="contentContainer">
            <h2>Change password</h2>
            <form class="contact-form" action="profile.php" method="post">
                <div class="form-group">
                    <label class="inputLabel" for="currentP">Current Password</label>
                    <input type="password" name="currentP" id="currentP" required>
                </div>
                <div class="form-group">
                    <label class="inputLabel" for="newP">New Password</label>
                    <input type="password" name="newP" id="newP" minlength="8" required>
                </div>
                <div class="form-group">
                    <label class="inputLabel" for="confirmP">Confirm Password</label>
                    <input type="password" name="confirmP" id="confirmP" minlength="8" required>
                </div>
                <div class="formButtons">
                    <input class="addBtn" type="submit" name="updateP" value="Update Password">
                    <button class="resetBtn" type="button" id="showPBtn" onclick="showPassword()">Show password</button>
                </div>
            </form>
        </div>

        <?php if ($isDriver): ?>
        <div class="contentContainer">
            <h2>Car details</h2>
            <div class="boxContainer">
                <div class="boxToLeft">
                    <img class="reqPicture" src="<?= '../' . htmlspecialchars($driver['carImagePath']) ?>" alt="Your car" style="width: 140px; height: 100px; border-radius: 12px;">
                    <div>
                        <h3><?= htmlspecialchars($driver['carPlateNumber']) ?></h3>
                        <p>Verification: <?= $driver['verifyStatus'] ?></p>
                    </div>
                </div>
            </div>

            <form class="contact-form" action="profile.php" method="post" enctype="multipart/form-data">
                <div class="form-group">
                    <label class="inputLabel" for="carImage">Change car picture (PNG, JPG or WEBP, max 5 MB)</label>
                    <input type="file" name="carImage" id="carImage" accept="image/png, image/jpeg, image/webp" required>
                </div>
                <input class="resetBtn submit-btn" type="submit" name="saveCarImage" value="Upload car picture">
            </form>

            <form class="rideForm contact-form" action="profile.php" method="post">
                <div class="form-group">
                    <label class="inputLabel" for="maxSeat">Seats for passengers</label>
                    <select name="maxSeat" id="maxSeat" required>
                        <?php
                            for($i=1;$i<=6;$i++){
                                if($i == $driver['maxSeat']){
                                    echo "<option value='{$i}' selected>{$i}</option>";
                                }
                                else{
                                    echo "<option value='{$i}'>{$i}</option>";
                                }
                            }
                        ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="inputLabel" for="preferredPrice">Fee per passenger (RM)</label>
                    <input type="number" name="preferredPrice" id="preferredPrice" step="0.01" min="<?= $minFee ?>" max="<?= $maxFee ?>" placeholder="<?= $suggestedFee ?>" value="<?= $driver['preferredPrice'] ?>" oninput="checkFee()">
                    <p class="emptyNote" id="feeHint">Suggested RM <?= $suggestedFee ?>. You can choose between RM <?= $minFee ?> and RM <?= $maxFee ?>. Leave empty to use the suggested fee.</p>
                </div>
                <div class="formButtons">
                    <input class="addBtn" type="submit" name="saveCar" value="Save car details">
                    <input class="resetBtn" type="reset" value="Reset">
                </div>
            </form>
        </div>
        <?php endif; ?>

        <?php if ($hasTimetable): ?>
        <div class="contentContainer">
            <h2>Timetable</h2>
            <p class="emptyNote">Leave a day empty if you have no class that day.</p>
            <form class="contact-form" action="profile.php" method="post">
                <div class="form-group">
                    <label class="inputLabel" for="travelDuration">Travel time from your station to APU (minutes)</label>
                    <input type="number" name="travelDuration" id="travelDuration" min="0" max="180" placeholder="e.g. 30" value="<?= $userTravel ?>">
                </div>
                <?php
                    for($i=0;$i<5;$i++){
                        echo "<div class='form-group'>";
                        echo "<label class='inputLabel' for='start{$i}'>{$days[$i]}</label>";
                        echo "<div class='timeRow'>";
                        echo "<input type='time' name='start{$i}' id='start{$i}' value='{$startTimes[$i]}'>";
                        echo "<span>-</span>";
                        echo "<input type='time' name='end{$i}' id='end{$i}' value='{$endTimes[$i]}'>";
                        echo "</div>";
                        echo "</div>";
                    }
                ?>
                <div class="formButtons">
                    <input class="addBtn" type="submit" name="saveTimetable" value="Save timetable">
                    <input class="resetBtn" type="reset" value="Reset">
                </div>
            </form>
        </div>
        <?php endif; ?>
    </div>
</main>

<script>
    function checkFee(){
        var fee = document.getElementById('preferredPrice');
        var hint = document.getElementById('feeHint');
        if(fee.value == ''){
            hint.innerHTML = 'Leave empty to use the suggested fee of RM ' + fee.placeholder + '.';
        }
        else if(Number(fee.value) < Number(fee.min) || Number(fee.value) > Number(fee.max)){
            hint.innerHTML = 'Outside the allowed range (RM ' + fee.min + ' - RM ' + fee.max + ').';
        }
        else{
            hint.innerHTML = 'Within the allowed range.';
        }
    }

    function showPassword(){
        var fields = ['currentP', 'newP', 'confirmP'];
        var button = document.getElementById('showPBtn');
        for(var i = 0; i < fields.length; i++){
            var input = document.getElementById(fields[i]);
            if(input.type == 'password'){
                input.type = 'text';
            }
            else{
                input.type = 'password';
            }
        }
        if(button.innerHTML == 'Show password'){
            button.innerHTML = 'Hide password';
        }
        else{
            button.innerHTML = 'Show password';
        }
    }
</script>

<?php include '../includes/footer.php'; ?>