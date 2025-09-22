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

// --- PHP for Budget Management Section ---
$total_budget = 0;
$total_spent = 0;
$over_budget_departments = 0;
$error_message = null;

// Get total allocated budget for the current fiscal year
$sql_total_budget = "SELECT SUM(allocated_amount) AS total_budget FROM budgets WHERE fiscal_year = YEAR(CURDATE())";
$result_total_budget = $conn->query($sql_total_budget);
if ($result_total_budget) {
    $row = $result_total_budget->fetch_assoc();
    $total_budget = $row['total_budget'] ? $row['total_budget'] : 0;
}

// Calculate total spending from General Ledger (sum of all expenses) for the current fiscal year
$sql_total_spent = "
    SELECT SUM(gll.debit) AS total_spent 
    FROM general_ledger_lines gll
    JOIN general_ledger gl ON gll.journal_entry_id = gl.id
    JOIN chart_of_accounts coa ON gll.account_id = coa.id
    WHERE 
        coa.account_type = 'Expense' 
        AND YEAR(gl.created_at) = YEAR(CURDATE())
";
$result_total_spent = $conn->query($sql_total_spent);
if ($result_total_spent) {
    $row = $result_total_spent->fetch_assoc();
    $total_spent = $row['total_spent'] ? $row['total_spent'] : 0;
}

$total_remaining = $total_budget - $total_spent;



// Fetch Departmental Budget Data and Calculate Status
$department_budgets = [];
$sql_dept_budgets = "
    SELECT
        b.id,
        d.name AS department_name,
        b.allocated_amount,
        COALESCE(SUM(CASE WHEN coa.account_type = 'Expense' THEN gll.debit ELSE 0 END), 0) AS total_spent
    FROM
        budgets b
    JOIN
        departments d ON b.department_id = d.id
    LEFT JOIN
        requests r ON r.department_id = d.id
    LEFT JOIN
        disbursements ds ON ds.request_id = r.id AND ds.status = 'Disbursed'
    LEFT JOIN
        general_ledger gl ON gl.source_document_id = ds.id AND gl.source_document_type = 'Disbursement'
    LEFT JOIN
        general_ledger_lines gll ON gll.journal_entry_id = gl.id
    LEFT JOIN
        chart_of_accounts coa ON gll.account_id = coa.id
    WHERE
        b.fiscal_year = YEAR(CURDATE())
    GROUP BY
        b.id, d.name, b.allocated_amount
    ORDER BY
        d.name;
";

$result_dept_budgets = $conn->query($sql_dept_budgets);

if ($result_dept_budgets) {
    while ($row = $result_dept_budgets->fetch_assoc()) {
        $row['remaining_amount'] = $row['allocated_amount'] - $row['total_spent'];
        $row['status'] = ($row['remaining_amount'] < 0) ? 'Over Budget' : 'On Track';
        
        if ($row['status'] === 'Over Budget') {
            $over_budget_departments++;
        }
        $department_budgets[] = $row;
    }
} else {
    $error_message = "Error fetching departmental budgets: " . $conn->error;
}

// Fetch all departments for the dropdown
$departments_for_form = [];
$sql_departments = "SELECT id, name FROM departments ORDER BY name";
$result_departments = $conn->query($sql_departments);
if ($result_departments) {
    while ($row = $result_departments->fetch_assoc()) {
        $departments_for_form[] = $row;
    }
}

