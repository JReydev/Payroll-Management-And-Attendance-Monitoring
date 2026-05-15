<?php
include '../db/conn.php';
include '../db/system_utils.php';

if (isset($_GET['cmt'])) {
    $cmt = trim($_GET['cmt']);
    $total_price = 0.0;

    $stmt = $conn->prepare('
        SELECT COALESCE(SUM(p.price), 0) AS total_price
        FROM job_orders j
        INNER JOIN job_order_parts p ON p.job_order_id = j.id
        WHERE j.cmt = ?
    ');
    $stmt->bind_param('s', $cmt);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($row = $result ? $result->fetch_assoc() : null) {
        $total_price = (float) ($row['total_price'] ?? 0);
    } else {
        $total_price = calculateLegacyJobOrderPrice($conn, $cmt);
    }

    $update_query = $conn->prepare("UPDATE job_orders SET price = ? WHERE cmt = ?");
    $update_query->bind_param("ds", $total_price, $cmt);
    $update_query->execute();

    echo json_encode(['total_price' => $total_price]);
    exit;
}

// Return an error if the CMT is invalid or query fails
echo json_encode(['error' => 'Invalid request or no prices found']);
exit;
?>
