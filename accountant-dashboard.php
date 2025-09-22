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

// --- Dashboard Metrics & Data Queries ---

// Get the count of pending requests
$pending_requests_sql = "SELECT COUNT(*) AS pending_count FROM requests WHERE status = 'Pending'";
$pending_result = mysqli_query($conn, $pending_requests_sql);
$pending_count = mysqli_fetch_assoc($pending_result)['pending_count'] ?? 0;

// Get recent pending requests for the table
$requests_sql = "SELECT r.id, r.request_type, r.amount, r.status, r.created_at, u.full_name AS requester_name FROM requests r JOIN users u ON r.user_id = u.id WHERE r.status = 'Pending' ORDER BY r.created_at DESC LIMIT 5";
$requests_result = mysqli_query($conn, $requests_sql);

$pending_requests = [];
if ($requests_result && mysqli_num_rows($requests_result) > 0) {
    while ($row = mysqli_fetch_assoc($requests_result)) {
        $pending_requests[] = $row;
    }
}

// 1. Total Collections YTD
$collections_sql = "SELECT SUM(amount) AS total FROM collections WHERE YEAR(created_at) = YEAR(CURDATE())";
$collections_result = mysqli_query($conn, $collections_sql);
$total_collections = mysqli_fetch_assoc($collections_result)['total'] ?? 0;

// 2. Total Disbursements YTD
$disbursements_sql = "SELECT SUM(amount) AS total FROM disbursements WHERE YEAR(created_at) = YEAR(CURDATE()) AND status = 'Disbursed'";
$disbursements_result = mysqli_query($conn, $disbursements_sql);
$total_disbursements = mysqli_fetch_assoc($disbursements_result)['total'] ?? 0;

// 3. Current Cash Balance (Collections - Disbursements)
$current_cash_balance = $total_collections - $total_disbursements;

// 4. Monthly Cash Flow Data for Chart
$monthly_data_sql = "
    SELECT 
        MONTH(created_at) AS month,
        YEAR(created_at) AS year,
        SUM(CASE WHEN source = 'collection' THEN amount ELSE 0 END) AS collections,
        SUM(CASE WHEN source = 'disbursement' THEN amount ELSE 0 END) AS disbursements
    FROM (
        SELECT created_at, amount, 'collection' AS source FROM collections
        UNION ALL
        SELECT created_at, amount, 'disbursement' AS source FROM disbursements WHERE status = 'Disbursed'
    ) AS transactions
    WHERE YEAR(created_at) = YEAR(CURDATE())
    GROUP BY YEAR(created_at), MONTH(created_at)
    ORDER BY YEAR(created_at), MONTH(created_at);
";
$monthly_data_result = mysqli_query($conn, $monthly_data_sql);

$monthly_collections = array_fill(1, 12, 0);
$monthly_disbursements = array_fill(1, 12, 0);
$months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

if ($monthly_data_result) {
    while ($row = mysqli_fetch_assoc($monthly_data_result)) {
        $month_index = (int)$row['month'];
        $monthly_collections[$month_index] = $row['collections'];
        $monthly_disbursements[$month_index] = $row['disbursements'];
    }
}

// 5. Budget vs. Actual Spending (Placeholder - will fetch from budget module)
$budget_data_sql = "SELECT budget_name, allocated_amount, spent_amount FROM budgets WHERE is_active = 1";
$budget_data_result = mysqli_query($conn, $budget_data_sql);

$budget_labels = [];
$budget_values = [];
$budget_colors = ['#4e73df', '#1cc88a', '#36b9cc', '#f6c23e', '#e74a3b', '#858796'];
$budget_actual_colors = [];

if ($budget_data_result) {
    while ($row = mysqli_fetch_assoc($budget_data_result)) {
        $budget_labels[] = $row['budget_name'];
        $budget_values[] = $row['spent_amount']; // We'll show actual spending
        $budget_actual_colors[] = $budget_colors[count($budget_values) % count($budget_colors)];
    }
}

// 6. Accounts Payable Metrics
$overdue_ap_sql = "SELECT COUNT(*) AS overdue_count FROM accounts_payable WHERE status = 'Pending' AND due_date < CURDATE()";
$overdue_ap_result = mysqli_query($conn, $overdue_ap_sql);
$overdue_ap_count = mysqli_fetch_assoc($overdue_ap_result)['overdue_count'] ?? 0;

$upcoming_ap_sql = "SELECT * FROM accounts_payable WHERE status = 'Pending' AND due_date >= CURDATE() ORDER BY due_date ASC LIMIT 5";
$upcoming_ap_result = mysqli_query($conn, $upcoming_ap_sql);

$upcoming_ap_invoices = [];
if ($upcoming_ap_result && mysqli_num_rows($upcoming_ap_result) > 0) {
    while ($row = mysqli_fetch_assoc($upcoming_ap_result)) {
        $upcoming_ap_invoices[] = $row;
    }
}

// Close the database connection
mysqli_close($conn);

