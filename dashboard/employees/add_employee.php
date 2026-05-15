
<?php
session_start();
include '../db/conn.php';
include '../db/checker.php';

header('Content-Type: application/json'); // Return JSON

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $serial = $_POST['sno'];
    $name = $_POST['name'];
    $operation = $_POST['operation'];
    $email = $_POST['email'];
    $phone = $_POST['phone'];
    $date = $_POST['date_hired'];
    $secondary = $_POST['secondary_operation'];

    function generateUniqueFingerprintID($conn)
    {
        do {
            $fingerprint_id = rand(1, 127);
            $result = $conn->query("SELECT COUNT(*) FROM employees WHERE fingerprint_id = $fingerprint_id");
            $row = $result->fetch_row();
        } while ($row[0] > 0);

        return $fingerprint_id;
    }

    $result = $conn->query("SELECT COUNT(*) FROM employees");
    $row = $result->fetch_row();
    $currentCount = $row[0];

    if ($currentCount >= 127) {
        echo json_encode(['status' => 'error', 'message' => 'Sensor memory full.']);
        exit();
    }

    $fingerprint_id = generateUniqueFingerprintID($conn);

    $stmt = $conn->prepare("INSERT INTO employees (serialnumber, name, operation, email, phone, date_hired, secondary, fingerprint_id, add_fingerid) VALUES (?, ?, ?, ?, ?, ?, ?, ?, '1')");
    $stmt->bind_param("dssssssd", $serial, $name, $operation, $email, $phone, $date, $secondary, $fingerprint_id);

    if ($stmt->execute()) {
        echo json_encode(['status' => 'success', 'fingerprint_id' => $fingerprint_id]);
    } else {
        echo json_encode(['status' => 'error', 'message' => $stmt->error]);
    }

    $stmt->close();
}
$conn->close();
