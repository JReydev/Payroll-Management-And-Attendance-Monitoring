<?php 
include '../db/conn.php';
include '../db/checker.php';
include '../db/system_utils.php';


if (!isset($_GET['cmt']) || empty(trim($_GET['cmt']))) {
    echo "CMT is required";
    exit;
}
$user_id = $_SESSION['user_id'];
$query = "SELECT username FROM account WHERE account_id = ?";
$stmt = $conn->prepare($query);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();
$username = $user['username'];

$cmt = htmlspecialchars($_GET['cmt']);
$original_price = isset($_GET['price']) ? htmlspecialchars($_GET['price']) : 'N/A';
$bundle = isset($_GET['bundle']) ? htmlspecialchars($_GET['bundle']) : 'N/A';

$total_price = calculateJobOrderPrice($conn, $cmt);
if ($total_price <= 0) {
    $total_price = calculateLegacyJobOrderPrice($conn, $cmt);
}

$jobOrder = getJobOrderByCmt($conn, $cmt);
$bundleCount = (int) ($jobOrder['bundle'] ?? $bundle);
$normalizedRows = [];
$bundlesByPart = [];

if ($jobOrder) {
    $stmt = $conn->prepare('
        SELECT p.id, p.operation, p.part_name, p.price, b.bundle_number, b.max_quantity
        FROM job_order_parts p
        LEFT JOIN job_order_part_bundles b ON b.part_id = p.id
        WHERE p.job_order_id = ?
        ORDER BY p.id ASC, b.bundle_number ASC
    ');
    $stmt->bind_param('i', $jobOrder['id']);
    $stmt->execute();
    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $partId = (int) $row['id'];
        $normalizedRows[$partId] = [
            'id' => $partId,
            'operation' => $row['operation'],
            'part_name' => $row['part_name'],
            'price' => $row['price'],
            'bundles' => [],
        ];

        if ($row['bundle_number'] !== null) {
            $normalizedRows[$partId]['bundles'][(int) $row['bundle_number']] = (int) $row['max_quantity'];
        }
    }
    $stmt->close();
}

