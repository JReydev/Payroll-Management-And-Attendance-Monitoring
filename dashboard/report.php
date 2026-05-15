<?php
include 'db/conn.php';
include 'db/checker.php';
include 'db/system_utils.php';

$user_id = $_SESSION['user_id'];
$query = "SELECT username FROM account WHERE account_id = ?";
$stmt = $conn->prepare($query);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();
$username = $user['username'];

// Fetch employees and their operations
$employee_query = "SELECT id, name, operation FROM employees";
$employee_result = mysqli_query($conn, $employee_query);

$cmt_tables = [];
$cmt_result = $conn->query('SELECT cmt FROM job_orders ORDER BY id DESC');
if ($cmt_result) {
    while ($row = $cmt_result->fetch_assoc()) {
        $cmt_tables[] = $row['cmt'];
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
    <link rel="stylesheet" href="mdbtcr.css">
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <title>Report - JDO</title>
    <style>
        .container h2{
            padding-top: 5px;
            padding-bottom:20px;
        }
        .report-toolbar {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
            align-items: center;
            margin-bottom: 16px;
        }

        .report-toolbar input {
            min-width: 240px;
            padding: 10px 14px;
            border: 1px solid #d9e2f2;
            border-radius: 10px;
            outline: none;
        }

        .report-toolbar input:focus {
            border-color: #3c91e6;
            box-shadow: 0 0 0 3px rgba(60, 145, 230, 0.12);
        }

    </style>
</head>
<body>
    <!-- SIDEBAR -->
    <section id="sidebar">
        <a href="#" class="brand">
            <i class='bx bxs-business'></i>
            <span class="text">JDO Garments</span>
        </a>
        <ul class="side-menu top">
            <li>
                <a href="index.php">
                    <i class='bx bxs-dashboard'></i>
                    <span class="text">Dashboard</span>
                </a>
            </li>
            <li>
                <a href="attendance.php">
                    <i class='bx bx-calendar'></i>
                    <span class="text">Attendance</span>
                </a>
            </li>
            <li>
                <a href="employees.php">
                    <i class='bx bx-group'></i>
                    <span class="text">Employees</span>
                </a>
            </li>
            <li>
				<a href="payroll.php">
					<i class='bx bx-money'></i>
					<span class="text">Payroll</span>
				</a>
			</li>
            <li class="active">
                <a href="report.php">
                    <i class='bx bx-file'></i>
                    <span class="text">Report</span>
                </a>
            </li>
            <li>
                <a href="job_order.php">
                    <i class='bx bx-briefcase-alt'></i>
                    <span class="text">Job Order</span>
                </a>
            </li>
        </ul>
        <ul class="side-menu">
            <li>
                <a href="settings.php">
                    <i class='bx bxs-cog'></i>
                    <span class="text">Settings</span>
                </a>
            </li>
            <li>
                <a href="../login/logout.php" class="logout">
                    <i class='bx bxs-log-out-circle'></i>
                    <span class="text">Logout</span>
                </a>
            </li>
        </ul>
    </section>
    <!-- SIDEBAR -->

    <!-- CONTENT -->
    <section id="content">
        <!-- NAVBAR -->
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
                <img src="user.png">
            </a>
        </nav>
        <!-- NAVBAR -->

        <!-- MAIN -->
        <main>
            <div class="head-title">
                <div class="left">
                    <h1>Report</h1>
                    <ul class="breadcrumb">
                        <li>
                            <a href="#">Report</a>
                        </li>
                        <li><i class='bx bx-chevron-right'></i></li>
                        <li>
                            <a class="active" href="#">Home</a>
                        </li>
                    </ul>
                </div>
            </div>

            <div class="container">
                <h2>Employee Report</h2>
                <div class="report-toolbar">
                    <input type="text" id="reportSearch" placeholder="Search employee or operation...">
                </div>
                <table>
                    <thead>
                        <tr>
                            <th>Employee Name</th>
                            <th>Operation</th>
                            <th>Day 1</th>
                            <th>Day 2</th>
                            <th>Day 3</th>
                            <th>Day 4</th>
                            <th>Day 5</th>
                            <th>Day 6</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        while ($employee = mysqli_fetch_assoc($employee_result)) {
                            echo "<tr>
                                <td>{$employee['name']}</td>
                                <td>{$employee['operation']}</td>
                                <td><button onclick='openReportModal(\"day1\", {$employee['id']}, \"{$employee['name']}\", \"{$employee['operation']}\")'>Add</button></td>
                                <td><button onclick='openReportModal(\"day2\", {$employee['id']}, \"{$employee['name']}\", \"{$employee['operation']}\")'>Add</button></td>
                                <td><button onclick='openReportModal(\"day3\", {$employee['id']}, \"{$employee['name']}\", \"{$employee['operation']}\")'>Add</button></td>
                                <td><button onclick='openReportModal(\"day4\", {$employee['id']}, \"{$employee['name']}\", \"{$employee['operation']}\")'>Add</button></td>
                                <td><button onclick='openReportModal(\"day5\", {$employee['id']}, \"{$employee['name']}\", \"{$employee['operation']}\")'>Add</button></td>
                                <td><button onclick='openReportModal(\"day6\", {$employee['id']}, \"{$employee['name']}\", \"{$employee['operation']}\")'>Add</button></td>
                            </tr>";
                        }
                        ?>
                    </tbody>
                </table>
            </div>
        </main>
    </section>
    <!-- CONTENT -->

    <!-- Report Modal -->
    <div id="reportModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeReportModal()">&times;</span>
            <h2>Report for <span id="modalEmployeeName"></span></h2>
            <form id="reportForm" method="POST" action="save_report.php">
            <input type="hidden" id="modalDay" name="day">
            <input type="hidden" id="modalEmployeeId" name="employee_id">
            <input type="hidden" id="modalOperation" name="operation">

            <label for="cmt">CMT:</label>
            <select id="cmt" name="cmt" required onchange="loadParts()">
                <option value="" disabled selected>Select CMT</option>
                <?php
                foreach ($cmt_tables as $cmt) {
                    echo "<option value='{$cmt}'>{$cmt}</option>";
                }
                ?>
            </select>

            <label for="part">Part:</label>
            <select id="part" name="part" required>
                <option value="" disabled selected>Select Part</option>
            </select>

            <label for="bundle">Bundle:</label>
            <select id="bundle" name="bundle" required>
                <option value="" disabled selected>Select Bundle</option>
            </select>

            <label for="quantity">Quantity:</label>
            <input type="number" id="quantity" name="quantity" min="0" required>

            <label for="price">Price:</label>
            <input type="number" id="price" name="price" step="0.01" readonly>

            <button type="submit">Save</button>
            </form>
        </div>
    </div>

    <script>
        function openReportModal(day, employeeId, employeeName, operation) {
        document.getElementById('modalDay').value = day;
        document.getElementById('modalEmployeeId').value = employeeId;
        document.getElementById('modalEmployeeName').textContent = employeeName;
        document.getElementById('modalOperation').value = operation;

        // Reset selects
        document.getElementById('cmt').value = '';
        document.getElementById('part').innerHTML = '<option value="" disabled selected>Select Part</option>';
        document.getElementById('bundle').innerHTML = '<option value="" disabled selected>Select Bundle</option>';
        document.getElementById('price').value = '';

        document.getElementById('reportModal').style.display = 'block';
        }

        function closeReportModal() {
        document.getElementById('reportModal').style.display = 'none';
        }

        function loadParts() {
        const cmt = document.getElementById('cmt').value;
        const operation = document.getElementById('modalOperation').value;

        fetch(`get_parts.php?cmt=${cmt}&operation=${encodeURIComponent(operation)}`)
            .then(res => res.json())
            .then(data => {
            const partSelect = document.getElementById('part');
            const bundleSelect = document.getElementById('bundle');
            const priceInput = document.getElementById('price');

            partSelect.innerHTML = '<option value="" disabled selected>Select Part</option>';
            bundleSelect.innerHTML = '<option value="" disabled selected>Select Bundle</option>';
            priceInput.value = '';

            data.parts.forEach(part => {
                const opt = document.createElement('option');
                opt.value = part.part_name;
                opt.textContent = part.part_name;
                opt.dataset.price = part.price;
                partSelect.appendChild(opt);
            });

            data.bundles.forEach(b => {
                const opt = document.createElement('option');
                opt.value = b;
                opt.textContent = `Bundle ${b}`;
                bundleSelect.appendChild(opt);
            });
            });
        }

        document.getElementById('part').addEventListener('change', function () {
        const selected = this.options[this.selectedIndex];
        document.getElementById('price').value = selected.dataset.price || '';
        });
        function validateQuantity(part, bundle, quantity, cmt) {
            fetch(`get_bundle_quantity.php?cmt=${cmt}&part=${part}&bundle=${bundle}`)
                .then(res => res.json())
                .then(data => {
                    const maxQuantity = parseInt(data.max);
                    if (quantity > maxQuantity) {
                        alert(`Exceeded bundle limit! Max for this bundle is ${maxQuantity}`);
                        document.getElementById('quantity').value = maxQuantity;
                    }
                });
        }
        document.getElementById('quantity').addEventListener('input', function () {
            const quantity = parseInt(this.value);
            const part = document.getElementById('part').value;
            const bundle = document.getElementById('bundle').value;
            const cmt = document.getElementById('cmt').value;

            if (part && bundle && cmt && quantity > 0) {
                validateQuantity(part, bundle, quantity, cmt);
            }
        });

        const reportSearch = document.getElementById('reportSearch');
        reportSearch?.addEventListener('input', function () {
            const value = this.value.toLowerCase().trim();
            document.querySelectorAll('tbody tr').forEach(row => {
                const text = row.textContent.toLowerCase();
                row.style.display = text.includes(value) ? '' : 'none';
            });
        });

        </script>

    <script src="script.js"></script>
</body>
</html>