<?php
include '../db/conn.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fingerprint_id = $_POST['fingerprint_id'];

    $query = "UPDATE employees SET add_fingerid = 2 WHERE fingerprint_id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $fingerprint_id);

    if ($stmt->execute()) {
        echo json_encode(["status" => "success"]);
    } else {
        echo json_encode(["status" => "error", "message" => $stmt->error]);
    }

    $stmt->close();
}
$conn->close();