<?php
include 'db/conn.php';
include 'db/checker.php';
include 'db/system_utils.php';

if (($role ?? 'guest') !== 'admin') {
    http_response_code(403);
    die('Access denied.');
}

$userId = $_SESSION['user_id'] ?? null;
$username = '';
if ($userId) {
    $stmt = $conn->prepare('SELECT username FROM account WHERE account_id = ?');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result ? $result->fetch_assoc() : null;
    $username = $user['username'] ?? '';
    $stmt->close();
}

$alerts = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['auto_fix'])) {
    $requiredTables = ['job_orders', 'job_order_parts', 'job_order_part_bundles', 'report', 'production_tracking', 'employees'];
    $missing = [];
    foreach ($requiredTables as $tbl) {
        if (!tableExists($conn, $tbl)) {
            $missing[] = $tbl;
        }
    }

    if (!empty($missing)) {
        $alerts[] = [
            'type' => 'error',
            'text' => 'Auto-fix cannot run. Missing tables: ' . implode(', ', $missing),
        ];
    } else {
        $stats = [
            'job_orders_scanned' => 0,
            'parts_upserted' => 0,
            'bundles_upserted' => 0,
            'production_inserted' => 0,
            'reports_unmatched' => 0,
        ];

        $conn->begin_transaction();
        try {
            $jobOrders = [];
            $jobOrderMap = [];
            $resJob = $conn->query('SELECT id, cmt FROM job_orders ORDER BY id ASC');
            if ($resJob) {
                while ($job = $resJob->fetch_assoc()) {
                    $jobId = (int) $job['id'];
                    $cmt = (string) $job['cmt'];
                    $normalized = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $cmt));
                    $jobOrders[] = ['id' => $jobId, 'cmt' => $cmt];
                    $jobOrderMap[$normalized] = $jobId;
                }
            }

            $stats['job_orders_scanned'] = count($jobOrders);

            foreach ($jobOrders as $job) {
                $jobId = (int) $job['id'];
                $legacyTable = preg_replace('/[^A-Za-z0-9_]/', '_', (string) $job['cmt']);
                if (!tableExists($conn, $legacyTable)) {
                    continue;
                }

                $bundleColumns = [];
                $columnsRes = $conn->query("SHOW COLUMNS FROM `{$legacyTable}` LIKE 'bdl%'");
                if ($columnsRes) {
                    while ($col = $columnsRes->fetch_assoc()) {
                        $bundleColumns[] = $col['Field'];
                    }
                }

                $selectCols = '`operation`, `part_name`, `price`';
                if (!empty($bundleColumns)) {
                    $escapedBundleCols = array_map(static function ($col) {
                        return '`' . $col . '`';
                    }, $bundleColumns);
                    $selectCols .= ', ' . implode(', ', $escapedBundleCols);
                }

                $legacyRows = $conn->query("SELECT {$selectCols} FROM `{$legacyTable}` ORDER BY id ASC");
                if (!$legacyRows) {
                    continue;
                }

                while ($legacy = $legacyRows->fetch_assoc()) {
                    $operation = trim((string) ($legacy['operation'] ?? ''));
                    $partName = trim((string) ($legacy['part_name'] ?? ''));
                    $price = (float) ($legacy['price'] ?? 0);

                    if ($operation === '' || $partName === '') {
                        continue;
                    }

                    $upsertPartStmt = $conn->prepare('INSERT INTO job_order_parts (job_order_id, operation, part_name, price) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE price = VALUES(price)');
                    $upsertPartStmt->bind_param('issd', $jobId, $operation, $partName, $price);
                    $upsertPartStmt->execute();
                    $upsertPartStmt->close();
                    $stats['parts_upserted']++;

                    $partIdStmt = $conn->prepare('SELECT id FROM job_order_parts WHERE job_order_id = ? AND operation = ? AND part_name = ? LIMIT 1');
                    $partIdStmt->bind_param('iss', $jobId, $operation, $partName);
                    $partIdStmt->execute();
                    $partIdRes = $partIdStmt->get_result();
                    $partIdRow = $partIdRes ? $partIdRes->fetch_assoc() : null;
                    $partIdStmt->close();
                    $partId = (int) ($partIdRow['id'] ?? 0);

                    if ($partId <= 0) {
                        continue;
                    }

                    foreach ($bundleColumns as $bundleCol) {
                        $bundleNumber = (int) preg_replace('/\D/', '', $bundleCol);
                        if ($bundleNumber <= 0) {
                            continue;
                        }

                        $maxQty = (int) ($legacy[$bundleCol] ?? 0);
                        if ($maxQty <= 0) {
                            continue;
                        }

                        $upsertBundleStmt = $conn->prepare('INSERT INTO job_order_part_bundles (part_id, bundle_number, max_quantity) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE max_quantity = VALUES(max_quantity)');
                        $upsertBundleStmt->bind_param('iii', $partId, $bundleNumber, $maxQty);
                        $upsertBundleStmt->execute();
                        $upsertBundleStmt->close();
                        $stats['bundles_upserted']++;
                    }
                }
            }

            $reportRows = $conn->query('SELECT id, employee_id, cmt, part, bundle, quantity, price, salary, date FROM report ORDER BY id ASC');
            if ($reportRows) {
                while ($report = $reportRows->fetch_assoc()) {
                    $employeeId = (int) $report['employee_id'];
                    $bundleNumber = (int) $report['bundle'];
                    if ($bundleNumber <= 0) {
                        $bundleNumber = 1;
                    }

                    $reportCmt = (string) $report['cmt'];
                    $normalizedReportCmt = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $reportCmt));
                    $jobOrderId = $jobOrderMap[$normalizedReportCmt] ?? null;
                    if (!$jobOrderId) {
                        $stats['reports_unmatched']++;
                        continue;
                    }

                    $partName = trim((string) $report['part']);
                    $operation = '';

                    $partStmt = $conn->prepare('SELECT operation FROM job_order_parts WHERE job_order_id = ? AND part_name = ? LIMIT 1');
                    $partStmt->bind_param('is', $jobOrderId, $partName);
                    $partStmt->execute();
                    $partRes = $partStmt->get_result();
                    $partMatch = $partRes ? $partRes->fetch_assoc() : null;
                    $partStmt->close();

                    if ($partMatch) {
                        $operation = (string) $partMatch['operation'];
                    } else {
                        $empStmt = $conn->prepare('SELECT operation FROM employees WHERE id = ? LIMIT 1');
                        $empStmt->bind_param('i', $employeeId);
                        $empStmt->execute();
                        $empRes = $empStmt->get_result();
                        $emp = $empRes ? $empRes->fetch_assoc() : null;
                        $empStmt->close();
                        $operation = (string) ($emp['operation'] ?? 'Uncategorized');
                    }

                    $qty = (int) $report['quantity'];
                    $rate = (float) $report['price'];
                    $salary = (float) $report['salary'];
                    $workDate = (string) $report['date'];

                    $existsStmt = $conn->prepare('SELECT id FROM production_tracking WHERE employee_id = ? AND job_order_id = ? AND operation = ? AND part_name = ? AND bundle_number = ? AND quantity = ? AND rate = ? AND salary = ? AND work_date = ? LIMIT 1');
                    $existsStmt->bind_param('iissiidds', $employeeId, $jobOrderId, $operation, $partName, $bundleNumber, $qty, $rate, $salary, $workDate);
                    $existsStmt->execute();
                    $existsRes = $existsStmt->get_result();
                    $existsRow = $existsRes ? $existsRes->fetch_assoc() : null;
                    $existsStmt->close();

                    if ($existsRow) {
                        continue;
                    }

                    $insertProdStmt = $conn->prepare('INSERT INTO production_tracking (employee_id, job_order_id, operation, part_name, bundle_number, quantity, rate, salary, work_date) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
                    $insertProdStmt->bind_param('iissiidds', $employeeId, $jobOrderId, $operation, $partName, $bundleNumber, $qty, $rate, $salary, $workDate);
                    $insertProdStmt->execute();
                    $insertProdStmt->close();
                    $stats['production_inserted']++;
                }
            }

            $conn->commit();
            logActivity($conn, $userId, 'fix', 'migration_validation', null, 'Executed auto-fix from migration validation.');
            notifyAdminAndSecretary($conn, 'migration', 'Validation auto-fix executed', 'Auto-fix from migration validation updated normalized records.');
            $alerts[] = [
                'type' => 'success',
                'text' => 'Auto-fix completed. Parts upserted: ' . number_format($stats['parts_upserted']) . ', bundles upserted: ' . number_format($stats['bundles_upserted']) . ', production rows inserted: ' . number_format($stats['production_inserted']) . '.',
            ];
        } catch (Throwable $e) {
            $conn->rollback();
            $alerts[] = [
                'type' => 'error',
                'text' => 'Auto-fix failed: ' . $e->getMessage(),
            ];
        }
    }
}

