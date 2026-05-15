<?php
include '../db/conn.php';

$fingerprint_id = $_GET['fingerprint_id'];

$query = "SELECT fingerprint_select, add_fingerid FROM employees WHERE fingerprint_id = ?";
$stmt = $conn->prepare($query);
$stmt->bind_param("i", $fingerprint_id);
$stmt->execute();
$stmt->bind_result($fingerprint_select, $add_fingerid);
$stmt->fetch();
$stmt->close();

if ($fingerprint_select == 1 && $add_fingerid == 0) {
    echo "success";
} else {
    echo "pending";
}
?>
