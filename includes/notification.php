<?php
    function addNotification($conn, $toUserID, $topic, $description){
        for($try=0;$try<5;$try++){
            $resultLast = mysqli_query($conn, "SELECT MAX(notificationID) AS lastID FROM notification");
            $last = mysqli_fetch_assoc($resultLast)['lastID'];
            if($last == null){
                $number = 1;
            }
            else{
                $number = (int)substr($last, 1) + 1;
            }
            $newID = 'N' . str_pad($number, 7, '0', STR_PAD_LEFT);

            $stmt = mysqli_prepare($conn, "INSERT IGNORE INTO notification (notificationID, topic, description, publishedDate, target, userID) VALUES (?, ?, ?, CURDATE(), NULL, ?)");
            mysqli_stmt_bind_param($stmt, "ssss", $newID, $topic, $description, $toUserID);
            mysqli_stmt_execute($stmt);
            if(mysqli_stmt_affected_rows($stmt) == 1){
                return true;
            }
        }
        return false;
    }
?>
