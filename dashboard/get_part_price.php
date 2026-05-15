<?php
include 'db/conn.php';

if (isset($_GET['cmt']) && isset($_GET['part'])) {
    $cmt = $_GET['cmt'];
    $part = $_GET['part'];

    // Fetch the price of the part
    $price_query = "SELECT price FROM `$cmt` WHERE part_name = '$part'";
    $price_result = mysqli_query($conn, $price_query);
    $row = mysqli_fetch_assoc($price_result);

    echo json_encode(['price' => $row['price'] ?? 0]);
}
?>