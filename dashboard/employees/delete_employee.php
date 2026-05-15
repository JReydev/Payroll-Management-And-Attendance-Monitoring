<?php
include '../db/conn.php';
include '../db/checker.php';


if (isset($_POST['id'])) {
    $employeeId = $_POST['id'];

    // Delete the employee
    $sql = "UPDATE employees SET del_fingerid=1 WHERE fingerprint_select=1";
    $stmt = $conn->prepare($sql);

    if ($stmt->execute()) {
        // If the update was successful, now delete the record from the database
        $deleteSql = "DELETE FROM employees WHERE serialnumber = ?";
        $stmtDelete = $conn->prepare($deleteSql);
        $stmtDelete->bind_param("i", $employeeId);

        if ($stmtDelete->execute()) {
            header("Location: ../employees.php");
            exit(); // It's important to exit after a header redirect
        } else {
            echo "<script>alert('Error deleting employee record.'); window.history.back();</script>";
        }

        $stmtDelete->close();
    } else {
        echo "<script>alert('Error deleting employee.'); window.history.back();</script>";
    }

    $stmt->close();
    $conn->close();
}
