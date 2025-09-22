<?php
session_start();
include_once 'db_connect.php';

// Check if the user is logged in and is an Accountant
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'Accountant') {
    header("Location: login.php");
    exit();
}

$full_name = $_SESSION['full_name'];
$conn = connection();

$disbursement = null;
$request = null;
$general_ledger_entry = null;
$error_message = null;

if (isset($_GET['id']) && is_numeric($_GET['id'])) {
    $disbursement_id = intval($_GET['id']);

    // Fetch Disbursement, Request, User, Department, and GL Entry details
    $sql = "
        SELECT
            ds.id AS disbursement_id,
            ds.created_at AS disbursement_date,
            ds.amount,
            ds.status AS disbursement_status,
            r.id AS request_id,
            r.id AS request_number,
            r.description AS request_description,
            r.amount AS request_amount,
            r.status AS request_status,
            r.created_at AS request_date,
            d.name AS department_name,
            u.full_name AS recipient_name,
            gl.id AS gl_id,
            gl.description AS gl_description,
            gl.amount AS gl_amount,
            gl.created_at AS gl_date
        FROM
            disbursements ds
        JOIN
            requests r ON ds.request_id = r.id
        JOIN
            departments d ON r.department_id = d.id
        JOIN
            users u ON r.user_id = u.id
        LEFT JOIN
            general_ledger gl ON gl.source_id = ds.id AND gl.source_document_type = 'Disbursement'
        WHERE
            ds.id = ?;
    ";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        $error_message = "Error preparing statement: " . $conn->error;
    } else {
        $stmt->bind_param("i", $disbursement_id);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $row = $result->fetch_assoc();
            $disbursement = [
                'id' => $row['disbursement_id'],
                'disbursement_date' => $row['disbursement_date'],
                'amount' => $row['amount'],
                'status' => $row['disbursement_status']
            ];
            $request = [
                'id' => $row['request_id'],
                'request_number' => $row['request_number'],
                'description' => $row['request_description'],
                'amount' => $row['request_amount'],
                'status' => $row['request_status'],
                'date_created' => $row['request_date'],
                'department_name' => $row['department_name'],
                'recipient_name' => $row['recipient_name']
            ];
            $general_ledger_entry = [
                'id' => $row['gl_id'],
                'description' => $row['gl_description'],
                'amount' => $row['gl_amount'],
                'date' => $row['gl_date']
            ];
        } else {
            $error_message = "Disbursement not found.";
        }
        $stmt->close();
    }
} else {
    $error_message = "No disbursement ID provided.";
}

