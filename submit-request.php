<?php
// Start a session
session_start();

// Include the database connection file
include_once 'db_connect.php';

// Check if the user is logged in and their role is 'Employee'
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'Employee') {
    header("Location: login.php");
    exit();
}

// Get the logged-in user's ID, full name, and department ID from the session
$user_id = $_SESSION['user_id'];
$full_name = $_SESSION['full_name'];
$department_id = $_SESSION['department_id'];

// Check for and unset success message from the session
$success_message = isset($_SESSION['success_message']) ? $_SESSION['success_message'] : null;
unset($_SESSION['success_message']);

$error_message = null;

// Generate a CSRF token if one doesn't exist
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Connect to the database
$conn = connection();

// Fetch all expense accounts for the form dropdown
$sql_accounts = "SELECT id, account_name FROM chart_of_accounts WHERE account_type = 'Expense'";
$stmt_accounts = $conn->prepare($sql_accounts);
$stmt_accounts->execute();
$result_accounts = $stmt_accounts->get_result();
$expense_accounts = [];
while ($row = $result_accounts->fetch_assoc()) {
    $expense_accounts[] = $row;
}
$stmt_accounts->close();

// Get the department name from the database based on the department_id
$department_name = "N/A";
if ($department_id) {
    $sql_dept = "SELECT name FROM departments WHERE id = ?";
    $stmt_dept = $conn->prepare($sql_dept);
    $stmt_dept->bind_param("i", $department_id);
    $stmt_dept->execute();
    $result_dept = $stmt_dept->get_result();
    if ($result_dept->num_rows > 0) {
        $dept_row = $result_dept->fetch_assoc();
        $department_name = $dept_row['name'];
    }
    $stmt_dept->close();
}

// Check if the form was submitted
if ($_SERVER["REQUEST_METHOD"] == "POST") {

    // CSRF Token Validation
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $error_message = "Invalid request. Please try again.";
        // Force a new token to be generated on the next load
        unset($_SESSION['csrf_token']);
    } else {
        // CSRF token is valid, proceed with form processing
        // Get form data
        $request_type = $_POST['request_type'];
        $amount = $_POST['amount'];
        $description = $_POST['description'];
        $expense_account_id = $_POST['expense_account'];
        
        // Handle file upload
        $attachment_path = null;
        if (isset($_FILES['attachment']) && $_FILES['attachment']['error'] == 0) {
            $upload_dir = 'uploads/';
            
            // Server-side File Type Validation
            $allowed_mime_types = ['image/jpeg', 'image/png', 'application/pdf'];
            $file_mime_type = mime_content_type($_FILES['attachment']['tmp_name']);
            
            if (!in_array($file_mime_type, $allowed_mime_types)) {
                $error_message = "Invalid file type. Only JPEG, PNG, and PDF files are allowed.";
            } else {
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0755, true);
                }
                $file_name = uniqid() . '-' . basename($_FILES['attachment']['name']);
                $attachment_path = $upload_dir . $file_name;

                if (!move_uploaded_file($_FILES['attachment']['tmp_name'], $attachment_path)) {
                    $error_message = "Failed to upload file. Please try again.";
                }
            }
        }
        
        if (empty($error_message)) {
            // Prepare SQL statement to insert the request
            $sql = "INSERT INTO requests (user_id, request_type, amount, description, department_id, attachment_path, status, expense_account_id) VALUES (?, ?, ?, ?, ?, ?, 'Pending', ?)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("isdsisi", $user_id, $request_type, $amount, $description, $department_id, $attachment_path, $expense_account_id);

            if ($stmt->execute()) {
                // Get the ID of the newly inserted request
                $request_id = $stmt->insert_id;

                // Create a notification for the Accountant role
                $notification_message = "A new financial request (ID: " . $request_id . ") has been submitted by " . $_SESSION['full_name'] . ".";
                $notification_sql = "INSERT INTO notifications (message, recipient_role, is_read) VALUES (?, ?, 0)";
                $notification_stmt = $conn->prepare($notification_sql);
                $recipient_role = "Accountant";
                $notification_stmt->bind_param("ss", $notification_message, $recipient_role);
                $notification_stmt->execute();
                $notification_stmt->close();
                
                $_SESSION['success_message'] = "Your financial request has been submitted successfully!";
                header("Location: submit-request.php");
                exit();
            } else {
                $error_message = "Error: " . $stmt->error;
            }
            $stmt->close();
        }
    }
}
$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Submit Request - HFMS</title>
    <link rel="stylesheet" href="./css/dashboard.css" />