if (empty($normalizedRows)) {
    $legacy = fetchLegacyPartRowsByCmt($conn, $cmt);
    $bundleCount = $legacy['bundleCount'] > 0 ? $legacy['bundleCount'] : $bundleCount;
    $normalizedRows = $legacy['rows'];
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href='https://unpkg.com/boxicons@2.0.9/css/boxicons.min.css' rel='stylesheet'>
    <link rel="stylesheet" href="../style.css">
    <link rel="stylesheet" href="../mdbtcr.css">
    <title>Operation Breakdown - <?= htmlspecialchars($cmt) ?></title>
</head>
    <style>
        .table-container {
            width: 100%; /* Occupy the full available width */
            overflow-x: auto; /* Add horizontal scroll bar */
            white-space: nowrap; /* Prevent table content from wrapping */
        }

        .table {
            border-collapse: collapse; /* Keep table borders clean */
            width: auto; /* Allow table width to grow beyond container */
        }

        .table th, .table td {
            border: 1px solid #ccc; /* Optional border styling */
            padding: 8px; /* Optional padding for better readability */
            text-align: center; /* Center align the text */
            min-width: 100px; /* Set minimum column width for better visibility */
        }
        .part-name {
        width: 200px; /* Set desired fixed width */

    }

    </style>

<body>
    <!-- SIDEBAR -->
    <section id="sidebar">
        <a href="#" class="brand">
            <i class='bx bxs-business'></i>
            <span class="text">JDO Garments</span>
        </a>
        <ul class="side-menu top">
            <li>
                <a href="../index.php">
                    <i class='bx bxs-dashboard'></i>
                    <span class="text">Dashboard</span>
                </a>
            </li>
            <li>
                <a href="../attendance.php">
                    <i class='bx bx-calendar'></i>
                    <span class="text">Attendance</span>
                </a>
            </li>
            <li>
                <a href="../employees.php">
                    <i class='bx bx-group'></i>
                    <span class="text">Employees</span>
                </a>
            </li>
            <li>
				<a href="../payroll.php">
					<i class='bx bx-money'></i>
					<span class="text">Payroll</span>
				</a>
			</li>
            <li>
                <a href="../report.php">
                    <i class='bx bx-file'></i>
                    <span class="text">Report</span>
                </a>
            </li>
            <li class="active">
                <a href="../job_order.php">
                    <i class='bx bx-briefcase-alt'></i>
                    <span class="text">Job Order</span>
                </a>
            </li>
        </ul>
        <ul class="side-menu">
            <li>
                <a href="../settings.php">
                    <i class='bx bxs-cog'></i>
                    <span class="text">Settings</span>
                </a>
            </li>
            <li>
                <a href="../../login/logout.php" class="logout">
                    <i class='bx bxs-log-out-circle'></i>
                    <span class="text">Logout</span>
                </a>
            </li>
        </ul>
    </section>

    <!-- CONTENT -->
    <section id="content">
        <nav>
            <i class='bx bx-menu'></i>
                <form action="#">
                    <div class="form-input">
                        <!--<input type="search" placeholder="Search...">
                    <button type="submit" class="search-btn"><i class='bx bx-search'></i></button>-->
                    </div>
                </form>
                <h3><?php echo $username; ?></h3>
                <a href="#" class="profile">
                    <img src="../user.png">
                </a>
        </nav>

        <!-- MAIN -->
        <main>
            <div class="head-title">
                <div class="left">
                    <h1>CMT #: <?= htmlspecialchars($cmt) ?></h1>
                    <h4>Price per Quantity: <?= htmlspecialchars($total_price) ?></h4>
                    <h4>Number of Bundles: <?= htmlspecialchars($bundle) ?></h4>
                </div>
            </div>
            <div class="container">
                <button onclick="openModal('partModal')">+ Add Part</button>
               <!-- Add Part Modal -->
                <div id="partModal" class="modal">
                    <div class="modal-content">
                        <span class="close" onclick="closeModal('partModal')">&times;</span>
                        <h2>Add CMT Parts</h2>
                        <form method="POST" action="part/add_part.php">
                            <input type="hidden" name="CMT_id" value="<?= htmlspecialchars($cmt) ?>">
                            <input type="hidden" name="oriPrice" value="<?= htmlspecialchars($original_price) ?>">
                            <input type="hidden" name="oriBundle" value="<?= htmlspecialchars($bundle) ?>">

                            <label for="operation">Operation:</label>
                            <select id="operation" name="operation" required>
                                <option value="" disabled selected>Select Operation</option>
                                <option value="side seam">side seam</option>
                                <option value="bartack">bartack</option>
                                <option value="button hole">button hole</option>
                                <option value="waist ban">waist ban</option>
                                <option value="hem leg">hem leg</option>
                                <option value="loops">loops</option>
                                <option value="back pocket">back pocket</option>
                                <option value="FOA">FOA</option>
                                <option value="inseam">inseam</option>
                                <option value="marking">marking</option>
                                <option value="Quality Control">Quality Control</option>
                            </select>

                            <label for="addPart">Part:</label>
                            <input type="text" id="addPart" name="part" placeholder="Enter Part" required>
                            
                            <label for="addPrice">Price:</label>
                            <input type="number" id="addPrice" name="price" placeholder="Enter Price" step="0.01" required>

                            <!-- Dynamic bundle inputs for Add Part -->
                            <?php for ($i = 1; $i <= $bundle; $i++): ?>
                                <label for="bundle<?= $i ?>">Bundle <?= $i ?> Quantity:</label>
                                <input type="number" id="bundle<?= $i ?>" name="bundle[<?= $i ?>]" placeholder="Enter Quantity for Bundle <?= $i ?>" required>
                            <?php endfor; ?>

                            <button type="submit">Add CMT Part</button>
                        </form>
                    </div>
                </div>

                <!-- Edit Part Modal -->
                <div id="editPartModal" class="modal">
                    <div class="modal-content">
                        <span class="close" onclick="closeModal('editPartModal')">&times;</span>
                        <h2>Edit CMT Parts</h2>
                        <form method="POST" action="part/edit_part.php">
                            <input type="hidden" id="editId" name="CMT_Id" value="<?= htmlspecialchars($cmt) ?>">
                            <input type="hidden" id="Id" name="part_id">

                            <label for="editoperation">Operation:</label>
                            <select id="editOperation" name="operation" required>
                                <option value="" disabled selected>Select Operation</option>
                                <option value="side seam">side seam</option>
                                <option value="bartack">bartack</option>
                                <option value="button hole">button hole</option>
                                <option value="waist ban">waist ban</option>
                                <option value="hem leg">hem leg</option>
                                <option value="loops">loops</option>
                                <option value="back pocket">back pocket</option>
                                <option value="FOA">FOA</option>
                                <option value="inseam">inseam</option>
                                <option value="marking">marking</option>
                                <option value="Quality Control">Quality Control</option>
                            </select>

                            <label for="editPart">Part:</label>
                            <input type="text" id="editPart" name="part" required>
                            
                            <label for="editPrice">Price:</label>
                            <input type="number" id="editPrice" name="price" step="0.01" required>


                            <!-- Dynamic bundle inputs for Edit Part -->
                            <?php for ($i = 1; $i <= $bundle; $i++): ?>
                                <label for="editBundle<?= $i ?>">Bundle <?= $i ?> Quantity:</label>
                                <input type="number" id="editBundle<?= $i ?>" name="bundle[<?= $i - 1 ?>]" required>
                            <?php endfor; ?>

                            <button type="submit">Edit CMT Part</button>
                        </form>
                    </div>
                </div>
                <div class="table-container">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Operation</th>
                                <th class="part-name">Part Name</th>
                                <th>Price</th>
                                <?php for ($i = 1; $i <= $bundle; $i++): ?>
                                    <th>Bundle <?= $i ?></th>
                                <?php endfor; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            if (!empty($normalizedRows)):
                                foreach ($normalizedRows as $row): 
                            ?>
                            <tr onclick="handleRowClick(this)" data-id="<?= $row['id'] ?>">
                                <td><?= htmlspecialchars($row['operation']) ?></td>
                                <td><?= htmlspecialchars($row['part_name']) ?></td>
                                <td><?= htmlspecialchars($row['price']) ?></td> 
                                <?php for ($i = 1; $i <= $bundleCount; $i++): ?>
                                    <?php
                                        $bundleValue = 0;
                                        if (isset($row['bundles']) && is_array($row['bundles'])) {
                                            $bundleValue = $row['bundles'][$i] ?? 0;
                                        } elseif (isset($row["bdl$i"])) {
                                            $bundleValue = $row["bdl$i"];
                                        }
                                    ?>
                                    <td class="bundle-column"><?= htmlspecialchars((string) $bundleValue) ?></td>
                                <?php endfor; ?>
                            </tr>
                            <?php 
                                endforeach; 
                            else: 
                            ?>
                            <tr>
                                <td colspan="<?= 3 + $bundleCount ?>">No records found for CMT <?= htmlspecialchars($cmt) ?>.</td>
                            </tr>
                            <?php 
                            endif;
                            $conn->close(); 
                            ?>
                        </tbody>
                            <div class="action-buttons">
                                <button id="editButton" onclick="editCMTPart()" >Edit</button>
                                <button id="deleteButton" onclick="deleteCMTPart()" disabled>Delete</button>
                            </div>
                            <div class="back">
                                <button onclick="goToJobOrder()">Back</button>
                            </div>
                    </table>
                </div>
            </div>
        </main>
    </section>

    <script src="part/detail.js"></script>
    <script src="../script.js"></script>

    <script>
        function goToJobOrder() {
            window.location.href = '../job_order.php';
        }
    </script>
</body>
</html>
