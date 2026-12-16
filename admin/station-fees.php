<?php
$requiredrole = 'Admin';
$pageTitle = 'Stations & Fees';
$activePage = 'stations';
require_once __DIR__ . '/../dbconn.php';
include "/../includes/header.php";
include "/../includes/footer.php";
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add_station') {
        $name = trim($_POST['station_name'] ?? '');
        $distance = isset($_POST['distance']) ? (float)$_POST['distance'] : -1;

        if ($name === '' || $distance < 0) {
            $message = 'Please enter a valid station name and distance.';
        } else {
            $idRes = $conn->query("SELECT `stationID` FROM `station`");
            $maxNum = 0;
            if ($idRes) {
                while ($r = $idRes->fetch_assoc()) {
                    $num = (int)substr($r['stationID'], 1);
                    if ($num > $maxNum) $maxNum = $num;
                }
            }
            $newId = 'S' . str_pad((string)($maxNum + 1), 3, '0', STR_PAD_LEFT);

            $stmt = $conn->prepare("INSERT INTO `station` (`stationID`, `stationName`, `distance`) VALUES (?, ?, ?)");
            $stmt->bind_param('ssd', $newId, $name, $distance);
            $stmt->execute();
            header("Location: station-fees.php?msg=" . urlencode("Station added"));
            exit;
        }
    }

    if ($action === 'edit_station') {
        $id = trim($_POST['station_id'] ?? '');
        $name = trim($_POST['station_name'] ?? '');
        $distance = isset($_POST['distance']) ? (float)$_POST['distance'] : 0;

        if ($id !== '' && $name !== '' && $distance >= 0) {
            $stmt = $conn->prepare("UPDATE `station` SET `stationName` = ?, `distance` = ? WHERE `stationID` = ?");
            $stmt->bind_param('sds', $name, $distance, $id);
            $stmt->execute();
            header("Location: station-fees.php?msg=" . urlencode("Station updated"));
            exit;
        }
    }

    if ($action === 'delete_station') {
        $id = trim($_POST['station_id'] ?? '');
        if ($id !== '') {
            $stmt = $conn->prepare("DELETE FROM `station` WHERE `stationID` = ?");
            $stmt->bind_param('s', $id);
            $stmt->execute();
            header("Location: station-fees.php?msg=" . urlencode("Station deleted"));
            exit;
        }
    }

    if ($action === 'save_fees') {
        $petrolPrice = (float)($_POST['petrol_price'] ?? 2.05);
        $fuelPer100Km = (float)($_POST['fuel_per_100km'] ?? 7.5);
        $co2PerKm = (float)($_POST['co2_per_km'] ?? 0.12);

        $stmt = $conn->prepare("UPDATE `setting` SET `petrolPricePerLitre` = ?, `fuelUseLPer100km` = ?, `co2KgPerKm` = ? LIMIT 1");
        $stmt->bind_param('ddd', $petrolPrice, $fuelPer100Km, $co2PerKm);
        $stmt->execute();
        header("Location: station-fees.php?msg=" . urlencode("Fee settings saved"));
        exit;
    }
}

if (isset($_GET['msg'])) {
    $message = $_GET['msg'];
}

// Load stations
$stations = [];
$stationRes = $conn->query("SELECT `stationID`, `stationName`, `distance` FROM `station` ORDER BY `stationID` ASC");
if ($stationRes) {
    while ($r = $stationRes->fetch_assoc()) {
        $stations[] = $r;
    }
}

// Load fee settings
$fees = [
    'settingID' => null,
    'petrolPricePerLitre' => 2.05,
    'fuelUseLPer100km' => 7.5,
    'co2KgPerKm' => 0.12,
];
$feeRes = $conn->query("SELECT `settingID`, `petrolPricePerLitre`, `fuelUseLPer100km`, `co2KgPerKm` FROM `setting` LIMIT 1");
if ($feeRes && ($fRow = $feeRes->fetch_assoc())) {
    $fees = $fRow;
}

$costPerKm = number_format(((float)$fees['petrolPricePerLitre'] * (float)$fees['fuelUseLPer100km']) / 100, 3);
$co2Saved10Km = number_format((float)$fees['co2KgPerKm'] * 10, 2);
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Stations & Fees</title>
  <link rel="stylesheet" href="CPU_Admin.css" />
</head>
<body>
  <?php // include __DIR__ . '/layout/header.php'; ?>

  <main id="main">
    <?php if ($message !== ''): ?>
      <div class="card" id="flash-msg"><?= htmlspecialchars($message) ?></div>
    <?php endif; ?>

    <h2>Stations & Fees</h2>

    <form method="POST" class="card">
      <input type="hidden" name="action" value="add_station">
      <input type="text" name="station_name" placeholder="Station name" required>
      <input type="number" name="distance" step="0.1" min="0" placeholder="Distance to APU (km)" required>
      <button type="submit" class="b">+ Add station</button>
    </form>

    <div class="grid">
      <?php foreach ($stations as $s): ?>
        <div class="card">
          <div class="sub" style="margin:0 0 2px;font-weight:700"><?= htmlspecialchars($s['stationID']) ?></div>
          <b style="font-size:17px;color:var(--hd)"><?= htmlspecialchars($s['stationName']) ?></b>
          <div class="sub" style="margin:2px 0 10px"><?= htmlspecialchars((string)$s['distance']) ?> km from APU</div>

          <form method="POST" style="margin-top:10px">
            <input type="hidden" name="action" value="edit_station">
            <input type="hidden" name="station_id" value="<?= htmlspecialchars($s['stationID']) ?>">
            <input type="text" name="station_name" value="<?= htmlspecialchars($s['stationName']) ?>" required>
            <input type="number" name="distance" step="0.1" min="0" value="<?= htmlspecialchars((string)$s['distance']) ?>" required>
            <button type="submit" class="b gh">Edit</button>
          </form>

          <form method="POST" style="margin-top:6px">
            <input type="hidden" name="action" value="delete_station">
            <input type="hidden" name="station_id" value="<?= htmlspecialchars($s['stationID']) ?>">
            <button type="submit" class="b dg">Delete</button>
          </form>
        </div>
      <?php endforeach; ?>
    </div>

    <h2 style="margin-top:10px">Fee settings</h2>
    <form method="POST" class="card">
      <input type="hidden" name="action" value="save_fees">
      <div class="grid">
        <div>
          <label>Petrol price per litre (RM)</label>
          <input id="f1" type="number" name="petrol_price" step="0.01" value="<?= htmlspecialchars((string)$fees['petrolPricePerLitre']) ?>">
        </div>
        <div>
          <label>Fuel use per 100 km (L)</label>
          <input id="f2" type="number" name="fuel_per_100km" step="0.1" value="<?= htmlspecialchars((string)$fees['fuelUseLPer100km']) ?>">
        </div>
        <div>
          <label>CO₂ per km (kg)</label>
          <input id="f3" type="number" name="co2_per_km" step="0.01" value="<?= htmlspecialchars((string)$fees['co2KgPerKm']) ?>">
        </div>
      </div>
      <p><button type="submit" class="b">Save fee settings</button></p>
      <p id="fee-preview" class="sub" style="margin:0">Fuel cost works out to RM <?= $costPerKm ?> per km, and a shared 10 km ride saves about <?= $co2Saved10Km ?> kg of CO₂.</p>
    </form>
  </main>

  <div id="modal" onclick="if (event.target == this) closeModal();"><div class="card" id="mc"></div></div>
  <div id="toast"></div>
  <script src="station-fees.js"></script>
</body>
</html>