</head>
<body>
    <header class="top-header">
        <div class="logo-container">
            <img src="./images/bcp-logo.png" alt="BCP Logo" class="logo" />
            <h1>HFMS</h1>
        </div>
        <div class="user-info-container">
            <div class="notification-icon" id="notification-icon">
                <span class="bell-icon">&#128276;</span>
                <span class="notification-count" id="notification-count">0</span>
            </div>
            <div class="notifications-dropdown" id="notifications-dropdown">
                <div class="notifications-header">
                    <h4>Notifications</h4>
                    <a href="#" id="mark-all-read">Mark all as read</a>
                </div>
                <ul id="notification-list">
                    </ul>
            </div>
            <div class="profile-dropdown" id="profile-dropdown">
                <div class="profile-info">
                    <span class="profile-name">Hi, <?php echo htmlspecialchars($full_name); ?>!</span>
                    <span class="profile-icon">&#9660;</span>
                </div>
                <div class="dropdown-menu">
                    <a href="#" class="dropdown-item">Settings</a>
                    <a href="logout.php" class="dropdown-item">Log Out</a>
                </div>
            </div>
        </div>
    </header>

    <div class="dashboard-container">
        <aside class="sidebar">
            <a href="employee-dashboard.php">
                <span class="icon">&#9782;</span> Dashboard
            </a>
            <a href="submit-request.php" class="active">
                <span class="icon">&#10148;</span> Submit Request
            </a>
        </aside>

        <main class="main-content">
            <div class="submit-request-card card">
                <h2>Submit New Financial Request</h2>
                <?php if (!empty($success_message)): ?>
                    <div id="success-message" class="success-message">
                        <?php echo htmlspecialchars($success_message); ?>
                    </div>
                <?php endif; ?>
                <?php if (!empty($error_message)): ?>
                    <div id="error-message" class="error-message">
                        <?php echo htmlspecialchars($error_message); ?>
                    </div>
                <?php endif; ?>

                <form id="request-form" action="submit-request.php" method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                    <div class="form-group">
                        <label for="request_type">Request Type</label>
                        <select id="request_type" name="request_type" required>
                            <option value="">Select a request type</option>
                            <option value="Reimbursement">Reimbursement</option>
                            <option value="Cash Advance">Cash Advance</option>
                            <option value="Petty Cash">Petty Cash</option>
                            <option value="Stipend">Stipend</option>
                            <option value="Purchase Request">Purchase Request</option>
                            <option value="Travel Request">Travel Request</option>
                            <option value="General Request">General Request</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="department">Department</label>
                        <input type="text" id="department" name="department" value="<?php echo htmlspecialchars($department_name); ?>" readonly>
                    </div>
                    <div class="form-group">
                        <label for="amount">Amount</label>
                        <input type="number" id="amount" name="amount" placeholder="e.g., 5000.00" step="0.01" required>
                    </div>
                    <div class="form-group">
                        <label for="expense_account">Expense Account</label>
                        <select id="expense_account" name="expense_account" required>
                            <option value="">Select an expense account</option>
                            <?php foreach ($expense_accounts as $account): ?>
                                <option value="<?php echo htmlspecialchars($account['id']); ?>">
                                    <?php echo htmlspecialchars($account['account_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="description">Description</label>
                        <textarea id="description" name="description" rows="5" placeholder="Provide a brief description of the request." required></textarea>
                    </div>
                    <div class="form-group">
                        <label for="attachment">Attachment (e.g., Receipt)</label>
                        <input type="file" id="attachment" name="attachment">
                    </div>
                    <button type="submit" class="submit-button">Submit Request</button>
                    <a href="employee-dashboard.php" class="back-button">Cancel</a>
                </form>
            </div>
        </main>
    </div>
    <script src="./js/dashboard.js"></script>
</body>
</html>