<?php
// Start a session
session_start();

// Include the database connection file
include_once 'db_connect.php';

// Check if the user is logged in and their role is 'Employee'
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'Employee') {
    // If not, redirect to the login page
    header("Location: login.php");
    exit();
}

// Get the logged-in user's ID and full name from the session
$user_id = $_SESSION['user_id'];
$full_name = $_SESSION['full_name'];

// Connect to the database
$conn = connection();

// Prepare a SQL statement to get all requests for the logged-in user
// JOIN the requests table with the departments table to get the department name
$sql = "SELECT r.id, r.request_type, r.amount, r.status, r.created_at, d.name AS department_name FROM requests r JOIN departments d ON r.department_id = d.id WHERE r.user_id = ? ORDER BY r.created_at DESC";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();

$requests = [];
if ($result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $requests[] = $row;
    }
}

// Close the statement and connection
$stmt->close();
$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Employee Dashboard - HFMS</title>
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
            <a href="employee-dashboard.php" class="active">
                <span class="icon">&#9782;</span> Dashboard
            </a>
        </aside>

        <main class="main-content">
            <div class="welcome-card card">
                <h2>Welcome, <?php echo htmlspecialchars($full_name); ?>!</h2>
                <div class="quick-actions">
                    <button id="submit-request-btn">Submit New Financial Request</button>
                </div>
            </div>

            <section class="requests-section card">
                <h3>My Submitted Requests</h3>
                <div class="filter-container">
                    <input type="text" id="search-bar" placeholder="Search by ID or type..." />
                    <select id="status-filter">
                        <option value="">Filter by Status</option>
                        <option value="Pending">Pending</option>
                        <option value="Approved">Approved</option>
                        <option value="Rejected">Rejected</option>
                    </select>
                </div>
                <table class="requests-table">
                    <thead>
                        <tr>
                            <th>Request ID</th>
                            <th>Date Submitted</th>
                            <th>Amount</th>
                            <th>Type</th>
                            <th>Department</th>  <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody id="requests-table-body">
                        <?php if (count($requests) > 0): ?>
                            <?php foreach ($requests as $request): ?>
                                <tr data-status="<?php echo htmlspecialchars($request['status']); ?>" data-id="<?php echo htmlspecialchars($request['id']); ?>">
                                    <td><?php echo htmlspecialchars($request['id']); ?></td>
                                    <td><?php echo htmlspecialchars($request['created_at']); ?></td>
                                    <td>₱<?php echo number_format(htmlspecialchars($request['amount']), 2); ?></td>
                                    <td><?php echo htmlspecialchars($request['request_type']); ?></td>
                                    <td><?php echo htmlspecialchars($request['department_name']); ?></td>  <td><span class="status-badge status-<?php echo htmlspecialchars(strtolower($request['status'])); ?>"><?php echo htmlspecialchars($request['status']); ?></span></td>
                                    <td><button class="view-details-btn" onclick="window.location.href='view-request.php?id=<?php echo htmlspecialchars($request['id']); ?>'">View Details</button></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7">No requests submitted yet.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </section>
        </main>
    </div>

    <script src="./js/dashboard.js"></script>
</body>
</html>