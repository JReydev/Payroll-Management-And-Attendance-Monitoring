<?php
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

function generateEmployeeNumber($conn) {
    // Get the last employee's serial number
    $result = $conn->query("SELECT serialnumber FROM employees ORDER BY serialnumber DESC LIMIT 1");
    $row = $result->fetch_assoc();
    
    // If there's no employee yet, start from 1000
    if (!$row) {
        return 1000;  // Starting employee number
    } else {
        return $row['serialnumber'] + 1;  // Increment the last employee number
    }
    
}

$employeeNumber = generateEmployeeNumber($conn);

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
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
     
    <title>JDO - Employees</title>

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
            <li class="active">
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
            <li>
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
                    <h1>Employees</h1>
                    <ul class="breadcrumb">
                        <li>
                            <a href="#">Employees</a>
                        </li>
                        <li><i class='bx bx-chevron-right'></i></li>
                        <li>
                            <a class="active" href="#">List</a>
                        </li>
                    </ul>
                </div>
            </div>

            <!-- Employee Table -->
            <div class="container">
                <button id="addEmployeeButton">+ Add Employee</button>
                <div id="addEmployeeModal" class="modal">
                    <div class="modal-content">
                        <span class="close" data-modal="addEmployeeModal">&times;</span>
                        <h2>Add New Employee</h2>
                        <form id="addEmployeeForm">
                            <label for="sNO">Employee No.:</label>
                            <input type="tel" id="sno" name="sno" value="<?php echo $employeeNumber; ?>" required readonly>

                            <label for="name">Name:</label>
                            <input type="text" id="name" name="name" placeholder="Enter full name" 
                                oninput="this.value = this.value.replace(/[^a-zA-Z\s]/g, '')" 
                                pattern="[A-Za-z\s]+" required>

                            <label for="operation">Operation:</label>
                            <select id="operation" name="operation" required>
                                <option value="">Select Primary Operation</option>
                                <option value="side seam">Side Seam</option>
                                <option value="bartack">Bartack</option>
                                <option value="button hole">Button Hole</option>
                                <option value="waist ban">Waist Ban</option>
                                <option value="hem leg">Hem Leg</option>
                                <option value="loops">Loops</option>
                                <option value="back pocket">Back Pocket</option>
                                <option value="FOA">FOA</option>
                                <option value="inseam">Inseam</option>
                                <option value="marking">Marking</option>
                                <option value="Quality Control">Quality Control</option>
                            </select>

                            <label for="email">Email:</label>
                            <input type="email" id="email" name="email" placeholder="Enter Gmail only (e.g. user@gmail.com)" 
                                pattern="^[a-zA-Z0-9._%+-]+@gmail\.com$" required>

                            <label for="phone">Phone:</label>
                            <input type="tel" id="phone" name="phone" placeholder="Enter 11-digit number only" 
                                maxlength="11" minlength="11" 
                                oninput="this.value = this.value.replace(/[^0-9]/g, '')" 
                                pattern="[0-9]{11}" required>

                            <label for="date_hired">Date Hired:</label>
                            <input type="date" id="date_hired" name="date_hired" required>

                            <label for="secondary">Secondary Operation:</label>
                            <select id="secondary" name="secondary_operation">
                                <option value="">Select Secondary Operation</option>
                                <option value="side seam">Side Seam</option>
                                <option value="bartack">Bartack</option>
                                <option value="button hole">Button Hole</option>
                                <option value="waist ban">Waist Ban</option>
                                <option value="hem leg">Hem Leg</option>
                                <option value="loops">Loops</option>
                                <option value="back pocket">Back Pocket</option>
                                <option value="FOA">FOA</option>
                                <option value="inseam">Inseam</option>
                                <option value="marking">Marking</option>
                                <option value="Quality Control">Quality Control</option>
                            </select>

                            <button type="submit">Add Employee</button>
                        </form>
                    </div>
                </div>

                <div id="editEmployeeModal" class="modal">
                    <div class="modal-content">
                        <span class="close" data-modal="editEmployeeModal">&times;</span>
                        <h2>Edit Employee</h2>
                        <form id="editEmployeeForm">
                            <input type="hidden" id="id" name="id">

                            <label for="editSno">Employee No.:</label>
                            <input type="tel" id="editSno" name="sno" value="<?php echo $employeeNumber; ?>" placeholder="Auto-generated" required readonly>

                            <label for="editName">Name:</label>
                            <input type="text" id="editName" name="name" placeholder="Enter full name"
                                oninput="this.value = this.value.replace(/[^a-zA-Z\s]/g, '')"
                                pattern="[A-Za-z\s]+" required>

                            <label for="editOperation">Operation:</label>
                            <select id="editOperation" name="operation" required>
                                <option value="">Select Primary Operation</option>
                                <option value="side seam">Side Seam</option>
                                <option value="bartack">Bartack</option>
                                <option value="button hole">Button Hole</option>
                                <option value="waist ban">Waist Ban</option>
                                <option value="hem leg">Hem Leg</option>
                                <option value="loops">Loops</option>
                                <option value="back pocket">Back Pocket</option>
                                <option value="FOA">FOA</option>
                                <option value="inseam">Inseam</option>
                                <option value="marking">Marking</option>
                                <option value="Quality Control">Quality Control</option>
                            </select>

                            <label for="editEmail">Email:</label>
                            <input type="email" id="editEmail" name="email" placeholder="Enter Gmail only (e.g. user@gmail.com)"
                                pattern="^[a-zA-Z0-9._%+-]+@gmail\.com$" required>

                            <label for="editPhone">Phone:</label>
                            <input type="tel" id="editPhone" name="phone" placeholder="Enter 11-digit number only"
                                maxlength="11" minlength="11"
                                oninput="this.value = this.value.replace(/[^0-9]/g, '')"
                                pattern="[0-9]{11}" required>

                            <label for="editDateHired">Date Hired:</label>
                            <input type="date" id="editDateHired" name="date_hired" required>

                            <label for="editSecondaryOperation">Secondary Operation:</label>
                            <select id="editSecondaryOperation" name="secondary_operation">
                                <option value="">Select Secondary Operation</option>
                                <option value="side seam">Side Seam</option>
                                <option value="bartack">Bartack</option>
                                <option value="button hole">Button Hole</option>
                                <option value="waist ban">Waist Ban</option>
                                <option value="hem leg">Hem Leg</option>
                                <option value="loops">Loops</option>
                                <option value="back pocket">Back Pocket</option>
                                <option value="FOA">FOA</option>
                                <option value="inseam">Inseam</option>
                                <option value="marking">Marking</option>
                                <option value="Quality Control">Quality Control</option>
                            </select>

                            <button type="submit">Update Employee</button>
                        </form>
                    </div>
                </div>

                <table>
                    <thead>
                        <tr>
                            <th>Employee No.</th>
                            <th>Name</th>
                            <th>Operation</th>
                            <th>Email</th>
                            <th>Phone</th>
                            <th>Date Hired</th>
                            <th>Secondary</th>
                        </tr>
                    </thead>
                    <tbody id="employeeTableBody">
                    </tbody>
                </table>

                <div class="action-buttons">
                    <button id="editButton" disabled>Edit</button>
                    <button id="deleteButton" disabled>Delete</button>
                </div>
            </div>
        </main>
        <!-- MAIN -->

    </section>
    <!-- CONTENT -->
    <script src="employees/highlight.js"></script>
    <!--<script src ="employees/script.js"></script>-->
    <script src="script.js"></script>
</body>

</html>