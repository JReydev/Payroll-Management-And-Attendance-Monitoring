<?php
include 'db/conn.php';
include 'db/system_utils.php';

if (isset($_GET['cmt']) && isset($_GET['operation'])) {
    $cmt = trim($_GET['cmt']);
    $operation = trim($_GET['operation']);

    $normalized = fetchPartGroupsByCmtAndOperation($conn, $cmt, $operation);
    $parts = $normalized['parts'];
    $bundles = [];

    if (!empty($parts)) {
        $jobOrder = getJobOrderByCmt($conn, $cmt);
        $bundleCount = (int) ($jobOrder['bundle'] ?? 0);
        for ($i = 1; $i <= $bundleCount; $i++) {
            $bundles[] = (string) $i;
        }
    } else {
        $legacy = fetchLegacyPartGroupsByCmtAndOperation($conn, $cmt, $operation);
        $parts = $legacy['parts'];
        $bundles = [];
        if (!empty($parts)) {
            $jobOrder = getJobOrderByCmt($conn, $cmt);
            $bundleCount = (int) ($jobOrder['bundle'] ?? 0);
            for ($i = 1; $i <= $bundleCount; $i++) {
                $bundles[] = (string) $i;
            }
        }
    }

    echo json_encode([
        'parts' => $parts,
        'bundles' => $bundles
    ]);
}
?>
