<?php
    session_start();
    // test page
    $requiredRole = 'Driver';
    $pageTitle    = 'My rides';
    $activePage   = 'rides';
    $extraCss = ['style/driver.css'];

    include '../includes/head.php';
    include '../includes/header.php';
?>

<main class="role-main">
    <div class="pageContainer">      
        <h1>My Rides</h1>
        <div class="contentContainer">
            <form action="" method="post" class="rideForm">
                <h2>Add ride slot</h2>

                <div class="formGroup">
                    <label class="inputLabel" for="selectDay">Day</label>
                    <select name="selectDay" id="selectDay" required>
                        <option value="" disabled selected hidden>Select a day</option>
                        <script>
                            const today = new Date();
                            const nextMonday = today.getDate() + (8-today.getDay());
                            const days = ['Mon','Tue','Wed','Thu','Fri'];
                            for(let i=0;i<5;i++){
                                today.setDate(nextMonday+i);
                                document.write(`<option value='d${i}'>${today.toISOString().split('T')[0]} ${days[i]}</option>`);
                            }
                        </script>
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
                            <option value=".00">00</option>
                            <option value=".15">15</option>
                            <option value=".30">30</option>
                            <option value=".45">45</option>
                        </select>
                    </div>
                </div>

                <div class="formGroup">
                    <label class="inputLabel" for="selectDirection">Direction</label>
                    <select name="selectDirection" id="selectDirection" required>
                        <option value="" disabled selected hidden>To APU / From APU</option>
                        <option value="to">To APU</option>
                        <option value="from">From APU</option>
                    </select>
                </div>

                <div class="formButtons">
                    <input type="submit" value="Add ride slot" class="addBtn">
                    <input type="reset" value="Reset" class="resetBtn">
                </div>
            </form>
        </div>

        <div class="contentContainer">
            <h2>Rides</h2>
            <div class="boxContainer">
                <?php
                    include('../dbconn.php');

                    $nextMonday = date_create('next monday');
                    if(date('w')==0){
                        date_modify($nextMonday, '+7 days');
                    }
                    $friday = clone $nextMonday;
                    date_modify($friday, '+5 days');
                    $mon = date_format($nextMonday, 'Y-m-d');
                    $fri = date_format($friday, 'Y-m-d');
                    
                    $query = "
                    SELECT * FROM ride r, station s WHERE r.stationID=s.stationID AND r.driverID='{$_SESSION['userID']}' AND r.departureDate BETWEEN '{$mon}' AND '{$fri}';
                    ";

                    $result = mysqli_query($conn, $query);

                    if(mysqli_num_rows($result)>0){
                        while($row = mysqli_fetch_assoc($result)){
                            echo "
                            <div>
                                {$row['departureDate']} {$row['arrivalLeavingTime']}<br>
                            ";

                            if($row['direction']== 'To'){
                                echo "<i class='fa fa-train' title='{$row['stationName']}'></i> <i class='fas fa-arrow-right'></i> <i class='fas fa-building'></i>";
                            }
                            else if($row['direction']== 'From'){
                                echo  " <i class='fas fa-building'></i> <i class='fas fa-arrow-right'></i> <i class='fa fa-train' title='{$row['stationName']}'></i>";
                            }                            
                            echo "</div>";
                        }
                    }
                ?>
            </div>
        </div>
    </div>
</main>
<?php include '../includes/footer.php'; ?>