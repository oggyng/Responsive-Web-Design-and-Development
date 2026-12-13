<?php
    // shared page (Passenger + Driver + Analytic)
    session_start();

    if(!isset($_SESSION['role'])){
        header('Location: ../login.php');
        exit;
    }

    if($_SESSION['role'] == 'Admin'){
        header('Location: ../admin/dashboard.php');
        exit;
    }

    include("../dbconn.php");

    // my notifications: sent to me, sent to everyone, or sent to my role
    $queryNoti = "SELECT notificationID, topic, description, publishedDate, target FROM notification
                    WHERE userID = '{$_SESSION['userID']}'
                    OR target = 'All'
                    OR target = '{$_SESSION['role']}'
                    ORDER BY publishedDate DESC, notificationID DESC;
                    ";
    $resultNoti = mysqli_query($conn, $queryNoti);

    $lastSeen = '';
    if(isset($_COOKIE['lastSeenNoti'])){
        $lastSeen = $_COOKIE['lastSeenNoti'];
    }

    $notifications = [];
    $newest = $lastSeen;
    while($row = mysqli_fetch_assoc($resultNoti)){
        $notifications[] = $row;
        if($row['notificationID'] > $newest){
            $newest = $row['notificationID'];
        }
    }

    setcookie('lastSeenNoti', $newest, time() + (86400 * 30), '/');

    $requiredRole = $_SESSION['role'];
    $pageTitle    = 'Notifications';
    $activePage   = '';
    $unreadCount  = 0;
    $extraCss     = ['style/driver.css'];

    include '../includes/head.php';
    include '../includes/header.php';
?>

<main class="role-main">
    <div class="pageContainer">
        <h1>Notifications</h1>
        <p class="pageDesc">Announcements from the admin and updates about your rides</p>

        <div class="contentContainer">
            <?php
                if(count($notifications)>0){
                    foreach($notifications as $row){

                        // new = I have not seen it before
                        if($row['notificationID'] > $lastSeen){
                            $newDot = "<span class='newDot' title='New'></span>";
                            $boxClass = 'boxContainer notiBox isNew';
                        }
                        else{
                            $newDot = "";
                            $boxClass = 'boxContainer notiBox';
                        }

                        if($row['target'] == null){
                            $type = "<span class='notiChip'>For you</span>";
                        }
                        else{
                            $type = "<span class='notiChip'>Announcement</span>";
                        }

                        $topic = htmlspecialchars($row['topic']);
                        $description = htmlspecialchars($row['description']);
                        $date = date_format(date_create($row['publishedDate']), 'd/m/Y');

                        echo
                        "<div class='{$boxClass}'>
                            <div class='boxToLeft'>
                                <h4>{$newDot}{$topic}</h4>
                                {$type}<br>
                                {$description}
                            </div>
                            <div class='boxToRight'>
                                {$date}
                            </div>
                        </div>";
                    }
                }
                else{
                    echo "No notifications";
                }
            ?>
        </div>
    </div>
</main>

<?php
    mysqli_close($conn);
    include '../includes/footer.php';
?>