// Prepare the PHP data for use in JavaScript
$monthly_collections_json = json_encode(array_values($monthly_collections));
$monthly_disbursements_json = json_encode(array_values($monthly_disbursements));
$months_json = json_encode($months);
$budget_labels_json = json_encode($budget_labels);
$budget_values_json = json_encode($budget_values);
$budget_actual_colors_json = json_encode($budget_actual_colors);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Accountant Dashboard - HFMS</title>
    <link rel="stylesheet" href="./css/dashboard.css" />
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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
            <a href="accountant-dashboard.php" class="active">
                <span class="icon">&#9782;</span> Dashboard
            </a>
            <a href="requests.php">
                <span class="icon">&#128196;</span> Requests
            </a>
            <a href="budget-management.php">
                <span class="icon">&#128176;</span> Budget Management
            </a>
            <a href="disbursement.php">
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
            <div class="welcome-card card">
                <h2>Welcome, <?php echo htmlspecialchars($full_name); ?>!</h2>
            </div>
            
            <div class="overview-cards">
                <div class="card overview-card">
                    <h4>Total Collections YTD</h4>
                    <p class="metric">₱<?php echo number_format($total_collections, 2); ?></p>
                </div>
                <div class="card overview-card">
                    <h4>Total Disbursements YTD</h4>
                    <p class="metric">₱<?php echo number_format($total_disbursements, 2); ?></p>
                </div>
                <div class="card overview-card">
                    <h4>Current Cash Balance</h4>
                    <p class="metric">₱<?php echo number_format($current_cash_balance, 2); ?></p>
                </div>
                <div class="card overview-card">
                    <h4>Pending Requests</h4>
                    <p class="metric"><?php echo htmlspecialchars($pending_count); ?></p>
                </div>
            </div>

            <div class="charts-container">
                <div class="card chart-card">
                    <h4>Monthly Cash Flow</h4>
                    <canvas id="cashFlowChart" width="400" height="100"></canvas>
                </div>
                <div class="card chart-card">
                    <h4>Budget vs. Actual Spending</h4>
                    <canvas id="budgetChart" width="400" height="50"></canvas>
                </div>
            </div>

            <section class="requests-section card">
                <h3>Pending Requests</h3>
                <table class="requests-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Date Submitted</th>
                            <th>Requester</th>
                            <th>Type</th>
                            <th>Amount</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody id="requests-table-body">
                        <?php if (count($pending_requests) > 0): ?>
                            <?php foreach ($pending_requests as $request): ?>
                                <tr data-status="Pending">
                                    <td><?php echo htmlspecialchars($request['id']); ?></td>
                                    <td><?php echo htmlspecialchars($request['created_at']); ?></td>
                                    <td><?php echo htmlspecialchars($request['requester_name']); ?></td>
                                    <td><?php echo htmlspecialchars($request['request_type']); ?></td>
                                    <td>₱<?php echo number_format(htmlspecialchars($request['amount']), 2); ?></td>
                                    <td>
                                        <button class="view-details-btn" onclick="window.location.href='accountant-view-request.php?id=<?php echo htmlspecialchars($request['id']); ?>'">View Details</button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6">No pending requests.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </section>

            <section class="upcoming-payments-section card">
                <h3>Upcoming Payments Due</h3>
                <table class="requests-table">
                    <thead>
                        <tr>
                            <th>Vendor</th>
                            <th>Amount</th>
                            <th>Due Date</th>
                        </tr>
                    </thead>
                    <tbody id="upcoming-payments-table-body">
                        <tr>
                            <td colspan="3">No upcoming payments due.</td>
                        </tr>
                    </tbody>
                </table>
            </section>
        </main>
    </div>
    
    <script src="./js/dashboard.js"></script>
    <script>
        // Use empty datasets for now. You will populate these with real data later.
        // Data for the charts from PHP
        const monthlyCollections = <?php echo $monthly_collections_json; ?>;
        const monthlyDisbursements = <?php echo $monthly_disbursements_json; ?>;
        const months = <?php echo $months_json; ?>;
        const budgetLabels = <?php echo $budget_labels_json; ?>;
        const budgetValues = <?php echo $budget_values_json; ?>;
        const budgetColors = <?php echo $budget_actual_colors_json; ?>;

        const cashFlowData = {
            labels: months,
            datasets: [{
                label: 'Collections',
                data: monthlyCollections,
                backgroundColor: 'rgba(40, 167, 69, 0.6)',
                borderColor: 'rgba(40, 167, 69, 1)',
                borderWidth: 1
            }, {
                label: 'Disbursements',
                data: monthlyDisbursements,
                backgroundColor: 'rgba(220, 53, 69, 0.6)',
                borderColor: 'rgba(220, 53, 69, 1)',
                borderWidth: 1
            }]
        };

        const budgetData = {
            labels: budgetLabels,
            datasets: [{
                data: budgetValues,
                backgroundColor: budgetColors,
                borderColor: budgetColors,
                borderWidth: 1
            }]
        };

        const cashFlowCtx = document.getElementById('cashFlowChart').getContext('2d');
        const budgetCtx = document.getElementById('budgetChart').getContext('2d');

        new Chart(cashFlowCtx, {
            type: 'bar',
            data: cashFlowData,
            options: {
                responsive: true,
                scales: {
                    y: {
                        beginAtZero: true
                    }
                }
            }
        });

        new Chart(budgetCtx, {
            type: 'pie',
            data: budgetData,
            options: {
                responsive: true
            }
        });
    </script>
</body>
</html>