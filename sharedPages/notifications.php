<?php
    // shared page (Passenger + Driver + Analytic)
    session_start();

    // not logged in -> back to login
    if(empty($_SESSION['role'])){
        header('Location: ../login.php');
        exit;
    }

    // admin posts the notifications, so admin goes back to the admin dashboard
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

    // last notification I have seen (saved in a cookie)
    // IDs are N0000001, N0000002 ... so a bigger ID = newer
    $lastSeen = $_COOKIE['lastSeenNoti'] ?? '';

    $notifications = [];
    $newest = $lastSeen;
    while($row = mysqli_fetch_assoc($resultNoti)){
        $notifications[] = $row;
        if($row['notificationID'] > $newest){
            $newest = $row['notificationID'];
        }
    }

    // remember the newest one for next time (30 days), must be before any HTML
    setcookie('lastSeenNoti', $newest, time() + (86400 * 30), '/');

    $requiredRole = $_SESSION['role'];  // use the user's own role so auth.php lets them in
    $pageTitle    = 'Notifications';
    $activePage   = '';                 // not one of the tabs
    $unreadCount  = 0;                  // I am reading them now, so no badge on this page

    include '../includes/head.php';
    include '../includes/header.php';
?>

<main>
    <div class="pageContainer">
        <h1>Notifications</h1>
        <p>Announcements from the admin and updates about your rides</p>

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

                        // target is empty when it was sent only to me
                        if($row['target'] == null){
                            $type = "<span class='notiChip'>For you</span>";
                        }
                        else{
                            $type = "<span class='notiChip'>Announcement</span>";
                        }

                        $topic = htmlspecialchars($row['topic']);
                        $description = htmlspecialchars($row['description']);
                        $date = date('d/m/Y', strtotime($row['publishedDate']));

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