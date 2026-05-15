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

$summary = null;
$errors = [];
$notices = [];

function saveMigrationHistory(
    mysqli $conn,
    ?int $userId,
    bool $dryRun,
    string $status,
    ?array $summary,
    array $notices,
    ?string $errorMessage = null
): void {
    if (!tableExists($conn, 'migration_history')) {
        return;
    }

    $mode = $dryRun ? 'dry_run' : 'apply';
    $summaryJson = $summary ? json_encode($summary, JSON_UNESCAPED_UNICODE) : null;
    if ($summaryJson === false) {
        $summaryJson = null;
    }

    $noticeCount = count($notices);
    $noticeText = !empty($notices) ? implode("\n", $notices) : null;

    $stmt = $conn->prepare(
        'INSERT INTO migration_history (user_id, mode, status, summary_json, notice_count, notice_text, error_message) VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->bind_param('isssiss', $userId, $mode, $status, $summaryJson, $noticeCount, $noticeText, $errorMessage);
    $stmt->execute();
    $stmt->close();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['run_migration'])) {
    $dryRun = isset($_POST['dry_run']) && $_POST['dry_run'] === '1';

    $requiredTables = ['job_orders', 'job_order_parts', 'job_order_part_bundles', 'report', 'production_tracking', 'employees'];
    foreach ($requiredTables as $tbl) {
        if (!tableExists($conn, $tbl)) {
            $errors[] = 'Missing required table: ' . $tbl;
        }
    }

    if (empty($errors)) {
        $summary = [
            'mode' => $dryRun ? 'Dry Run' : 'Apply Changes',
            'job_orders_scanned' => 0,
            'legacy_tables_found' => 0,
            'part_rows_scanned' => 0,
            'parts_inserted' => 0,
            'parts_updated' => 0,
            'bundles_inserted' => 0,
            'bundles_updated' => 0,
            'reports_scanned' => 0,
            'production_rows_inserted' => 0,
            'reports_skipped' => 0,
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

                    $jobOrders[] = [
                        'id' => $jobId,
                        'cmt' => $cmt,
                    ];
                    $jobOrderMap[$normalized] = $jobId;
                }
            }

            $summary['job_orders_scanned'] = count($jobOrders);

            foreach ($jobOrders as $job) {
                $jobId = (int) $job['id'];
                $legacyTable = preg_replace('/[^A-Za-z0-9_]/', '_', $job['cmt']);

                if (!tableExists($conn, $legacyTable)) {
                    continue;
                }

                $summary['legacy_tables_found']++;

                $bundleColumns = [];
                $columnsRes = $conn->query("SHOW COLUMNS FROM `{$legacyTable}` LIKE 'bdl%'");
                if ($columnsRes) {
                    while ($col = $columnsRes->fetch_assoc()) {
                        $bundleColumns[] = $col['Field'];
                    }
                }

                usort($bundleColumns, static function ($a, $b) {
                    $na = (int) preg_replace('/\D/', '', (string) $a);
                    $nb = (int) preg_replace('/\D/', '', (string) $b);
                    return $na <=> $nb;
                });

                $selectCols = '`id`, `operation`, `part_name`, `price`';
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
                    $summary['part_rows_scanned']++;

                    $operation = trim((string) ($legacy['operation'] ?? ''));
                    $partName = trim((string) ($legacy['part_name'] ?? ''));
                    $price = (float) ($legacy['price'] ?? 0);

                    if ($operation === '' || $partName === '') {
                        $notices[] = 'Skipped empty operation/part row in table ' . $legacyTable;
                        continue;
                    }

                    $partId = null;
                    $existingPartStmt = $conn->prepare('SELECT id, price FROM job_order_parts WHERE job_order_id = ? AND operation = ? AND part_name = ? LIMIT 1');
                    $existingPartStmt->bind_param('iss', $jobId, $operation, $partName);
                    $existingPartStmt->execute();
                    $existingPartRes = $existingPartStmt->get_result();
                    $existingPart = $existingPartRes ? $existingPartRes->fetch_assoc() : null;
                    $existingPartStmt->close();

                    if ($existingPart) {
                        $partId = (int) $existingPart['id'];
                        $existingPrice = (float) $existingPart['price'];

                        if (abs($existingPrice - $price) > 0.0001) {
                            if (!$dryRun) {
                                $updatePriceStmt = $conn->prepare('UPDATE job_order_parts SET price = ? WHERE id = ?');
                                $updatePriceStmt->bind_param('di', $price, $partId);
                                $updatePriceStmt->execute();
                                $updatePriceStmt->close();
                            }
                            $summary['parts_updated']++;
                        }
                    } else {
                        if (!$dryRun) {
                            $insertPartStmt = $conn->prepare('INSERT INTO job_order_parts (job_order_id, operation, part_name, price) VALUES (?, ?, ?, ?)');
                            $insertPartStmt->bind_param('issd', $jobId, $operation, $partName, $price);
                            $insertPartStmt->execute();
                            $partId = (int) $insertPartStmt->insert_id;
                            $insertPartStmt->close();
                        } else {
                            $partId = -1;
                        }
                        $summary['parts_inserted']++;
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

                        if ($dryRun) {
                            $summary['bundles_inserted']++;
                            continue;
                        }

                        if ($partId <= 0) {
                            continue;
                        }

                        $existingBundleStmt = $conn->prepare('SELECT id, max_quantity FROM job_order_part_bundles WHERE part_id = ? AND bundle_number = ? LIMIT 1');
                        $existingBundleStmt->bind_param('ii', $partId, $bundleNumber);
                        $existingBundleStmt->execute();
                        $existingBundleRes = $existingBundleStmt->get_result();
                        $existingBundle = $existingBundleRes ? $existingBundleRes->fetch_assoc() : null;
                        $existingBundleStmt->close();

                        if ($existingBundle) {
                            if ((int) $existingBundle['max_quantity'] !== $maxQty) {
                                $updateBundleStmt = $conn->prepare('UPDATE job_order_part_bundles SET max_quantity = ? WHERE id = ?');
                                $bundleId = (int) $existingBundle['id'];
                                $updateBundleStmt->bind_param('ii', $maxQty, $bundleId);
                                $updateBundleStmt->execute();
                                $updateBundleStmt->close();
                                $summary['bundles_updated']++;
                            }
                        } else {
                            $insertBundleStmt = $conn->prepare('INSERT INTO job_order_part_bundles (part_id, bundle_number, max_quantity) VALUES (?, ?, ?)');
                            $insertBundleStmt->bind_param('iii', $partId, $bundleNumber, $maxQty);
                            $insertBundleStmt->execute();
                            $insertBundleStmt->close();
                            $summary['bundles_inserted']++;
                        }
                    }
                }
            }

            $reportRows = $conn->query('SELECT id, employee_id, cmt, part, bundle, quantity, price, salary, date FROM report ORDER BY id ASC');
            if ($reportRows) {
                while ($report = $reportRows->fetch_assoc()) {
                    $summary['reports_scanned']++;

                    $employeeId = (int) $report['employee_id'];
                    $bundleNumber = (int) $report['bundle'];
                    if ($bundleNumber <= 0) {
                        $bundleNumber = 1;
                    }

                    $reportCmt = (string) $report['cmt'];
                    $normalizedReportCmt = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $reportCmt));
                    $jobOrderId = $jobOrderMap[$normalizedReportCmt] ?? null;

                    if (!$jobOrderId) {
                        $summary['reports_skipped']++;
                        $notices[] = 'Skipped report #' . (int) $report['id'] . ' (no matching job order for CMT ' . $reportCmt . ')';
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

                    if (!$dryRun) {
                        $insertProdStmt = $conn->prepare('INSERT INTO production_tracking (employee_id, job_order_id, operation, part_name, bundle_number, quantity, rate, salary, work_date) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
                        $insertProdStmt->bind_param('iissiidds', $employeeId, $jobOrderId, $operation, $partName, $bundleNumber, $qty, $rate, $salary, $workDate);
                        $insertProdStmt->execute();
                        $insertProdStmt->close();
                    }

                    $summary['production_rows_inserted']++;
                }
            }

            if ($dryRun) {
                $conn->rollback();
                saveMigrationHistory($conn, $userId, true, 'success', $summary, $notices, null);
            } else {
                $conn->commit();
                logActivity($conn, $userId, 'migrate', 'legacy_data', null, 'Executed legacy to normalized data migration.');
                notifyAdminAndSecretary($conn, 'migration', 'Data migration completed', 'Legacy tables and report records were migrated to normalized structures.');
                saveMigrationHistory($conn, $userId, false, 'success', $summary, $notices, null);
            }
        } catch (Throwable $e) {
            $conn->rollback();
            $errors[] = 'Migration failed: ' . $e->getMessage();
            saveMigrationHistory($conn, $userId, $dryRun, 'failed', $summary, $notices, $e->getMessage());
            $summary = null;
        }
    } else {
        saveMigrationHistory($conn, $userId, $dryRun, 'failed', null, $notices, implode('; ', $errors));
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href='https://unpkg.com/boxicons@2.0.9/css/boxicons.min.css' rel='stylesheet'>
    <link rel="stylesheet" href="style.css">
    <title>Legacy Migration - JDO</title>
    <style>
        .migration-wrap {
            display: grid;
            grid-template-columns: minmax(280px, 420px) 1fr;
            gap: 16px;
            align-items: start;
        }

        .migration-panel,
        .summary-panel {
            background: #fff;
            border: 1px solid #d9e6f7;
            border-radius: 14px;
            padding: 16px;
            box-shadow: 0 8px 16px rgba(16, 31, 58, 0.06);
        }

        .migration-actions {
            display: flex;
            gap: 10px;
            align-items: center;
            flex-wrap: wrap;
            margin-top: 14px;
        }

        .checkline {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: #456089;
            font-weight: 600;
        }

        .summary-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 10px;
            margin-top: 12px;
        }

        .summary-item {
            border: 1px solid #dbe7f8;
            border-radius: 10px;
            padding: 10px;
            background: #f8fbff;
        }

        .summary-item span {
            display: block;
            color: #5f7395;
            font-size: 12px;
            text-transform: uppercase;
            font-weight: 700;
            margin-bottom: 6px;
        }

        .summary-item strong {
            color: #1a3460;
            font-size: 18px;
        }

        .note-list {
            margin-top: 14px;
            max-height: 220px;
            overflow: auto;
            border: 1px solid #e2ebf7;
            border-radius: 10px;
            padding: 10px;
            background: #fafcff;
        }

        .note-list p {
            margin: 0 0 8px;
            color: #5f6f86;
            font-size: 13px;
        }

        .danger {
            color: #8a2e2e;
            background: #ffe9e9;
            border: 1px solid #f2bcbc;
            border-radius: 8px;
            padding: 10px;
            margin-bottom: 8px;
        }

        @media (max-width: 1024px) {
            .migration-wrap {
                grid-template-columns: 1fr;
            }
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
        <li class="active"><a href="migrate_legacy_data.php"><i class='bx bx-transfer-alt'></i><span class="text">Data Migration</span></a></li>
        <li><a href="migration_history.php"><i class='bx bx-history'></i><span class="text">Migration History</span></a></li>
        <li><a href="migration_validation.php"><i class='bx bx-check-shield'></i><span class="text">Validation</span></a></li>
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
                <h1>Legacy Data Migration</h1>
                <ul class="breadcrumb">
                    <li><a href="settings.php">Settings</a></li>
                    <li><i class='bx bx-chevron-right'></i></li>
                    <li><a class="active" href="#">Migration</a></li>
                </ul>
            </div>
        </div>

        <div class="container">
            <div class="migration-wrap">
                <div class="migration-panel">
                    <h3>Run Migration</h3>
                    <p>This tool migrates legacy CMT tables and report records into normalized tables:</p>
                    <ul>
                        <li><strong>Legacy parts</strong> -> <code>job_order_parts</code> and <code>job_order_part_bundles</code></li>
                        <li><strong>Report records</strong> -> <code>production_tracking</code></li>
                    </ul>
                    <p>Use <strong>Dry Run</strong> first to preview totals without committing changes.</p>

                    <?php foreach ($errors as $err): ?>
                        <div class="danger"><?php echo htmlspecialchars($err); ?></div>
                    <?php endforeach; ?>

                    <form method="POST">
                        <label class="checkline">
                            <input type="checkbox" name="dry_run" value="1" checked>
                            Dry Run (no database changes)
                        </label>
                        <div class="migration-actions">
                            <button type="submit" name="run_migration" value="1">Execute Migration</button>
                            <a href="migrate_legacy_data.php" class="btn-secondary">Reset</a>
                            <a href="migration_history.php" class="btn-secondary">View History</a>
                            <a href="migration_validation.php" class="btn-secondary">Run Validation</a>
                        </div>
                    </form>
                </div>

                <div class="summary-panel">
                    <h3>Migration Summary</h3>
                    <?php if ($summary): ?>
                        <p><strong>Mode:</strong> <?php echo htmlspecialchars($summary['mode']); ?></p>
                        <div class="summary-grid">
                            <div class="summary-item"><span>Job Orders Scanned</span><strong><?php echo number_format($summary['job_orders_scanned']); ?></strong></div>
                            <div class="summary-item"><span>Legacy Tables Found</span><strong><?php echo number_format($summary['legacy_tables_found']); ?></strong></div>
                            <div class="summary-item"><span>Legacy Part Rows Scanned</span><strong><?php echo number_format($summary['part_rows_scanned']); ?></strong></div>
                            <div class="summary-item"><span>Parts Inserted</span><strong><?php echo number_format($summary['parts_inserted']); ?></strong></div>
                            <div class="summary-item"><span>Parts Updated</span><strong><?php echo number_format($summary['parts_updated']); ?></strong></div>
                            <div class="summary-item"><span>Bundles Inserted</span><strong><?php echo number_format($summary['bundles_inserted']); ?></strong></div>
                            <div class="summary-item"><span>Bundles Updated</span><strong><?php echo number_format($summary['bundles_updated']); ?></strong></div>
                            <div class="summary-item"><span>Report Rows Scanned</span><strong><?php echo number_format($summary['reports_scanned']); ?></strong></div>
                            <div class="summary-item"><span>Production Rows Inserted</span><strong><?php echo number_format($summary['production_rows_inserted']); ?></strong></div>
                            <div class="summary-item"><span>Reports Skipped</span><strong><?php echo number_format($summary['reports_skipped']); ?></strong></div>
                        </div>
                    <?php else: ?>
                        <p>No run yet. Execute dry run first to verify expected migration impact.</p>
                    <?php endif; ?>

                    <?php if (!empty($notices)): ?>
                        <div class="note-list">
                            <?php foreach ($notices as $notice): ?>
                                <p><?php echo htmlspecialchars($notice); ?></p>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>
</section>

<script src="script.js"></script>
</body>
</html>
