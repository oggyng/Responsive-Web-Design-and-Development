<?php
$BASE = getenv('CPU_BASE') ? getenv('CPU_BASE') : 'http://localhost/Responsive-Web-Design-and-Development/';
$DB_SOCKET = getenv('CPU_SOCKET') ? getenv('CPU_SOCKET') : null;

$db = mysqli_connect('localhost', 'root', '', 'cpu_carpool', 3306, $DB_SOCKET);
mysqli_report(MYSQLI_REPORT_OFF);
date_default_timezone_set('Asia/Kuala_Lumpur');

$passed = 0; $failed = 0; $skipped = 0;
$isSunday = date('w') == 0;

function check($name, $ok, $detail = '') {
    global $passed, $failed;
    if ($ok) { $passed++; echo "  PASS  $name\n"; }
    else     { $failed++; echo "  FAIL  $name" . ($detail !== '' ? "  ->  $detail" : '') . "\n"; }
}
function skip($name, $why) { global $skipped; $skipped++; echo "  SKIP  $name ($why)\n"; }
function one($sql) { global $db; $r = mysqli_query($db, $sql); return $r ? mysqli_fetch_row($r)[0] : null; }
function run($sql) { global $db; return mysqli_query($db, $sql); }

function http($path, $jar, $post = null) {
    global $BASE;
    $ch = curl_init($BASE . $path);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar,
                            CURLOPT_HEADER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 20]);
    if ($post !== null) { curl_setopt($ch, CURLOPT_POST, true); curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post)); }
    $raw = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $hsize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);
    $headers = substr($raw, 0, $hsize);
    $location = preg_match('/^Location:\s*(.+)$/mi', $headers, $m) ? trim($m[1]) : '';
    return ['code' => $code, 'body' => substr($raw, $hsize), 'location' => $location];
}
function parallelPost($path, $jars, $posts) {
    global $BASE;
    $mh = curl_multi_init(); $handles = [];
    foreach ($jars as $i => $jar) {
        $ch = curl_init($BASE . $path);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $jar, CURLOPT_POST => true,
                                CURLOPT_POSTFIELDS => http_build_query($posts[$i]), CURLOPT_TIMEOUT => 20]);
        curl_multi_add_handle($mh, $ch); $handles[] = $ch;
    }
    do { curl_multi_exec($mh, $running); curl_multi_select($mh); } while ($running > 0);
    foreach ($handles as $ch) { curl_multi_remove_handle($mh, $ch); curl_close($ch); }
    curl_multi_close($mh);
}
function parallelGet($path, $jars) {
    global $BASE;
    $mh = curl_multi_init(); $handles = [];
    foreach ($jars as $jar) {
        $ch = curl_init($BASE . $path);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $jar, CURLOPT_TIMEOUT => 20]);
        curl_multi_add_handle($mh, $ch); $handles[] = $ch;
    }
    do { curl_multi_exec($mh, $running); curl_multi_select($mh); } while ($running > 0);
    foreach ($handles as $ch) { curl_multi_remove_handle($mh, $ch); curl_close($ch); }
    curl_multi_close($mh);
}
function login($userID) {
    $jar = tempnam(sys_get_temp_dir(), 'cpu');
    http('login_process.php', $jar, ['userID' => $userID, 'password' => 'test1234']);
    return $jar;
}
function noPhpErrors($body) {
    return strpos($body, '<b>Warning</b>') === false && strpos($body, '<b>Fatal error</b>') === false
        && strpos($body, 'Uncaught') === false && strpos($body, '<b>Notice</b>') === false
        && strpos($body, '<b>Deprecated</b>') === false;
}

/* ---------- fixtures ---------- */
$mon  = date_create('monday this week');
$nextMon = clone $mon; date_modify($nextMon, '+7 days');
$d = function ($offset) use ($nextMon) { $x = clone $nextMon; date_modify($x, "+$offset days"); return date_format($x, 'Y-m-d'); };
$lastWeek = date_format(date_modify(clone $mon, '-5 days'), 'Y-m-d');

$notiStart = one("SELECT COALESCE(MAX(notificationID),'N0000000') FROM notification");
$crStart   = one("SELECT COALESCE(MAX(challengerID),'CR00000000') FROM challenger");
$cbStart   = one("SELECT COALESCE(MAX(collectedID),'CB00000000') FROM user_badge");

