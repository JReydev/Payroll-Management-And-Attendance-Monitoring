<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
include 'db/conn.php';
include 'db/checker.php';

$user_id = $_SESSION['user_id'];
$query = "SELECT username FROM account WHERE account_id = ?";
$stmt = $conn->prepare($query);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();
$username = $user['username'];

$filter = isset($_GET['filter']) ? $_GET['filter'] : '';

// Build query based on filter
switch ($filter) {
    case 'on-time':
        $query = "SELECT e.id, e.serialnumber, e.name, a.timein, a.timeout, a.status
                  FROM employees e
                  JOIN attendance a ON e.id = a.employee_id
                  WHERE a.timein <= '08:00:00' AND a.checkindate = CURDATE()";
        break;
    case 'late':
        $query = "SELECT e.id, e.serialnumber, e.name, a.timein, a.timeout, a.status
                  FROM employees e
                  JOIN attendance a ON e.id = a.employee_id
                  WHERE a.timein > '08:00:00' AND a.checkindate = CURDATE()";
        break;
    case 'half-day':
        $query = "SELECT e.id, e.serialnumber, e.name, a.timein, a.timeout, a.status
                  FROM employees e
                  JOIN attendance a ON e.id = a.employee_id
                  WHERE a.timein > '08:00:00' AND a.timeout <= '12:00:00' AND a.checkindate = CURDATE()";
        break;
    case 'not-present':
        $query = "SELECT id, serialnumber, name FROM employees
                  WHERE id NOT IN (
                      SELECT employee_id FROM attendance WHERE checkindate = CURDATE()
                  )";
        break;
    default:
        $query = "SELECT e.id, e.serialnumber, e.name, a.timein, a.timeout, a.status
                  FROM employees e
                  LEFT JOIN attendance a ON e.id = a.employee_id AND a.checkindate = CURDATE()";
        break;
}

$result = $conn->query($query);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Attendance View</title>
    <link rel="stylesheet" href="style.css">
    <link href='https://unpkg.com/boxicons@2.0.9/css/boxicons.min.css' rel='stylesheet'>
    <style>
        /* Container Styles */
        .container {
            padding: 20px;
            background-color: #fff;
            border-radius: 8px;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1);
            margin-top: 20px;
            position: relative;
            overflow: hidden;
        }

        .container button {
            background-color: #4CAF50;
            color: white;
            padding: 10px 20px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            margin-bottom: 20px;
        }

        .container button:hover {
            background-color: #45a049;
        }

        /* Table Styles */
        .container table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            background-color: white;
        }

        .container table, th, td {
            border: 1px solid #ddd;
        }

        .container table th,
        .container table td {
            width: 120px;
            min-width: 120px;
            max-width: 120px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            padding: 12px;
            text-align: center;
            border: 1px solid #ddd;
        }

        .container table th {
            background-color: #f2f2f2;
            color: #333;
            font-weight: bold;
            position: sticky;
            top: 0;
            z-index: 1;
        }

        .container table tbody tr:hover {
            background-color: #f5f5f5;
            cursor: pointer;
        }

        /* Modal Styles */
        /* Add additional modal styles if needed for edit actions */

        /* Button Styles */
        button {
            background-color: #4CAF50;
            color: white;
            border: none;
            border-radius: 4px;
            padding: 10px 20px;
            cursor: pointer;
            transition: background-color 0.3s ease, transform 0.2s ease;
            font-size: 16px;
        }

        button:hover {
            background-color: #45a049;
            transform: scale(1.05);
        }

        button:disabled {
            background-color: #ccc;
            cursor: not-allowed;
        }
    </style>
    </style>
</head>
<body>
<section id="sidebar">
    <a href="#" class="brand"><i class='bx bxs-business'></i><span class="text">JDO Garments</span></a>
    <ul class="side-menu top">
        <li><a href="index.php" class="active"><i class='bx bxs-dashboard'></i><span class="text">Dashboard</span></a></li>
        <li><a href="attendance.php"><i class='bx bx-calendar'></i><span class="text">Attendance</span></a></li>
        <li><a href="employees.php"><i class='bx bx-group'></i><span class="text">Employees</span></a></li>
        <li><a href="payroll.php"><i class='bx bx-money'></i><span class="text">Payroll</span></a></li>
        <li><a href="report.php"><i class='bx bx-file'></i><span class="text">Report</span></a></li>
        <li><a href="job_order.php"><i class='bx bx-briefcase-alt'></i><span class="text">Job Order</span></a></li>
    </ul>
    <ul class="side-menu">
        <li><a href="settings.php"><i class='bx bxs-cog'></i><span class="text">Settings</span></a></li>
        <li><a href="../login/logout.php" class="logout"><i class='bx bxs-log-out-circle'></i><span class="text">Logout</span></a></li>
    </ul>
</section>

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
        <a href="#" class="profile"><img src="user.png"></a>
    </nav>

    <main>
        <div class="head-title">
            <div class="left">
                <h1>Employee Attendance: <?php echo ucfirst($filter); ?></h1>
                <ul class="breadcrumb">
                    <li><a href="index.php">Dashboard</a></li>
                    <li><i class='bx bx-chevron-right'></i></li>
                    <li><a href="attendance.php">Attendance</a></li>
                    <li><i class='bx bx-chevron-right'></i></li>
                    <li><a class="active" href="attendance_view.php"><?php echo ucfirst($filter); ?></a></li>
                </ul>
            </div>
        </div>

        <div class="container">
            <table>
                <thead>
                <tr>
                    <th>Employee No.</th>
                    <th>Name</th>
                    <th>Time In</th>
                    <th>Time Out</th>
                    <th>Status</th>
                </tr>
                </thead>
                <tbody>
                <?php if ($result && $result->num_rows > 0): ?>
                    <?php while ($row = $result->fetch_assoc()): ?>
                        <tr>
                            <td><?php echo $row['serialnumber']; ?></td>
                            <td><?php echo $row['name']; ?></td>
                            <td><?php echo $row['timein'] ?? '-'; ?></td>
                            <td><?php echo $row['timeout'] ?? '-'; ?></td>
                            <td>
                                <?php
                                if ($filter === 'not-present') {
                                    echo 'Not Present';
                                } else {
                                    echo $row['status'] ?? 'N/A';
                                }
                                ?>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr><td colspan="5">No data available for this filter.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </main>
</section>

<script src="script.js"></script>
</body>
</html>