$rows = [];
$summary = [
    'job_orders' => 0,
    'passed' => 0,
    'warnings' => 0,
    'missing_legacy_tables' => 0,
    'unmatched_report_rows' => 0,
];

$jobOrders = [];
$jobOrderMap = [];
$resJobOrders = $conn->query('SELECT id, cmt FROM job_orders ORDER BY cmt ASC');
if ($resJobOrders) {
    while ($job = $resJobOrders->fetch_assoc()) {
        $jobId = (int) $job['id'];
        $cmt = (string) $job['cmt'];
        $normalized = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $cmt));
        $jobOrders[] = [
            'id' => $jobId,
            'cmt' => $cmt,
        ];
        $jobOrderMap[$normalized] = $jobId;
    }
}

$summary['job_orders'] = count($jobOrders);

$reportCountsByJob = [];
$productionCountsByJob = [];

$resReport = $conn->query('SELECT cmt, COUNT(*) AS total FROM report GROUP BY cmt');
if ($resReport) {
    while ($r = $resReport->fetch_assoc()) {
        $cmt = (string) $r['cmt'];
        $normalized = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $cmt));
        $mappedJobId = $jobOrderMap[$normalized] ?? null;
        if ($mappedJobId) {
            $reportCountsByJob[$mappedJobId] = ($reportCountsByJob[$mappedJobId] ?? 0) + (int) $r['total'];
        } else {
            $summary['unmatched_report_rows'] += (int) $r['total'];
        }
    }
}

