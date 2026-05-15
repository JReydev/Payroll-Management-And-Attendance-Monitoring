<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require '../phpmailer/src/Exception.php';
require '../phpmailer/src/PHPMailer.php';
require '../phpmailer/src/SMTP.php';

include 'db/conn.php';
include 'db/system_utils.php';

$query = "SELECT * FROM employees WHERE email IS NOT NULL AND email != ''";
$result = $conn->query($query);
$sentCount = 0;

while ($employee = $result->fetch_assoc()) {
    $employee_id = $employee['id'];
    $name = $employee['name'];
    $operation = $employee['operation'];
    $email = $employee['email'];
    $secondary = $employee['secondary'];

    // Get salary and deduction
    $stmt = $conn->prepare("
        SELECT 
            COALESCE(SUM(r.salary), 0) AS gross,
            COALESCE(SUM(r.salary), 0) - 
            COALESCE((SELECT SUM(amount) FROM cash_advance WHERE employee_id = ?), 0) AS net
        FROM report r
        WHERE r.employee_id = ?
    ");
    $stmt->bind_param("ii", $employee_id, $employee_id);
    $stmt->execute();
    $res = $stmt->get_result()->fetch_assoc();

    $gross = $res['gross'];
    $net = $res['net'];
    $deduction = $gross - $net;

    // Send Email
    if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $mail = new PHPMailer(true);

        try {
            $mail->isSMTP();
            $mail->Host       = 'smtp.gmail.com';
            $mail->SMTPAuth   = true;
            $mail->Username   = 'oooosusano20@gmail.com';
            $mail->Password   = 'zmsi gcym ahaz jpfe';
            $mail->SMTPSecure = 'tls';
            $mail->Port       = 587;

            $mail->setFrom('oooosusano20@gmail.com', 'JDO Garments');
            $mail->addAddress($email, $name);
            $mail->isHTML(true);
            $mail->Subject = 'Your Payslip - JDO Garments';

            $mail->Body = "
                <h2 style='text-align: center;'>JDO Garments</h2>
                <p><strong>Employee Name:</strong> $name</p>
                <p><strong>Operation:</strong> $operation, $secondary</p>
                <p><strong>Total Gross Pay:</strong> ₱" . number_format($gross, 2) . "</p>
                <p><strong>Deduction:</strong> ₱" . number_format($deduction, 2) . "</p>
                <hr>
                <p><strong>Total Net Pay:</strong> ₱" . number_format($net, 2) . "</p>
            ";

            $mail->send();
            $sentCount++;

        } catch (Exception $e) {
            echo "<script>alert('Failed to send to $email: {$mail->ErrorInfo}');</script>";
        }
    }
}

if ($sentCount > 0) {
    notifyAdminAndSecretary($conn, 'payslip', 'Payslips Sent', 'Payslips were sent to ' . $sentCount . ' employee(s).');
}

logActivity($conn, null, 'generate', 'payslip_batch', null, 'Generated and sent batch payslips for all employees.');

echo "<script>alert('Payslips sent to all employees!'); window.location='payroll.php';</script>";
?>
