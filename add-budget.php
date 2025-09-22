<?php
session_start();
include_once 'db_connect.php';

// Check if the user is logged in and is an Accountant
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'Accountant') {
    header("Location: login.php");
    exit();
}

$conn = connection();
$full_name = $_SESSION['full_name'];
$message = '';

// Check if form is submitted
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $department_id = $_POST['department_id'];
    $allocated_amount = $_POST['allocated_amount'];
    $fiscal_year = $_POST['fiscal_year'];

    // Prepare and bind SQL statement
    $stmt = $conn->prepare("INSERT INTO budgets (department_id, allocated_amount, fiscal_year) VALUES (?, ?, ?)");
    $stmt->bind_param("ids", $department_id, $allocated_amount, $fiscal_year);

    if ($stmt->execute()) {
        $message = "New budget record added successfully!";
        // You might want to redirect back to the budget-management page
        header("Location: budget-management.php?status=success&message=" . urlencode($message));
        exit();
    } else {
        $message = "Error: " . $stmt->error;
    }

    $stmt->close();
}

// Fetch all departments to populate the dropdown
$departments = [];
$sql_departments = "SELECT id, name FROM departments ORDER BY name";
$result_departments = $conn->query($sql_departments);
if ($result_departments) {
    while ($row = $result_departments->fetch_assoc()) {
        $departments[] = $row;
    }
}
$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add Budget - HFMS</title>
    <link rel="stylesheet" href="./css/dashboard.css">
    <style>
        .add-budget-form {
            max-width: 600px;
            margin: 20px auto;
            padding: 20px;
            background-color: #f9f9f9;
            border-radius: 8px;
            box-shadow: 0 0 10px rgba(0, 0, 0, 0.1);
        }
        .add-budget-form h2 {
            text-align: center;
            color: #333;
        }
        .form-group {
            margin-bottom: 15px;
        }
        .form-group label {
            display: block;
            margin-bottom: 5px;
            font-weight: bold;
        }
        .form-group select,
        .form-group input {
            width: 100%;
            padding: 10px;
            border: 1px solid #ccc;
            border-radius: 4px;
            box-sizing: border-box;
        }
        .submit-btn {
            display: block;
            width: 100%;
            padding: 10px;
            background-color: #27ae60;
            color: white;
            border: none;
            border-radius: 4px;
            font-size: 16px;
            cursor: pointer;
        }
        .submit-btn:hover {
            background-color: #229a50;
        }
        .message {
            margin-top: 15px;
            text-align: center;
            font-weight: bold;
        }
        .success {
            color: #27ae60;
        }
        .error {
            color: #c0392b;
        }
    </style>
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
                <ul id="notification-list"></ul>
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
            <a href="accountant-dashboard.php">
                <span class="icon">&#9782;</span> Dashboard
            </a>
            <a href="requests.php">
                <span class="icon">&#128196;</span> Requests
            </a>
            <a href="budget-management.php" class="active">
                <span class="icon">&#128176;</span> Budget Management
            </a>
            <a href="#">
                <span class="icon">&#128179;</span> Disbursement
            </a>
            <a href="#">
                <span class="icon">&#128184;</span> Collection
            </a>
            <a href="#">
                <span class="icon">&#128220;</span> General Ledger
            </a>
            <a href="#">
                <span class="icon">&#128187;</span> AP/AR
            </a>
            <a href="#">
                <span class="icon">&#128202;</span> Reports
            </a>
        </aside>

        <main class="main-content">
            <div class="submit-request-card card add-budget-form">
                <h2>Add New Department Budget</h2>
                <?php if ($message): ?>
                    <div class="message <?php echo strpos($message, 'Error') !== false ? 'error' : 'success'; ?>">
                        <?php echo htmlspecialchars($message); ?>
                    </div>
                <?php endif; ?>
                <form action="add-budget.php" method="POST">
                    <div class="form-group">
                        <label for="department_id">Department:</label>
                        <select id="department_id" name="department_id" required>
                            <option value="">-- Select Department --</option>
                            <?php foreach ($departments as $dept): ?>
                                <option value="<?php echo htmlspecialchars($dept['id']); ?>">
                                    <?php echo htmlspecialchars($dept['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="allocated_amount">Allocated Amount:</label>
                        <input type="number" id="allocated_amount" name="allocated_amount" min="0" step="0.01" required>
                    </div>
                    <div class="form-group">
                        <label for="fiscal_year">Fiscal Year:</label>
                        <input type="number" id="fiscal_year" name="fiscal_year" value="<?php echo date('Y'); ?>" required>
                    </div>
                    <button type="submit" class="submit-btn">Save Budget</button>
                </form>
            </div>
        </main>
    </div>
    <script src="./js/dashboard.js"></script>
</body>
</html>