$resProd = $conn->query('SELECT job_order_id, COUNT(*) AS total FROM production_tracking GROUP BY job_order_id');
if ($resProd) {
    while ($p = $resProd->fetch_assoc()) {
        $productionCountsByJob[(int) $p['job_order_id']] = (int) $p['total'];
    }
}

foreach ($jobOrders as $job) {
    $jobId = (int) $job['id'];
    $cmt = (string) $job['cmt'];
    $legacyTable = preg_replace('/[^A-Za-z0-9_]/', '_', $cmt);

    $legacyExists = tableExists($conn, $legacyTable);
    if (!$legacyExists) {
        $summary['missing_legacy_tables']++;
    }

    $legacyPartCount = 0;
    $legacyBundleCellCount = 0;
    if ($legacyExists) {
        $partRes = $conn->query("SELECT COUNT(*) AS total FROM `{$legacyTable}`");
        $legacyPartCount = (int) (($partRes ? $partRes->fetch_assoc()['total'] : 0) ?? 0);

        $bundleCols = [];
        $colsRes = $conn->query("SHOW COLUMNS FROM `{$legacyTable}` LIKE 'bdl%'");
        if ($colsRes) {
            while ($col = $colsRes->fetch_assoc()) {
                $bundleCols[] = $col['Field'];
            }
        }

        if (!empty($bundleCols)) {
            $sumExpr = [];
            foreach ($bundleCols as $col) {
                $sumExpr[] = "SUM(CASE WHEN `{$col}` > 0 THEN 1 ELSE 0 END)";
            }
            $sumSql = implode(' + ', $sumExpr);
            $bundleRes = $conn->query("SELECT ({$sumSql}) AS total_cells FROM `{$legacyTable}`");
            $legacyBundleCellCount = (int) (($bundleRes ? $bundleRes->fetch_assoc()['total_cells'] : 0) ?? 0);
        }
    }

    $normPartCount = 0;
    $partStmt = $conn->prepare('SELECT COUNT(*) AS total FROM job_order_parts WHERE job_order_id = ?');
    $partStmt->bind_param('i', $jobId);
    $partStmt->execute();
    $partResult = $partStmt->get_result();
    $partRow = $partResult ? $partResult->fetch_assoc() : null;
    $normPartCount = (int) ($partRow['total'] ?? 0);
    $partStmt->close();

    $normBundleCount = 0;
    $bundleStmt = $conn->prepare('SELECT COUNT(*) AS total FROM job_order_part_bundles b INNER JOIN job_order_parts p ON p.id = b.part_id WHERE p.job_order_id = ?');
    $bundleStmt->bind_param('i', $jobId);
    $bundleStmt->execute();
    $bundleResult = $bundleStmt->get_result();
    $bundleRow = $bundleResult ? $bundleResult->fetch_assoc() : null;
    $normBundleCount = (int) ($bundleRow['total'] ?? 0);
    $bundleStmt->close();

    $reportCount = (int) ($reportCountsByJob[$jobId] ?? 0);
    $prodCount = (int) ($productionCountsByJob[$jobId] ?? 0);

    $issues = [];
    if ($legacyExists && $legacyPartCount !== $normPartCount) {
        $issues[] = 'Part count mismatch';
    }
    if ($legacyExists && $legacyBundleCellCount !== $normBundleCount) {
        $issues[] = 'Bundle count mismatch';
    }
    if ($reportCount !== $prodCount) {
        $issues[] = 'Report/production count mismatch';
    }
    if (!$legacyExists) {
        $issues[] = 'Legacy table not found';
    }

    $status = empty($issues) ? 'PASS' : 'WARN';
    if ($status === 'PASS') {
        $summary['passed']++;
    } else {
        $summary['warnings']++;
    }

    $rows[] = [
        'cmt' => $cmt,
        'legacy_table' => $legacyTable,
        'legacy_exists' => $legacyExists,
        'legacy_parts' => $legacyPartCount,
        'normalized_parts' => $normPartCount,
        'legacy_bundle_cells' => $legacyBundleCellCount,
        'normalized_bundles' => $normBundleCount,
        'report_rows' => $reportCount,
        'production_rows' => $prodCount,
        'status' => $status,
        'issues' => $issues,
    ];
}

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="migration_validation.csv"');

    $out = fopen('php://output', 'w');
    fputcsv($out, ['CMT', 'Legacy Table', 'Legacy Exists', 'Legacy Parts', 'Normalized Parts', 'Legacy Bundle Cells', 'Normalized Bundles', 'Report Rows', 'Production Rows', 'Status', 'Issues']);
    foreach ($rows as $row) {
        fputcsv($out, [
            $row['cmt'],
            $row['legacy_table'],
            $row['legacy_exists'] ? 'YES' : 'NO',
            $row['legacy_parts'],
            $row['normalized_parts'],
            $row['legacy_bundle_cells'],
            $row['normalized_bundles'],
            $row['report_rows'],
            $row['production_rows'],
            $row['status'],
            implode('; ', $row['issues']),
        ]);
    }
    fclose($out);
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href='https://unpkg.com/boxicons@2.0.9/css/boxicons.min.css' rel='stylesheet'>
    <link rel="stylesheet" href="style.css">
    <title>Migration Validation - JDO</title>
    <style>
        .kpi-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 12px;
            margin-bottom: 14px;
        }

        .kpi {
            background: #fff;
            border: 1px solid #d9e6f7;
            border-radius: 12px;
            padding: 12px;
        }

        .kpi span {
            color: #617799;
            font-size: 12px;
            text-transform: uppercase;
            font-weight: 700;
            display: block;
            margin-bottom: 6px;
        }

        .kpi strong {
            font-size: 24px;
            color: #17325f;
        }

        .badge {
            display: inline-flex;
            align-items: center;
            padding: 4px 10px;
            border-radius: 999px;
            font-weight: 700;
            font-size: 12px;
        }

        .badge-pass {
            background: #e8f8ef;
            border: 1px solid #b6e3c8;
            color: #1f7b45;
        }

        .badge-warn {
            background: #fff0dd;
            border: 1px solid #f4d1a3;
            color: #8b571a;
        }

        .issue-list {
            margin: 0;
            padding-left: 16px;
            color: #7d4e1e;
        }

        .issue-list li {
            margin: 0 0 4px;
            font-size: 12px;
        }

        .action-bar {
            display: flex;
            gap: 10px;
            align-items: center;
            flex-wrap: wrap;
            margin-bottom: 14px;
        }

        .action-bar form {
            margin: 0;
        }

        .btn-secondary {
            display: inline-flex;
            align-items: center;
            padding: 9px 12px;
            border-radius: 10px;
            border: 1px solid #c7d9f5;
            background: #eef5ff;
            color: #1e4d88;
            text-decoration: none;
            font-weight: 700;
            font-size: 13px;
        }

        .btn-secondary:hover {
            background: #e2eeff;
        }

        .btn-fix {
            border: 1px solid #e6c08b;
            background: #fff2e1;
            color: #8b571a;
            border-radius: 10px;
            padding: 9px 12px;
            font-weight: 700;
            cursor: pointer;
        }

        .alert {
            border-radius: 10px;
            padding: 10px 12px;
            margin-bottom: 10px;
            font-weight: 600;
        }

        .alert-success {
            background: #e8f8ef;
            border: 1px solid #b6e3c8;
            color: #1f7b45;
        }

        .alert-error {
            background: #ffecec;
            border: 1px solid #f2c0c0;
            color: #9a2b2b;
        }
    </style>
