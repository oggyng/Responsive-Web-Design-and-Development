<?php
    $sharedRoles  = ['Passenger', 'Driver', 'Admin', 'Analytic'];
    $pageTitle    = 'Profile';
    $activePage   = '';
    $extraCss     = ['style/driver.css'];

    include '../includes/head.php';
    include '../includes/header.php';

    $userQuery = "SELECT * FROM user, station
                    WHERE user.stationID = station.staionID
                    AND userID = '{$_SESSION['userID']}';
    ";

    $result = mysqli_query($conn, $userQuery);

    if(mysqli_num_rows($result)>0){
        while($row = mysqli_fetch_assoc($result)){
            $userEmail = $row['email'];
            $userPhoneNum = $row['phoneNumber'];
            $userStation = $row['stationID'];
            $userCurrentPassword = $row['password'];
        }
    }

?>

<main class="role-main">
    <div class="pageContainer">
        <h1>Profile</h1>
        <div class="contentContainer">
            <?php if ($_SESSION['profile_pic']!=''): ?>
                <img src="<?= "../assets/userPfp/".$_SESSION['profile_pic'] ?>" alt="Your profile picture" style="border-radius: 50%; width: 100px; height: 100px;">
            <?php else: ?>
                <span class='rankPicture rankInitial' style="border-radius: 50%; width: 100px; height: 100px;"><?= strtoupper(substr($_SESSION['name'], 0, 1)) ?></span>
            <?php endif; ?>
            <h3><?= $_SESSION['name'] ?></h3>
            <p><?= $_SESSION['userID'] ?></p>
            <p><?= $_SESSION['role'] ?></p>

            <form action="#" method="post">
                <input type="file" name="selectFile">
                <input type="">
            </form>
        </div>

        <div class="contentContainer">
            <h2>Personal details</h2>
            <form action="#" method="post">
                <label class="inputLabel" for="name">Full Name</label>
                <input type="text" name="name" id="name" required>
                <br>
                <label class="inputLabel" for="email">Email</label>
                <input type="email" name="email" id="email" required>
                <br>
                <label class="inputLabel" for="phoneNum">Phone Number</label>
                <input type="tel" name="phoneNum" id="phoneNum" required>
                <br>
                <label class="inputLabel" for="station">Station</label>
                <select name="station" id="station">
                    <?php

                    ?>
                </select>
                <br>
                <input type="submit" name="save" value="Save changes">
            </form>
        </div>

        <div class="contentContainer">
            <h2>Chaneg password</h2>
            <form action="#" method="post">
                <label for="currentP">Current Password</label>
                <input type="password" name="currentP" id="currentP" required>
                <br>
                <label for="newP">New Password</label>
                <input type="password" name="newP" id="newP" required>
                <br>
                <label for="confirmP">Confirm Password</label>
                <input type="password" name="confirmP" id="confirmP" required>
                <br>
                <input type="submit" name="updateP" value="Update Password">
            </form>
        </div>

        <div class="contentContainer">
            <h2>Timetable</h2>
            <form action="#" method="post">
                <?php 
                    for($i=0;$i<5;$i++){

                    }
                ?>
            </form>
        </div>
    </div>
</main>

<?php include '../includes/footer.php'; ?>