function cleanup() {
    global $notiStart, $crStart, $cbStart;
    run("DELETE FROM booking WHERE bookingID BETWEEN 'BK0000980' AND 'BK0000999'");
    run("DELETE FROM ride WHERE rideID BETWEEN 'RD0000980' AND 'RD0000999'");
    run("DELETE FROM loyal WHERE loyalID BETWEEN 'L0000090' AND 'L0000099'");
    run("DELETE FROM notification WHERE notificationID > '$notiStart'");
    run("DELETE FROM challenger WHERE challengerID > '$crStart'");
    run("DELETE FROM user_badge WHERE collectedID > '$cbStart'");
    run("DELETE FROM ride WHERE driverID = 'TP000020' AND arrivalLeavingTime = '18:45:00' AND rideID NOT IN (SELECT rideID FROM booking)");
}
cleanup();

run("INSERT INTO ride VALUES
  ('RD0000991','TP000020','{$d(0)}','07:00:00','From','S003'),
  ('RD0000992','TP000020','{$d(1)}','07:00:00','From','S003'),
  ('RD0000993','TP000021','{$d(0)}','07:00:00','To','S004'),
  ('RD0000994','TP000020','$lastWeek','07:00:00','From','S003'),
  ('RD0000995','TP000020','{$d(2)}','07:00:00','From','S003'),
  ('RD0000996','TP000022','$lastWeek','07:30:00','To','S006')");
run("INSERT INTO booking VALUES
  ('BK0000991','RD0000991','TP000002','Pending'),
  ('BK0000992','RD0000991','TP000004','Pending'),
  ('BK0000993','RD0000992','TP000001','Confirmed'),
  ('BK0000994','RD0000992','TP000003','Confirmed'),
  ('BK0000995','RD0000992','TP000005','Confirmed'),
  ('BK0000996','RD0000992','TP000006','Confirmed'),
  ('BK0000997','RD0000992','TP000009','Pending'),
  ('BK0000998','RD0000993','TP000002','Pending'),
  ('BK0000999','RD0000994','TP000004','Pending'),
  ('BK0000985','RD0000995','TP000001','Confirmed'),
  ('BK0000986','RD0000995','TP000003','Confirmed'),
  ('BK0000987','RD0000995','TP000005','Confirmed'),
  ('BK0000988','RD0000995','TP000006','Pending'),
  ('BK0000989','RD0000995','TP000009','Pending'),
  ('BK0000990','RD0000991','TP000007','Pending'),
  ('BK0000984','RD0000996','TP000008','Confirmed')");
$oldPic = one("SELECT COALESCE(profilePicturePath,'') FROM user WHERE userID='TP000007'");
run("UPDATE user SET profilePicturePath='defaultUser.png' WHERE userID='TP000007'");
run("INSERT INTO loyal VALUES
  ('L0000091','TP000020','TP000002','Tuesday','07:00:00','From','Pending'),
  ('L0000092','TP000020','TP000004','Thursday','07:00:00','From','Ongoing'),
  ('L0000093','TP000020','TP000007','Friday','07:00:00','From','Pending')");

$driver = login('TP000020');

echo "\n== Access control ==\n";
foreach (['driver/dashboard.php', 'driver/my-rides.php', 'driver/requests.php', 'driver/challenges.php'] as $page) {
    $guest = tempnam(sys_get_temp_dir(), 'cpu');
    $r = http($page, $guest);
    check("guest is redirected from $page", $r['code'] == 302 && strpos($r['location'], 'login') !== false, "code {$r['code']}");
}
$passenger = login('TP000001');
$r = http('driver/my-rides.php', $passenger);
check('passenger cannot open driver/my-rides.php', $r['code'] == 302, "code {$r['code']}");
$guest = tempnam(sys_get_temp_dir(), 'cpu');
$before = one("SELECT COUNT(*) FROM booking WHERE status='Pending' AND bookingID='BK0000991'");
http('driver/requests.php', $guest, ['bookingID' => 'BK0000991', 'choice' => 'Decline']);
check('guest POST to requests.php changes nothing', one("SELECT status FROM booking WHERE bookingID='BK0000991'") == 'Pending');

$pendingDriver = login('TP000023');
$countBefore = one("SELECT COUNT(*) FROM ride WHERE driverID='TP000023'");
http('driver/my-rides.php', $pendingDriver, ['addRide' => '1', 'selectDay' => $d(4), 'selectTimeHr' => '18', 'selectTimeMin' => '45', 'selectDirection' => 'From']);
check('unverified (Pending) driver cannot add a ride', one("SELECT COUNT(*) FROM ride WHERE driverID='TP000023'") == $countBefore);
$rejectedDriver = login('TP000024');
$countBefore = one("SELECT COUNT(*) FROM ride WHERE driverID='TP000024'");
http('driver/my-rides.php', $rejectedDriver, ['addRide' => '1', 'selectDay' => $d(4), 'selectTimeHr' => '18', 'selectTimeMin' => '45', 'selectDirection' => 'From']);
check('rejected driver cannot add a ride', one("SELECT COUNT(*) FROM ride WHERE driverID='TP000024'") == $countBefore);

echo "\n== Pages load without PHP errors (happy path + odd query strings) ==\n";
$urls = ['driver/dashboard.php', 'driver/my-rides.php', 'driver/my-rides.php?week=next', 'driver/my-rides.php?week=next&day=4',
         'driver/my-rides.php?day=9', 'driver/my-rides.php?day=-1', 'driver/my-rides.php?day[]=1', 'driver/my-rides.php?week[]=x',
         'driver/my-rides.php?day=abc', 'driver/requests.php', 'driver/challenges.php',
         'sharedPages/leaderboard.php', 'sharedPages/leaderboard.php?role[]=x', 'sharedPages/notifications.php', 'sharedPages/profile.php'];
foreach ($urls as $u) {
    $r = http($u, $driver);
    check("GET $u", $r['code'] == 200 && noPhpErrors($r['body']), "code {$r['code']}");
}

echo "\n== My Rides: add ride slot ==\n";
$fri = $d(4);
$exists = one("SELECT COUNT(*) FROM ride WHERE driverID='TP000020' AND departureDate='$fri' AND direction='From'");
if ($isSunday) {
    http('driver/my-rides.php', $driver, ['addRide' => '1', 'selectDay' => $fri, 'selectTimeHr' => '18', 'selectTimeMin' => '45', 'selectDirection' => 'From']);
    check('adding is closed on Sunday', one("SELECT COUNT(*) FROM ride WHERE driverID='TP000020' AND arrivalLeavingTime='18:45:00'") == 0);
} elseif ($exists > 0) {
    skip('add valid ride', 'Daniel already has a From ride next Friday');
} else {
    $r = http('driver/my-rides.php', $driver, ['addRide' => '1', 'selectDay' => $fri, 'selectTimeHr' => '18', 'selectTimeMin' => '45', 'selectDirection' => 'From']);
    check('valid ride is saved', one("SELECT COUNT(*) FROM ride WHERE driverID='TP000020' AND departureDate='$fri' AND arrivalLeavingTime='18:45:00' AND direction='From' AND stationID='S003'") == 1);
    check('redirects to that day tab', strpos($r['location'], 'week=next&day=4') !== false, $r['location']);
    http('driver/my-rides.php', $driver, ['addRide' => '1', 'selectDay' => $fri, 'selectTimeHr' => '17', 'selectTimeMin' => '00', 'selectDirection' => 'From']);
    check('same day + same direction is blocked', one("SELECT COUNT(*) FROM ride WHERE driverID='TP000020' AND departureDate='$fri' AND direction='From'") == 1);
}

$bad = [
    'empty POST'             => ['addRide' => '1'],
    'hour 06'                => ['selectTimeHr' => '06'],
    'hour 19'                => ['selectTimeHr' => '19'],
    'minute 10'              => ['selectTimeMin' => '10'],
    'hour 7.5'               => ['selectTimeHr' => '7.5'],
    'hour abc'               => ['selectTimeHr' => 'abc'],
    'hour as array'          => ['selectTimeHr' => ['08']],
    'direction lowercase'    => ['selectDirection' => 'to'],
    'direction SQL text'     => ['selectDirection' => "To' OR '1'='1"],
    'day from last week'     => ['selectDay' => $lastWeek],
    'day not a date'         => ['selectDay' => 'hello'],
    'day is a Saturday'      => ['selectDay' => $d(5)],
];
$countBefore = one("SELECT COUNT(*) FROM ride");
foreach ($bad as $label => $override) {
    $post = array_merge(['addRide' => '1', 'selectDay' => $d(3), 'selectTimeHr' => '18', 'selectTimeMin' => '30', 'selectDirection' => 'From'], $override);
    if ($label == 'empty POST') { $post = ['addRide' => '1']; }
    $r = http('driver/my-rides.php', $driver, $post);
    check("rejects $label (no crash, nothing saved)", $r['code'] == 302 && one("SELECT COUNT(*) FROM ride") == $countBefore, "code {$r['code']}");
}

echo "\n== Requests: bookings ==\n";
if ($isSunday) {
    http('driver/requests.php', $driver, ['bookingID' => 'BK0000991', 'choice' => 'Accept']);
    check('requests are locked on Sunday', one("SELECT status FROM booking WHERE bookingID='BK0000991'") == 'Pending');
} else {
    $n = one("SELECT COUNT(*) FROM notification");
    http('driver/requests.php', $driver, ['bookingID' => 'BK0000991', 'choice' => 'Accept']);
    check('accept -> Confirmed', one("SELECT status FROM booking WHERE bookingID='BK0000991'") == 'Confirmed');
    check('accept notifies the passenger', one("SELECT COUNT(*) FROM notification WHERE userID='TP000002'") > 0 && one("SELECT COUNT(*) FROM notification") == $n + 1);

    http('driver/requests.php', $driver, ['bookingID' => 'BK0000992', 'choice' => 'Decline']);
    check('decline -> Rejected', one("SELECT status FROM booking WHERE bookingID='BK0000992'") == 'Rejected');

    http('driver/requests.php', $driver, ['bookingID' => 'BK0000997', 'choice' => 'Accept']);
    check('accept on a full ride -> Rejected, seats stay 4/4', one("SELECT status FROM booking WHERE bookingID='BK0000997'") == 'Rejected'
          && one("SELECT COUNT(*) FROM booking WHERE rideID='RD0000992' AND status='Confirmed'") == 4);

    http('driver/requests.php', $driver, ['bookingID' => 'BK0000998', 'choice' => 'Accept']);
    check("cannot accept another driver's booking", one("SELECT status FROM booking WHERE bookingID='BK0000998'") == 'Pending');

    http('driver/requests.php', $driver, ['bookingID' => 'BK0000999', 'choice' => 'Accept']);
    check('cannot accept a booking on a past ride', one("SELECT status FROM booking WHERE bookingID='BK0000999'") == 'Pending');

    http('driver/requests.php', $driver, ['bookingID' => "BK0000990' OR '1'='1", 'choice' => 'Decline']);
    check('SQL injection in bookingID changes nothing', one("SELECT COUNT(*) FROM booking WHERE bookingID BETWEEN 'BK0000980' AND 'BK0000999' AND status='Pending'") >= 4);

    http('driver/requests.php', $driver, ['bookingID' => 'BK0000990', 'choice' => 'accept']);
    check('unknown choice value (lowercase "accept") is ignored, not treated as Decline', one("SELECT status FROM booking WHERE bookingID='BK0000990'") == 'Pending');

    $r = http('driver/requests.php', $driver, ['bookingID' => ['x'], 'choice' => 'Accept']);
    check('bookingID as array does not crash', $r['code'] == 302, "code {$r['code']}");

    $r = http('driver/requests.php', $driver, []);
    check('empty POST does not crash', $r['code'] == 302, "code {$r['code']}");

    echo "\n== Requests: loyal rides ==\n";
    http('driver/requests.php', $driver, ['loyalID' => 'L0000091', 'loyalChoice' => 'Approve']);
    check('approve loyal -> Ongoing', one("SELECT status FROM loyal WHERE loyalID='L0000091'") == 'Ongoing');
    http('driver/requests.php', $driver, ['loyalID' => 'L0000093', 'loyalChoice' => 'approve']);
    check('unknown loyalChoice value is ignored', one("SELECT status FROM loyal WHERE loyalID='L0000093'") == 'Pending');
    http('driver/requests.php', $driver, ['loyalID' => 'L0000093', 'loyalChoice' => 'Decline']);
    check('decline loyal -> Cancelled', one("SELECT status FROM loyal WHERE loyalID='L0000093'") == 'Cancelled');
}
http('driver/requests.php', $driver, ['loyalID' => 'L0000092', 'endLoyal' => 'End']);
check('end an ongoing loyal ride (any day) -> Cancelled', one("SELECT status FROM loyal WHERE loyalID='L0000092'") == 'Cancelled');
http('driver/requests.php', $driver, ['loyalID' => 'L0000092', 'endLoyal' => 'End']);
check('ending it twice is harmless', one("SELECT status FROM loyal WHERE loyalID='L0000092'") == 'Cancelled');

echo "\n== Challenges ==\n";
$running = one("SELECT challengeID FROM challenge WHERE NOW() BETWEEN startDate AND endDate ORDER BY endDate LIMIT 1");
$upcoming = one("SELECT challengeID FROM challenge WHERE startDate > NOW() ORDER BY startDate LIMIT 1");
if ($upcoming) {
    http('driver/challenges.php', $driver, ['join' => '1', 'challengeID' => $upcoming]);
    check('cannot join a challenge that has not started', one("SELECT COUNT(*) FROM challenger WHERE challengeID='$upcoming' AND userID='TP000020'") == 0);
}
if ($running) {
    run("DELETE FROM challenger WHERE challengeID='$running' AND userID='TP000021'");
    $siti1 = login('TP000021'); $siti2 = login('TP000021');
    parallelPost('driver/challenges.php', [$siti1, $siti2], [['join' => '1', 'challengeID' => $running], ['join' => '1', 'challengeID' => $running]]);
    check('double-click / two tabs joining at once -> only one row', one("SELECT COUNT(*) FROM challenger WHERE challengeID='$running' AND userID='TP000021'") == 1,
          one("SELECT COUNT(*) FROM challenger WHERE challengeID='$running' AND userID='TP000021'") . ' rows');
    http('driver/challenges.php', $siti1, ['join' => '1', 'challengeID' => $running]);
    check('joining again is ignored', one("SELECT COUNT(*) FROM challenger WHERE challengeID='$running' AND userID='TP000021'") == 1);

    $start = one("SELECT startDate FROM challenge WHERE challengeID='$running'");
    $end = one("SELECT endDate FROM challenge WHERE challengeID='$running'");
    $participantsOnly = one("SELECT ROUND(COALESCE(SUM(s.distance*st.co2KgPerKm),0),2) FROM booking b JOIN ride r ON r.rideID=b.rideID
        JOIN station s ON s.stationID=r.stationID JOIN setting st ON st.settingID='SET01'
        WHERE b.status='Confirmed' AND TIMESTAMP(r.departureDate,r.arrivalLeavingTime) BETWEEN '$start' AND '$end'
        AND TIMESTAMP(r.departureDate,r.arrivalLeavingTime) <= NOW()
        AND (r.driverID IN (SELECT userID FROM challenger WHERE challengeID='$running') OR b.passengerID IN (SELECT userID FROM challenger WHERE challengeID='$running'))");
    $r = http('driver/challenges.php', $driver);
    check("Challenges page total counts participants only ($participantsOnly kg)", strpos($r['body'], "<b>$participantsOnly / ") !== false);
    $r = http('driver/dashboard.php', $driver);
    check("Dashboard total matches the Challenges page ($participantsOnly kg)", strpos($r['body'], "<b>$participantsOnly / ") !== false);
}
run("DELETE FROM user_badge WHERE userID='TP000020' AND badgeID='B001'");
$d1 = login('TP000020'); $d2 = login('TP000020');
parallelGet('driver/challenges.php', [$d1, $d2]);
check('opening Challenges in two tabs at once does not give a badge twice', one("SELECT COUNT(*) FROM user_badge WHERE userID='TP000020' AND badgeID='B001'") == 1,
      one("SELECT COUNT(*) FROM user_badge WHERE userID='TP000020' AND badgeID='B001'") . ' rows');

echo "\n== Concurrency: last seat ==\n";
if ($isSunday) {
    skip('two drivers tabs accepting the last seat', 'requests closed on Sunday');
} else {
    $a = login('TP000020'); $b = login('TP000020');
    parallelPost('driver/requests.php', [$a, $b], [['bookingID' => 'BK0000988', 'choice' => 'Accept'], ['bookingID' => 'BK0000989', 'choice' => 'Accept']]);
    $confirmed = one("SELECT COUNT(*) FROM booking WHERE rideID='RD0000995' AND status='Confirmed'");
    check('accepting the last seat from two tabs never overbooks', $confirmed <= 4, "$confirmed / 4 confirmed");
}

echo "\n== Dashboard ==\n";
$r = http('driver/dashboard.php', $driver);
check('dashboard shows the challenge card', strpos($r['body'], 'challengeBox') !== false || strpos($r['body'], 'No challenge running') !== false);
$pd = http('driver/dashboard.php', $pendingDriver);
check('pending driver sees a verification notice', stripos($pd['body'], 'verification') !== false);
$r = http('driver/requests.php', $driver);
check('request pictures use assets/userPfp/', strpos($r['body'], "src='../assets/userPfp/defaultUser.png'") !== false);
run("UPDATE user SET profilePicturePath=" . ($oldPic === '' ? 'NULL' : "'$oldPic'") . " WHERE userID='TP000007'");

cleanup();
echo "\n$passed passed, $failed failed, $skipped skipped\n";
exit($failed > 0 ? 1 : 0);
