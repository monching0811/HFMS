<?php
// Start a session
session_start();

// Include the database connection file
include_once 'db_connect.php';

// Check if the user is logged in and their role is 'Accountant'
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'Accountant') {
    header("Location: login.php");
    exit();
}

// Check if the request ID is provided in the URL
if (!isset($_GET['id']) || empty($_GET['id'])) {
    header("Location: accountant-dashboard.php");
    exit();
}

// Get the request ID from the URL
$request_id = $_GET['id'];
$user_id = $_SESSION['user_id'];

// Connect to the database
$conn = connection();

// Prepare a SQL statement to get the specific request, department name, and user name
// This version does NOT check for user_id, allowing the accountant to view any request.
$sql = "SELECT r.*, d.name AS department_name, u.full_name AS requester_name FROM requests r JOIN departments d ON r.department_id = d.id JOIN users u ON r.user_id = u.id WHERE r.id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $request_id);
$stmt->execute();
$result = $stmt->get_result();
$request = $result->fetch_assoc();

// Check if the request exists
if (!$request) {
    echo "Request not found.";
    exit();
}

$stmt->close();

// Prepare a SQL statement to get the approval history for this request
$sql_history = "SELECT rh.action, rh.comments, rh.created_at, u.full_name AS approver_name FROM request_history rh JOIN users u ON rh.user_id = u.id WHERE rh.request_id = ? ORDER BY rh.created_at DESC";
$stmt_history = $conn->prepare($sql_history);
$stmt_history->bind_param("i", $request_id);
$stmt_history->execute();
$history_result = $stmt_history->get_result();
$approval_history = [];
if ($history_result->num_rows > 0) {
    while ($row = $history_result->fetch_assoc()) {
        $approval_history[] = $row;
    }
}
$stmt_history->close();
$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Request #<?php echo htmlspecialchars($request['id']); ?> Details - HFMS</title>
    <link rel="stylesheet" href="./css/dashboard.css" />
    <style>
        /* This section is for print-specific styles */
        @media print {
            body * {
                visibility: hidden;
            }
            .print-container, .print-container * {
                visibility: visible;
            }
            .print-container {
                position: absolute;
                left: 0;
                top: 0;
            }
            .action-buttons, .top-header, .sidebar, .back-button, .download-link, .print-btn {
                display: none !important;
            }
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
                    <span class="profile-name">Hi, <?php echo htmlspecialchars($_SESSION['full_name']); ?>!</span>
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
            <a href="#" id="view-requests-link" class="active">
                <span class="icon">&#128196;</span> Requests
            </a>
            <a href="#">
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
            <div class="request-details-card card">
                <div class="print-container">
                    <h2>Request #<?php echo htmlspecialchars($request['id']); ?> Details</h2>
                    <div class="details-section">
                        <p><strong>Requester:</strong> <?php echo htmlspecialchars($request['requester_name']); ?></p>
                        <p><strong>Request Type:</strong> <?php echo htmlspecialchars($request['request_type']); ?></p>
                        <p><strong>Amount:</strong> ₱<?php echo number_format(htmlspecialchars($request['amount']), 2); ?></p>
                        <p><strong>Department:</strong> <?php echo htmlspecialchars($request['department_name']); ?></p>
                        <p><strong>Status:</strong> <span class="status-badge status-<?php echo htmlspecialchars(strtolower($request['status'])); ?>"><?php echo htmlspecialchars($request['status']); ?></span></p>
                        <p><strong>Date Submitted:</strong> <?php echo htmlspecialchars(date('M d, Y', strtotime($request['created_at']))); ?></p>
                    </div>
                    <div class="description-section">
                        <h3>Description:</h3>
                        <p><?php echo nl2br(htmlspecialchars($request['description'])); ?></p>
                    </div>
                    <?php if ($request['attachment_path']): ?>
                        <div class="attachment-section">
                            <h3>Attachment:</h3>
                            <a href="<?php echo htmlspecialchars($request['attachment_path']); ?>" target="_blank" class="download-link">View Attachment</a>
                        </div>
                    <?php endif; ?>

                    <div class="history-section">
                        <h3>Approval History</h3>
                        <?php if (count($approval_history) > 0): ?>
                            <table class="history-table">
                                <thead>
                                    <tr>
                                        <th>Action</th>
                                        <th>By</th>
                                        <th>Date</th>
                                        <th>Comments</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($approval_history as $entry): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($entry['action']); ?></td>
                                            <td><?php echo htmlspecialchars($entry['approver_name']); ?></td>
                                            <td><?php echo htmlspecialchars(date('M d, Y', strtotime($entry['created_at']))); ?></td>
                                            <td><?php echo nl2br(htmlspecialchars($entry['comments'])); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php else: ?>
                            <p>No approval history for this request.</p>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="action-buttons">
                    <button class="back-button" onclick="window.history.back()">Back</button>
                    <?php if ($request['status'] === 'Pending'): ?>
                        <button class="action-btn approve-btn" data-id="<?php echo htmlspecialchars($request['id']); ?>">Approve</button>
                        <button class="action-btn reject-btn" data-id="<?php echo htmlspecialchars($request['id']); ?>">Reject</button>
                    <?php endif; ?>
                    <button class="print-btn" onclick="window.print()">Print/Export Details</button>
                </div>
            </div>
        </main>
    </div>

    <div id="actionModal" class="modal">
        <div class="modal-content">
            <span class="close-btn">&times;</span>
            <h2 id="modal-title"></h2>
            <p>Please provide a reason or comments for this action.</p>
            <form id="actionForm">
                <input type="hidden" id="requestId" name="request_id">
                <input type="hidden" id="requestStatus" name="status">
                <div class="form-group">
                    <label for="comments">Comments (Optional)</label>
                    <textarea id="comments" name="comments" rows="4"></textarea>
                </div>
                <button type="submit" id="modal-submit-btn">Submit</button>
            </form>
        </div>
    </div>
    <script src="./js/dashboard.js"></script>
</body>
</html>