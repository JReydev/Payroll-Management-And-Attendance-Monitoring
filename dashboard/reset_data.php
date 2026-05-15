<?php
include 'db/conn.php';  // Include the database connection
include 'db/checker.php';  // Include your authentication checker (for admin verification)

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reset']) && $role === 'admin') {
    // Initialize a success flag
    $success = true;

    $start_date = date('Y-m-d', strtotime('monday this week'));
    $end_date = date('Y-m-d', strtotime('saturday this week')); 

    // // Calculate the previous week's start (Monday) and end (Saturday)
    // $start_date = date('Y-m-d', strtotime('monday last week'));
    // $end_date = date('Y-m-d', strtotime('saturday last week'));

    // Disable foreign key checks temporarily
    $disable_fk_checks_query = "SET FOREIGN_KEY_CHECKS = 0;";
    if (!mysqli_query($conn, $disable_fk_checks_query)) {
        echo "Error disabling foreign key checks: " . mysqli_error($conn);
        $success = false;
    }

    // Archive data before deleting
    $archive_report_query = "INSERT INTO report_backup (employee_id, day, cmt, part, bundle, quantity, price, salary, date)
                             SELECT employee_id, day, cmt, part, bundle, quantity, price, salary, date
                             FROM report WHERE date BETWEEN '$start_date' AND '$end_date'";

    $archive_cash_advance_query = "INSERT INTO cash_advance_backup (employee_id, amount, date_time, date, reason)
                                   SELECT employee_id, amount, date_time, date, reason
                                   FROM cash_advance WHERE date BETWEEN '$start_date' AND '$end_date'";

    // Execute archiving queries
    if (!mysqli_query($conn, $archive_report_query)) {
        echo "Error archiving report data: " . mysqli_error($conn);
        $success = false;
    }
    if (!mysqli_query($conn, $archive_cash_advance_query)) {
        echo "Error archiving cash advance data: " . mysqli_error($conn);
        $success = false;
    }

    // Delete previous week's data from report, cash advance, and payroll tables
    $delete_report_query = "DELETE FROM report WHERE date BETWEEN '$start_date' AND '$end_date'";
    $delete_cash_advance_query = "DELETE FROM cash_advance WHERE date BETWEEN '$start_date' AND '$end_date'";
    $delete_payroll_query = "DELETE FROM payroll WHERE period_start_date = '$start_date' AND period_end_date = '$end_date'";

    if (!mysqli_query($conn, $delete_report_query)) {
        echo "Error deleting report data: " . mysqli_error($conn);
        $success = false;
    }
    if (!mysqli_query($conn, $delete_cash_advance_query)) {
        echo "Error deleting cash advance data: " . mysqli_error($conn);
        $success = false;
    }
    if (!mysqli_query($conn, $delete_payroll_query)) {
        echo "Error deleting payroll data: " . mysqli_error($conn);
        $success = false;
    }

    // Recalculate payroll based on report data and insert into payroll table
    $insert_new_payroll_query = "INSERT INTO payroll (employee_id, total_quantity, gross_pay, period_start_date, period_end_date)
                                 SELECT employee_id, SUM(quantity), SUM(salary), '$start_date', '$end_date'
                                 FROM report WHERE date BETWEEN '$start_date' AND '$end_date'
                                 GROUP BY employee_id";

    if (!mysqli_query($conn, $insert_new_payroll_query)) {
        echo "Error inserting new payroll data: " . mysqli_error($conn);
        $success = false;
    }

    // Re-enable foreign key checks
    $enable_fk_checks_query = "SET FOREIGN_KEY_CHECKS = 1;";
    if (!mysqli_query($conn, $enable_fk_checks_query)) {
        echo "Error re-enabling foreign key checks: " . mysqli_error($conn);
        $success = false;
    }

    // Only show success alert if all operations were successful
    if ($success) {
        echo "<script>alert('Payroll and related data have been successfully reset and recalculated!'); window.location.href='payroll.php';</script>";
    } else {
        echo "<script>alert('There was an error processing the reset. Please check the logs for details.'); window.location.href='payroll.php';</script>";
    }
}
?>
