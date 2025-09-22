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
$error_message = null;
$budget = null;
$transactions = [];
$total_spent_dept = 0;
$remaining_amount = 0;

if (isset($_GET['id']) && is_numeric($_GET['id'])) {
    $budget_id = intval($_GET['id']);

    // 1. Fetch budget details and department ID
    $sql_fetch = "SELECT b.id, d.name AS department_name, b.allocated_amount, b.fiscal_year, b.department_id
                  FROM budgets b
                  JOIN departments d ON b.department_id = d.id
                  WHERE b.id = ?";
    
    $stmt = $conn->prepare($sql_fetch);
    $stmt->bind_param("i", $budget_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $budget = $result->fetch_assoc();
        
        // 2. Query to fetch and calculate total spent for the department
        // Corrected query to use general_ledger_lines and sum the credit amounts
        $sql_spent = "
    SELECT COALESCE(SUM(gll.credit), 0) AS total_spent
    FROM general_ledger gl
    JOIN general_ledger_lines gll ON gl.id = gll.journal_entry_id
    JOIN disbursements ds ON gl.source_document_id = ds.id
    JOIN requests r ON ds.request_id = r.id
    WHERE r.department_id = ?
    AND gll.account_id IN (
        SELECT id FROM chart_of_accounts WHERE account_type = 'Expense'
    )
    AND YEAR(gl.created_at) = ?
";
$stmt_spent = $conn->prepare($sql_spent);
$stmt_spent->bind_param("is", $budget['department_id'], $budget['fiscal_year']);
$stmt_spent->execute();
$spent_result = $stmt_spent->get_result();
$spent_row = $spent_result->fetch_assoc();
$total_spent_dept = $spent_row['total_spent'] ? $spent_row['total_spent'] : 0;

$remaining_amount = $budget['allocated_amount'] - $total_spent_dept;

// 3. Query to fetch all transactions for the table and chart
$sql_transactions = "
    SELECT 
        gl.created_at AS transaction_date, 
        gl.description, 
        SUM(gll.credit) AS amount,
        ds.id AS disbursement_id
    FROM 
        general_ledger gl
    JOIN 
        general_ledger_lines gll ON gl.id = gll.journal_entry_id
    JOIN 
        disbursements ds ON gl.source_document_id = ds.id
    JOIN 
        requests r ON ds.request_id = r.id
    WHERE 
        r.department_id = ? 
    AND 
        gll.account_id IN (
            SELECT id FROM chart_of_accounts WHERE account_type = 'Expense'
        )
    AND 
        YEAR(gl.created_at) = ?
    GROUP BY
        gl.id, ds.id
    ORDER BY 
        gl.created_at ASC
";
$stmt_trans = $conn->prepare($sql_transactions);
$stmt_trans->bind_param("is", $budget['department_id'], $budget['fiscal_year']);
$stmt_trans->execute();
$trans_result = $stmt_trans->get_result();

while ($row = $trans_result->fetch_assoc()) {
    $transactions[] = $row;
}

    } else {
        $error_message = "Budget not found.";
    }
} else {
    $error_message = "Invalid budget ID.";
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>View Budget - HFMS</title>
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
            <a href="accountant-dashboard.php">
                <span class="icon">&#9782;</span> Dashboard
            </a>
            <a href="requests.php">
                <span class="icon">&#128196;</span> Requests
            </a>
            <a href="budget-management.php" class="active">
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
            <?php if (!empty($error_message)): ?>
                <div class="error-message">
                    <?php echo htmlspecialchars($error_message); ?>
                </div>
            <?php endif; ?>

            <?php if ($budget): ?>
                <h2>Budget for <?php echo htmlspecialchars($budget['department_name']); ?> - <?php echo htmlspecialchars($budget['fiscal_year']); ?></h2>
                
                <div class="budget-overview-cards">
                    <div class="card">
                        <h3>Allocated Amount</h3>
                        <p>₱<?php echo number_format($budget['allocated_amount'], 2); ?></p>
                    </div>
                    <div class="card">
                        <h3>Total Spent</h3>
                        <p>₱<?php echo number_format($total_spent_dept, 2); ?></p>
                    </div>
                    <div class="card">
                        <h3>Remaining Balance</h3>
                        <p>₱<?php echo number_format($remaining_amount, 2); ?></p>
                    </div>
                </div>

                <div class="chart-container card">
                    <h3>Budget Performance Chart</h3>
                    <canvas id="budgetChart"></canvas>
                </div>

                <div class="button-container">
                    <button class="submit-button" onclick="window.print()">Generate Report</button>
                </div>

                <div class="department-budget-table card">
                    <h3>Transaction History</h3>
                    <table class="requests-table">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Description</th>
                                <th>Amount</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($transactions)): ?>
                                <tr>
                                    <td colspan="4" class="no-data">No transactions found for this department.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($transactions as $transaction): ?>
                                    <tr>
                                        <td><?php echo date('Y-m-d', strtotime($transaction['transaction_date'])); ?></td>
                                        <td><?php echo htmlspecialchars($transaction['description']); ?></td>
                                        <td>₱<?php echo number_format($transaction['amount'], 2); ?></td>
                                        <td class="table-actions">
                                            <a href="view-disbursement.php?id=<?php echo $transaction['disbursement_id']; ?>" class="view-btn">View</a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </main>
    </div>

    <div id="editBudgetModal" class="modal">
        <div class="modal-content">
            <span class="close-button">&times;</span>
            <h3>Edit Budget</h3>
            <form id="editBudgetForm" action="update-budget.php" method="POST">
                <input type="hidden" id="budget_id" name="budget_id">
                
                <div class="form-group">
                    <label for="department_name_modal">Department:</label>
                    <input type="text" id="department_name_modal" name="department_name" disabled>
                </div>
                
                <div class="form-group">
                    <label for="allocated_amount_modal">Allocated Amount:</label>
                    <input type="number" id="allocated_amount_modal" name="allocated_amount" step="0.01" required>
                </div>

                <div class="form-actions">
                    <button type="submit" class="submit-button">Update Budget</button>
                </div>
            </form>
        </div>
    </div>

    <script src="./js/dashboard.js"></script>
    <script>
        document.addEventListener("DOMContentLoaded", function() {
            const transactions = <?php echo json_encode($transactions); ?>;
            
            // Check if budget is not null before accessing its properties
            const allocatedAmount = <?php echo isset($budget['allocated_amount']) ? $budget['allocated_amount'] : 0; ?>;
            const budgetId = <?php echo isset($budget['id']) ? $budget['id'] : 'null'; ?>;
            const departmentName = "<?php echo isset($budget['department_name']) ? htmlspecialchars($budget['department_name']) : ''; ?>";
            const currentAllocatedAmount = <?php echo isset($budget['allocated_amount']) ? $budget['allocated_amount'] : 0; ?>;

            if (transactions.length > 0) {
                const labels = [];
                const data = [];
                let cumulativeSpent = 0;

                transactions.forEach(transaction => {
                    labels.push(transaction.transaction_date);
                    cumulativeSpent += parseFloat(transaction.amount);
                    data.push(cumulativeSpent);
                });

                const ctx = document.getElementById('budgetChart').getContext('2d');
                new Chart(ctx, {
                    type: 'line',
                    data: {
                        labels: labels,
                        datasets: [{
                            label: 'Cumulative Spending',
                            data: data,
                            borderColor: 'rgb(75, 192, 192)',
                            tension: 0.1,
                            fill: false
                        }, {
                            label: 'Allocated Budget',
                            data: Array(labels.length).fill(allocatedAmount),
                            borderColor: 'rgb(255, 99, 132)',
                            borderDash: [5, 5],
                            tension: 0.1,
                            fill: false
                        }]
                    },
                    options: {
                        responsive: true,
                        scales: {
                            y: {
                                beginAtZero: true,
                                title: {
                                    display: true,
                                    text: 'Amount (PHP)'
                                }
                            },
                            x: {
                                title: {
                                    display: true,
                                    text: 'Date'
                                }
                            }
                        }
                    }
                });
            } else {
                const chartContainer = document.querySelector('.chart-container');
                chartContainer.innerHTML = '<p class="no-data">No transaction data available for charting.</p>';
            }

            // --- Modal Logic ---
            const modal = document.getElementById("editBudgetModal");
            const openModalBtn = document.getElementById("openEditModalBtn");
            const closeButton = document.querySelector(".close-button");

            // Populate and open the modal
            if (openModalBtn) {
                openModalBtn.onclick = function() {
                    document.getElementById('budget_id').value = budgetId;
                    document.getElementById('department_name_modal').value = departmentName;
                    document.getElementById('allocated_amount_modal').value = currentAllocatedAmount;
                    modal.style.display = "block";
                }
            }

            closeButton.onclick = function() {
                modal.style.display = "none";
            }

            window.onclick = function(event) {
                if (event.target == modal) {
                    modal.style.display = "none";
                }
            }
        });
    </script>
</body>
</html>