mysqli_close($conn);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Budget Management - HFMS</title>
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
            <h2>Budget Management</h2>
            <?php if (!empty($error_message)): ?>
                <div class="error-message">
                    <?php echo htmlspecialchars($error_message); ?>
                </div>
            <?php endif; ?>

            <div class="budget-overview-cards">
                <div class="card">
                    <h3>Total Hospital Budget</h3>
                    <p><?php echo '₱' . number_format($total_budget, 2); ?></p>
                </div>
                <div class="card">
                    <h3>Total Spent</h3>
                    <p><?php echo '₱' . number_format($total_spent, 2); ?></p>
                </div>
                <div class="card">
                    <h3>Total Remaining</h3>
                    <p><?php echo '₱' . number_format($total_remaining, 2); ?></p>
                </div>
                <div class="card <?php echo ($over_budget_departments > 0) ? 'over-budget' : ''; ?>">
                    <h3>Departments Over Budget</h3>
                    <p><?php echo $over_budget_departments; ?></p>
                </div>
            </div>

            <div class="button-container">
                <button id="addNewBudgetBtn" class="submit-button">Add New Budget</button>
            </div>

            <div class="department-budget-table card">
                <h3>Departmental Budgets</h3>
                <div class="filter-container">
                    <input type="text" id="search-bar" placeholder="Search by department..." />
                    <select id="status-filter">
                        <option value="">All Statuses</option>
                        <option value="On Track">On Track</option>
                        <option value="Over Budget">Over Budget</option>
                    </select>
                </div>
                <table class="requests-table">
                    <thead>
                        <tr>
                            <th>Department</th>
                            <th>Allocated Amount</th>
                            <th>Spent</th>
                            <th>Remaining Amount</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($department_budgets)): ?>
                            <tr>
                                <td colspan="6" class="no-data">No budget data available.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($department_budgets as $budget): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($budget['department_name']); ?></td>
                                    <td><?php echo '₱' . number_format($budget['allocated_amount'], 2); ?></td>
                                    <td><?php echo '₱' . number_format($budget['total_spent'], 2); ?></td>
                                    <td><?php echo '₱' . number_format($budget['remaining_amount'], 2); ?></td>
                                    <td>
                                        <span class="status-<?php echo strtolower(str_replace(' ', '-', $budget['status'])); ?>">
                                            <?php echo htmlspecialchars($budget['status']); ?>
                                        </span>
                                    </td>
                                    <td class="table-actions">
                                        <a href="#" class="edit-btn" onclick="openEditModal(this)"
                                            data-id="<?php echo htmlspecialchars($budget['id']); ?>"
                                            data-department="<?php echo htmlspecialchars($budget['department_name']); ?>"
                                            data-amount="<?php echo htmlspecialchars($budget['allocated_amount']); ?>">
                                            Edit
                                        </a>
                                        <a href="view-budget.php?id=<?php echo $budget['id']; ?>" class="view-btn">View Details</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </main>
    </div>

    <div id="addBudgetModal" class="modal">
        <div class="modal-content">
            <span class="close-button" data-modal="addBudgetModal">&times;</span>
            <h3>Add New Budget</h3>
            <form action="add-budget-process.php" method="POST">
                <div class="form-group">
                    <label for="department_id">Department:</label>
                    <select id="department_id" name="department_id" required>
                        <option value="">Select a Department</option>
                        <?php foreach ($departments_for_form as $dept): ?>
                            <option value="<?php echo htmlspecialchars($dept['id']); ?>">
                                <?php echo htmlspecialchars($dept['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="allocated_amount">Allocated Amount:</label>
                    <input type="number" id="allocated_amount" name="allocated_amount" step="0.01" required>
                </div>
                <div class="form-group">
                    <label for="fiscal_year">Fiscal Year:</label>
                    <input type="number" id="fiscal_year" name="fiscal_year" value="<?php echo date('Y'); ?>" min="2000" max="2100" required>
                </div>
                <div class="form-actions">
                    <button type="submit" class="submit-button">Add Budget</button>
                </div>
            </form>
        </div>
    </div>
    
    <div id="editBudgetModal" class="modal">
        <div class="modal-content">
            <span class="close-button" data-modal="editBudgetModal">&times;</span>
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
    // Get all modal elements
    const addBudgetModal = document.getElementById("addBudgetModal");
    const editBudgetModal = document.getElementById("editBudgetModal");

    // Get all buttons that open modals
    const addNewBudgetBtn = document.getElementById("addNewBudgetBtn");
    
    // Get all close buttons
    const closeButtons = document.querySelectorAll(".close-button");

    // Get the forms for submitting data
    const addBudgetForm = addBudgetModal.querySelector("form");
    const editBudgetForm = editBudgetModal.querySelector("form");

    // Open Add New Budget Modal
    addNewBudgetBtn.onclick = function() {
        addBudgetModal.style.display = "block";
    }
    
    // Open Edit Budget Modal
    function openEditModal(button) {
        const id = button.getAttribute('data-id');
        const department = button.getAttribute('data-department');
        const amount = button.getAttribute('data-amount');
        
        document.getElementById('budget_id').value = id;
        document.getElementById('department_name_modal').value = department;
        document.getElementById('allocated_amount_modal').value = amount;
        
        editBudgetModal.style.display = "block";
    }

    // Close any modal
    closeButtons.forEach(button => {
        button.onclick = function() {
            const modalId = button.getAttribute('data-modal');
            document.getElementById(modalId).style.display = "none";
        }
    });

    // Close modal when clicking outside of it
    window.onclick = function(event) {
        if (event.target == addBudgetModal) {
            addBudgetModal.style.display = "none";
        }
        if (event.target == editBudgetModal) {
            editBudgetModal.style.display = "none";
        }
    }

    // --- Add a submit event listener for the "Add New Budget" form ---
    addBudgetForm.addEventListener('submit', function(event) {
        event.preventDefault(); // Prevent the default form submission

        const formData = new FormData(addBudgetForm);

        fetch('add-budget-process.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                alert(data.message);
                addBudgetModal.style.display = "none";
                // Reload the page to show the new budget
                window.location.reload(); 
            } else {
                alert("Failed to add budget: " + data.message);
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert("An error occurred. Please try again.");
        });
    });
    
    // --- Add a submit event listener for the "Edit Budget" form ---
    editBudgetForm.addEventListener('submit', function(event) {
        event.preventDefault(); // Prevent the default form submission

        const formData = new FormData(editBudgetForm);
        
        fetch('update-budget.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                alert(data.message);
                editBudgetModal.style.display = "none";
                // Reload the page to show the updated budget
                window.location.reload(); 
            } else {
                alert("Failed to update budget: " + data.message);
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert("An error occurred. Please try again.");
        });
    });

    // --- Search and Filter Functionality ---
    const searchBar = document.getElementById('search-bar');
    const statusFilter = document.getElementById('status-filter');
    const tableBody = document.querySelector('.requests-table tbody');
    const tableRows = tableBody.querySelectorAll('tr');

    function filterAndSearch() {
        const searchValue = searchBar.value.toLowerCase();
        const selectedStatus = statusFilter.value;

        tableRows.forEach(row => {
            const departmentName = row.cells[0].textContent.toLowerCase();
            const status = row.querySelector('.status-on-track, .status-over-budget')?.textContent.trim();
            
            const matchesSearch = departmentName.includes(searchValue);
            const matchesFilter = selectedStatus === '' || status === selectedStatus;

            if (matchesSearch && matchesFilter) {
                row.style.display = ''; // Show the row
            } else {
                row.style.display = 'none'; // Hide the row
            }
        });
    }
    
    searchBar.addEventListener('keyup', filterAndSearch);
    statusFilter.addEventListener('change', filterAndSearch);

    // Initial filter on page load (in case a user refreshes with a query string)
    window.onload = function() {
        const params = new URLSearchParams(window.location.search);
        if (params.has('status')) {
            statusFilter.value = params.get('status');
        }
        // You can add more logic here if you want to remember search values
        filterAndSearch();
    };
</script>
</body>
</html>