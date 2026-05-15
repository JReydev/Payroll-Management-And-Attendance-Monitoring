# Payroll Management and Attendance Monitoring System

A PHP-based payroll, attendance, and job-order management system built for local deployment with XAMPP / WAMP. The application includes employee management, biometric attendance integration, payroll generation, job order tracking, leave requests, and reporting.

## Features

- User authentication with admin and secretary roles
- Employee records management
- Payroll generation and payslip emailing
- Attendance tracking with biometric support
- Job order and part management
- Leave requests and activity logs
- Export and reporting tools
- System settings, notifications, and data migration support

## Project Structure

- `landing.php` - public landing page
- `login/` - authentication and signup pages
- `dashboard/` - main application interface and submodules
- `dashboard/db/` - database connection and utilities
- `dashboard/employees/` - employee operations and attendance integration
- `dashboard/job_order/` - job order CRUD and part management
- `phpmailer/` - PHPMailer library for email delivery
- `job.sql` - database schema and seed data

## Requirements

- PHP 8.x
- MySQL / MariaDB
- Apache (XAMPP / WAMP)
- Web browser

## Installation

1. Copy the project into your web server document root, for example `C:\xampp\htdocs\Payroll-Management-And-Attendance-Monitoring`.
2. Start Apache and MySQL services.
3. Import the database:
   - Open phpMyAdmin or MySQL CLI
   - Create a database named `job`
   - Import `job.sql`
4. Verify database credentials in `dashboard/db/conn.php`.
5. Access the app in your browser at:
   - `http://localhost/Payroll-Management-And-Attendance-Monitoring/login/login.php`

## Configuration

- Database connection is configured in `dashboard/db/conn.php`.
- PHPMailer is included under `phpmailer/` for sending emails.
- Modify CSS and JavaScript files in `dashboard/` and `login/` as needed.

## Notes

- The default database name is `job`.
- Admin and secretary users can be seeded by importing `job.sql`.
- For biometric attendance integration, review `dashboard/employees/biometricattendance/`.

## License

This project does not include an explicit license. Use and modify as needed for local or internal deployments.

<img width="1919" height="952" alt="image" src="https://github.com/user-attachments/assets/a80698a2-9080-40ca-b016-9931532be5d0" />
<img width="1919" height="941" alt="image" src="https://github.com/user-attachments/assets/6119f935-57c0-4514-be0c-1c65c07dfecf" />
<img width="1919" height="942" alt="image" src="https://github.com/user-attachments/assets/dd3b4bd8-3e2e-4ed7-9d22-4954ad8eefe4" />
<img width="1918" height="946" alt="image" src="https://github.com/user-attachments/assets/ebbf147c-5150-4ffa-8e89-0f01b66f0fbd" />