mysqli_close($conn);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Disbursement Details - HFMS</title>
    <style>
        :root {
            --primary-color: #004d99;
            --secondary-color: #0073e6;
            --accent-color: #ff9900;
            --background-color: #f4f7f6;
            --surface-color: #ffffff;
            --text-color: #333333;
            --subtle-text-color: #666666;
            --border-color: #e0e0e0;
            --box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            --transition-speed: 0.3s;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: Arial, sans-serif;
        }

        body {
            background-color: var(--background-color);
            color: var(--text-color);
            line-height: 1.6;
        }

        .top-header {
            background-color: var(--surface-color);
            padding: 1rem 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: var(--box-shadow);
        }

        .logo-container {
            display: flex;
            align-items: center;
        }

        .logo {
            height: 40px;
            margin-right: 10px;
        }

        .user-info-container {
            position: relative;
            display: flex;
            align-items: center;
        }

        .notification-icon {
            position: relative;
            cursor: pointer;
            margin-right: 20px;
        }

        .bell-icon {
            font-size: 1.5rem;
            color: var(--subtle-text-color);
        }

        .notification-count {
            position: absolute;
            top: -5px;
            right: -5px;
            background-color: var(--accent-color);
            color: white;
            border-radius: 50%;
            padding: 2px 6px;
            font-size: 0.75rem;
        }

        .notifications-dropdown {
            position: absolute;
            top: 50px;
            right: 0;
            background-color: var(--surface-color);
            border: 1px solid var(--border-color);
            border-radius: 8px;
            box-shadow: var(--box-shadow);
            width: 300px;
            max-height: 400px;
            overflow-y: auto;
            z-index: 1000;
            display: none;
        }

        .notifications-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 10px 15px;
            border-bottom: 1px solid var(--border-color);
        }

        .notifications-header h4 {
            margin: 0;
        }

        #mark-all-read {
            font-size: 0.8rem;
            color: var(--secondary-color);
            text-decoration: none;
        }

        #notification-list {
            list-style: none;
            padding: 0;
        }

        .profile-dropdown {
            position: relative;
            cursor: pointer;
        }

        .profile-info {
            display: flex;
            align-items: center;
        }

        .profile-name {
            margin-right: 10px;
            font-weight: bold;
            color: var(--primary-color);
        }

        .profile-icon {
            font-size: 1rem;
            color: var(--subtle-text-color);
        }

        .dropdown-menu {
            position: absolute;
            top: 40px;
            right: 0;
            background-color: var(--surface-color);
            border: 1px solid var(--border-color);
            border-radius: 8px;
            box-shadow: var(--box-shadow);
            width: 150px;
            z-index: 1000;
            display: none;
            padding: 5px 0;
        }

        .dropdown-menu a {
            display: block;
            padding: 10px 15px;
            text-decoration: none;
            color: var(--text-color);
            transition: background-color var(--transition-speed);
        }

        .dropdown-menu a:hover {
            background-color: var(--background-color);
        }

        .dashboard-container {
            display: flex;
            min-height: calc(100vh - 64px);
        }

        .sidebar {
            width: 250px;
            background-color: var(--surface-color);
            padding: 2rem 1rem;
            box-shadow: var(--box-shadow);
            display: flex;
            flex-direction: column;
        }

        .sidebar a {
            display: flex;
            align-items: center;
            padding: 12px 15px;
            margin-bottom: 10px;
            color: var(--text-color);
            text-decoration: none;
            border-radius: 8px;
            transition: background-color var(--transition-speed);
        }

        .sidebar a:hover,
        .sidebar a.active {
            background-color: var(--primary-color);
            color: white;
        }

        .sidebar .icon {
            margin-right: 10px;
        }

        .main-content {
            flex-grow: 1;
            padding: 2rem;
            display: flex;
            flex-direction: column;
            gap: 1.5rem;
        }

        .view-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
        }

        .back-btn {
            background-color: var(--primary-color);
            color: white;
            padding: 10px 20px;
            border-radius: 5px;
            text-decoration: none;
            transition: background-color var(--transition-speed);
        }

        .back-btn:hover {
            background-color: var(--secondary-color);
        }

        .details-container {
            display: flex;
            flex-direction: column;
            gap: 20px;
        }

        .card {
            background-color: var(--surface-color);
            padding: 2rem;
            border-radius: 8px;
            box-shadow: var(--box-shadow);
        }

        .detail-section {
            padding-bottom: 1rem;
            border-bottom: 1px solid var(--border-color);
        }

        .detail-section:last-child {
            border-bottom: none;
        }

        .detail-section h3 {
            color: var(--primary-color);
            margin-bottom: 15px;
        }

        .detail-section p {
            margin-bottom: 10px;
        }

        .action-btn {
            display: inline-block;
            background-color: var(--secondary-color);
            color: white;
            padding: 8px 15px;
            border-radius: 5px;
            text-decoration: none;
            margin-top: 10px;
            transition: background-color var(--transition-speed);
        }

        .action-btn:hover {
            background-color: var(--primary-color);
        }

        .status-pending { color: var(--accent-color); font-weight: bold; }
        .status-approved { color: #28a745; font-weight: bold; } /* Green */
        .status-rejected { color: #dc3545; font-weight: bold; } /* Red */
        .status-disbursed { color: #007bff; font-weight: bold; } /* Blue */

        .error-message {
            background-color: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
            padding: 1rem;
            border-radius: 8px;
            text-align: center;
            max-width: 600px;
            margin: 2rem auto;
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
            <a href="budget-management.php">
                <span class="icon">&#128176;</span> Budget Management
            </a>
            <a href="disbursement.php" class="active">
                <span class="icon">&#128179;</span> Disbursement
            </a>
            <a href="collection.php">
                <span class="icon">&#128184;</span> Collection
            </a>
            <a href="general-ledger.php">
                <span class="icon">&#128220;</span> General Ledger
            </a>
            <a href="ap_ar.php">
                <span class="icon">&#128187;</span> AP/AR
            </a>
            <a href="#">
                <span class="icon">&#128202;</span> Reports
            </a>
        </aside>

        <main class="main-content">
            <?php if ($disbursement): ?>
                <div class="view-header">
                    <h2>Disbursement Details (#<?php echo htmlspecialchars($disbursement['id']); ?>)</h2>
                </div>
                
                <div class="details-container card">
                    <div class="detail-section">
                        <h3>Disbursement Information</h3>
                        <p><strong>Disbursement Date:</strong> <?php echo date('F j, Y', strtotime($disbursement['disbursement_date'])); ?></p>
                        <p><strong>Recipient:</strong> <?php echo htmlspecialchars($request['recipient_name']); ?></p>
                        <p><strong>Amount:</strong> ₱<?php echo number_format($disbursement['amount'], 2); ?></p>
                        <p><strong>Status:</strong> <span class="status-<?php echo strtolower($disbursement['status']); ?>"><?php echo htmlspecialchars($disbursement['status']); ?></span></p>
                    </div>

                    <div class="detail-section">
                        <h3>Originating Financial Request</h3>
                        <p><strong>Request ID:</strong> <?php echo htmlspecialchars($request['request_number']); ?></p>
                        <p><strong>Date Requested:</strong> <?php echo date('F j, Y', strtotime($request['date_created'])); ?></p>
                        <p><strong>Department:</strong> <?php echo htmlspecialchars($request['department_name']); ?></p>
                        <p><strong>Description:</strong> <?php echo htmlspecialchars($request['description']); ?></p>
                        <p><strong>Amount:</strong> ₱<?php echo number_format($request['amount'], 2); ?></p>
                        <p><strong>Status:</strong> <span class="status-<?php echo strtolower($request['status']); ?>"><?php echo htmlspecialchars($request['status']); ?></span></p>
                    </div>
                    
                    <div class="detail-section">
                        <h3>General Ledger Entry</h3>
                        <?php if ($general_ledger_entry['id']): ?>
                            <p><strong>Entry ID:</strong> <?php echo htmlspecialchars($general_ledger_entry['id']); ?></p>
                            <p><strong>Date Posted:</strong> <?php echo date('F j, Y', strtotime($general_ledger_entry['date'])); ?></p>
                            <p><strong>Description:</strong> <?php echo htmlspecialchars($general_ledger_entry['description']); ?></p>
                            <p><strong>Amount:</strong> ₱<?php echo number_format($general_ledger_entry['amount'], 2); ?></p>
                            <a href="general-ledger.php" class="action-btn">View General Ledger</a>
                        <?php else: ?>
                            <p>No corresponding General Ledger entry found.</p>
                        <?php endif; ?>
                    </div>
                </div>

            <?php else: ?>
                <div class="error-message">
                    <h3>Error</h3>
                    <p><?php echo htmlspecialchars($error_message); ?></p>
                </div>
            <?php endif; ?>
        </main>
    </div>
    <script src="./js/dashboard.js"></script>
</body>
</html>