</head>
<body>
<section id="sidebar">
    <a href="#" class="brand">
        <i class='bx bxs-business'></i>
        <span class="text">JDO Garments</span>
    </a>
    <ul class="side-menu top">
        <li><a href="index.php"><i class='bx bxs-dashboard'></i><span class="text">Dashboard</span></a></li>
        <li><a href="analytics.php"><i class='bx bx-line-chart'></i><span class="text">Analytics</span></a></li>
        <li><a href="settings.php"><i class='bx bxs-cog'></i><span class="text">Settings</span></a></li>
        <li><a href="migrate_legacy_data.php"><i class='bx bx-transfer-alt'></i><span class="text">Data Migration</span></a></li>
        <li><a href="migration_history.php"><i class='bx bx-history'></i><span class="text">Migration History</span></a></li>
        <li class="active"><a href="migration_validation.php"><i class='bx bx-check-shield'></i><span class="text">Validation</span></a></li>
    </ul>
    <ul class="side-menu">
        <li><a href="../login/logout.php" class="logout"><i class='bx bxs-log-out-circle'></i><span class="text">Logout</span></a></li>
    </ul>
</section>

<section id="content">
    <nav>
        <i class='bx bx-menu'></i>
        <form action="#"><div class="form-input"></div></form>
        <h3><?php echo htmlspecialchars($username); ?></h3>
        <a href="#" class="profile"><img src="user.png"></a>
    </nav>

    <main>
        <div class="head-title">
            <div class="left">
                <h1>Migration Validation</h1>
                <ul class="breadcrumb">
                    <li><a href="migrate_legacy_data.php">Data Migration</a></li>
                    <li><i class='bx bx-chevron-right'></i></li>
                    <li><a class="active" href="#">Validation</a></li>
                </ul>
            </div>
        </div>

        <div class="container">
            <?php foreach ($alerts as $alert): ?>
                <div class="alert <?php echo $alert['type'] === 'success' ? 'alert-success' : 'alert-error'; ?>">
                    <?php echo htmlspecialchars((string) $alert['text']); ?>
                </div>
            <?php endforeach; ?>

            <div class="action-bar">
                <a class="btn-secondary" href="migration_validation.php?export=csv">Export CSV</a>
                <form method="POST" onsubmit="return confirm('Run auto-fix for common migration mismatches?');">
                    <button type="submit" name="auto_fix" value="1" class="btn-fix">Auto-Fix Common Issues</button>
                </form>
            </div>

            <div class="kpi-grid">
                <div class="kpi"><span>Job Orders</span><strong><?php echo number_format($summary['job_orders']); ?></strong></div>
                <div class="kpi"><span>Passed</span><strong><?php echo number_format($summary['passed']); ?></strong></div>
                <div class="kpi"><span>Warnings</span><strong><?php echo number_format($summary['warnings']); ?></strong></div>
                <div class="kpi"><span>Missing Legacy</span><strong><?php echo number_format($summary['missing_legacy_tables']); ?></strong></div>
                <div class="kpi"><span>Unmatched Reports</span><strong><?php echo number_format($summary['unmatched_report_rows']); ?></strong></div>
            </div>

            <table>
                <thead>
                    <tr>
                        <th>CMT</th>
                        <th>Legacy Table</th>
                        <th>Parts (Legacy/Normalized)</th>
                        <th>Bundles (Legacy/Normalized)</th>
                        <th>Rows (Report/Production)</th>
                        <th>Status</th>
                        <th>Issues</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $r): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($r['cmt']); ?></td>
                            <td><?php echo htmlspecialchars($r['legacy_table']); ?></td>
                            <td><?php echo number_format($r['legacy_parts']); ?> / <?php echo number_format($r['normalized_parts']); ?></td>
                            <td><?php echo number_format($r['legacy_bundle_cells']); ?> / <?php echo number_format($r['normalized_bundles']); ?></td>
                            <td><?php echo number_format($r['report_rows']); ?> / <?php echo number_format($r['production_rows']); ?></td>
                            <td>
                                <span class="badge <?php echo $r['status'] === 'PASS' ? 'badge-pass' : 'badge-warn'; ?>">
                                    <?php echo htmlspecialchars($r['status']); ?>
                                </span>
                            </td>
                            <td>
                                <?php if (!empty($r['issues'])): ?>
                                    <ul class="issue-list">
                                        <?php foreach ($r['issues'] as $issue): ?>
                                            <li><?php echo htmlspecialchars($issue); ?></li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php else: ?>
                                    <span style="color:#2b7f48;font-weight:700;">No issues</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </main>
</section>

<script src="script.js"></script>
</body>
</html>
