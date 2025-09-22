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

// --- PHP for Disbursement Management Section ---
$disbursements = [];
$error_message = null;
$disbursement_details = null;
$linked_request_details = null;

// Initialize variables with default values to prevent "Undefined variable" warnings
$total_disbursed = 0;
$pending_payments = 0;
$recent_payments = 0;

// Check if a specific disbursement ID is being viewed
$disbursement_id = isset($_GET['id']) ? (int)$_GET['id'] : null;

// Check if a request ID is passed for a new disbursement
$request_id_for_new_disbursement = isset($_GET['request_id']) ? (int)$_GET['request_id'] : null;
$request_details_for_form = null;

if ($request_id_for_new_disbursement) {
    // Query the database to get details for the request, including expense account info
    $sql_request_details = "
        SELECT
            r.*,
            u.full_name AS requester_name,
            d.name AS department_name,
            coa.account_name AS expense_account_name,
            r.expense_account_id
        FROM requests r
        LEFT JOIN users u ON r.user_id = u.id
        LEFT JOIN departments d ON r.department_id = d.id
        LEFT JOIN chart_of_accounts coa ON r.expense_account_id = coa.id
        WHERE r.id = ?
    ";
    $stmt_request = $conn->prepare($sql_request_details);
    if ($stmt_request) {
        $stmt_request->bind_param("i", $request_id_for_new_disbursement);
        $stmt_request->execute();
        $result_request = $stmt_request->get_result();
        $request_details_for_form = $result_request->fetch_assoc();
        $stmt_request->close();
    }
}


if ($disbursement_id) {
    // Handle the detailed disbursement view
    $sql_details = "
        SELECT
            d.id,
            d.request_id,
            d.amount,
            d.description,
            d.status AS disbursement_status,
            d.created_at,
            u.full_name AS user_name,
            r.request_type AS request_title,
            r.status AS request_status
        FROM disbursements d
        LEFT JOIN users u ON d.created_by_user_id = u.id
        LEFT JOIN requests r ON d.request_id = r.id
        WHERE d.id = ?
    ";
    $stmt_details = $conn->prepare($sql_details);
    if ($stmt_details) {
        $stmt_details->bind_param("i", $disbursement_id);
        $stmt_details->execute();
        $result_details = $stmt_details->get_result();
        $disbursement_details = $result_details->fetch_assoc();
        $stmt_details->close();

        // Fetch disbursement items
        $sql_items = "
            SELECT
                item_description,
                amount,
                reference_number
            FROM disbursement_items
            WHERE disbursement_id = ?
        ";
        $stmt_items = $conn->prepare($sql_items);
        $stmt_items->bind_param("i", $disbursement_id);
        $stmt_items->execute();
        $result_items = $stmt_items->get_result();
        $disbursement_items = $result_items->fetch_all(MYSQLI_ASSOC);
        $stmt_items->close();

        // Fetch linked request details if a request_id exists
        if ($disbursement_details && $disbursement_details['request_id']) {
            $sql_linked_request = "
                SELECT
                    r.id,
                    r.request_type,
                    r.amount,
                    r.description,
                    r.status AS request_status,
                    u.full_name AS requester_name,
                    d.name AS department_name
                FROM requests r
                LEFT JOIN users u ON r.user_id = u.id
                LEFT JOIN departments d ON r.department_id = d.id
                WHERE r.id = ?
            ";
            $stmt_linked = $conn->prepare($sql_linked_request);
            if ($stmt_linked) {
                $stmt_linked->bind_param("i", $disbursement_details['request_id']);
                $stmt_linked->execute();
                $result_linked = $stmt_linked->get_result();
                $linked_request_details = $result_linked->fetch_assoc();
                $stmt_linked->close();
            }
        }
    } else {
        $error_message = "Error preparing statement for details: " . $conn->error;
    }

} else {
    // Handle the full disbursement list view
    $sql_disbursements = "
        SELECT
            d.id,
            d.request_id,
            d.created_by_user_id,
            d.amount,
            d.description,
            d.status AS disbursement_status,
            d.created_at,
            u.full_name AS user_name,
            r.request_type AS request_title,
            r.status AS request_status
        FROM disbursements d
        LEFT JOIN users u ON d.created_by_user_id = u.id
        LEFT JOIN requests r ON d.request_id = r.id
        ORDER BY d.created_at DESC
    ";
    $result_disbursements = $conn->query($sql_disbursements);

    if ($result_disbursements) {
        while ($row = $result_disbursements->fetch_assoc()) {
            $disbursements[] = $row;
        }
    } else {
        $error_message = "Error fetching disbursements: " . $conn->error;
    }

    // Fetch summary data for dashboard cards
    $total_disbursed_sql = "SELECT SUM(amount) AS total_disbursed FROM disbursements WHERE YEAR(created_at) = YEAR(CURDATE())";
    $total_disbursed_result = $conn->query($total_disbursed_sql)->fetch_assoc();
    $total_disbursed = $total_disbursed_result['total_disbursed'] ?? 0;

    $pending_payments_sql = "SELECT COUNT(*) AS pending_count FROM disbursements WHERE status = 'Pending'";
    $pending_payments_result = $conn->query($pending_payments_sql)->fetch_assoc();
    $pending_payments = $pending_payments_result['pending_count'] ?? 0;

    $recent_payments_sql = "SELECT COUNT(*) AS processed_count FROM disbursements WHERE status = 'Disbursed' AND created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)";
    $recent_payments_result = $conn->query($recent_payments_sql)->fetch_assoc();
    $recent_payments = $recent_payments_result['processed_count'] ?? 0;
}
// Query to fetch all Expense accounts for the dropdown
$expense_accounts = [];
$sql_expense_accounts = "SELECT id, account_name FROM chart_of_accounts WHERE account_type = 'Expense'";
$result_expense_accounts = $conn->query($sql_expense_accounts);

if ($result_expense_accounts) {
    while ($row = $result_expense_accounts->fetch_assoc()) {
        $expense_accounts[] = $row;
    }
} else {
    error_log("Error fetching expense accounts: " . $conn->error);
}

mysqli_close($conn);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Disbursement Management - HFMS</title>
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
            <?php if ($disbursement_id && $disbursement_details): ?>
                <section class="disbursement-details-section card">
                    <a href="disbursement.php" class="back-button">&larr; Back to Disbursements</a>
                    <h2>Disbursement #<?php echo htmlspecialchars($disbursement_details['id']); ?></h2>

                    <div class="overview-cards-container">
                        <div class="card">
                            <span class="card-icon">&#128100;</span>
                            <h3>Recipient</h3>
                            <p><?php echo htmlspecialchars($disbursement_details['user_name']); ?></p>
                        </div>
                        <div class="card">
                            <span class="card-icon">&#128179;</span>
                            <h3>Amount</h3>
                            <p class="amount-text">₱<?php echo number_format($disbursement_details['amount'], 2); ?></p>
                        </div>
                        <div class="card">
                            <span class="card-icon">&#128187;</span>
                            <h3>Date</h3>
                            <p><?php echo htmlspecialchars(date('Y-m-d H:i:s', strtotime($disbursement_details['created_at']))); ?></p>
                        </div>
                        <div class="card">
                            <span class="card-icon">&#128187;</span>
                            <h3>Status</h3>
                            <p class="status-badge status-<?php echo strtolower($disbursement_details['disbursement_status']); ?>"><?php echo htmlspecialchars($disbursement_details['disbursement_status']); ?></p>
                        </div>
                    </div>

                    <div class="details-section">
                        <h3>Itemized Breakdown</h3>
                        <table class="item-table">
                            <thead>
                                <tr>
                                    <th>Item Description</th>
                                    <th>Amount</th>
                                    <th>Reference Number</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($disbursement_items)): ?>
                                    <?php foreach ($disbursement_items as $item): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($item['item_description']); ?></td>
                                            <td>₱<?php echo number_format($item['amount'], 2); ?></td>
                                            <td><?php echo htmlspecialchars($item['reference_number']); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="3" class="no-data">No itemized details found.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    
                    <div class="details-section">
                        <h3>Transaction Description</h3>
                        <p><?php echo nl2br(htmlspecialchars($disbursement_details['description'])); ?></p>
                    </div>

                    <?php if ($linked_request_details): ?>
                        <div class="linked-request-section details-section">
                            <h3>Linked Request Information</h3>
                            <div class="details-grid">
                                <div class="detail-item">
                                    <strong>Request ID:</strong>
                                    <p><?php echo htmlspecialchars($linked_request_details['id']); ?></p>
                                </div>
                                <div class="detail-item">
                                    <strong>Request Type:</strong>
                                    <p><?php echo htmlspecialchars($linked_request_details['request_type']); ?></p>
                                </div>
                                <div class="detail-item">
                                    <strong>Request Status:</strong>
                                    <p class="status-badge status-<?php echo strtolower($linked_request_details['request_status']); ?>"><?php echo htmlspecialchars($linked_request_details['request_status']); ?></p>
                                </div>
                                <div class="detail-item">
                                    <strong>Requester:</strong>
                                    <p><?php echo htmlspecialchars($linked_request_details['requester_name']); ?></p>
                                </div>
                                <div class="detail-item">
                                    <strong>Department:</strong>
                                    <p><?php echo htmlspecialchars($linked_request_details['department_name']); ?></p>
                                </div>
                                <div class="detail-item">
                                    <strong>Expense Account:</strong>
                                    <p><?php echo htmlspecialchars($linked_request_details['expense_account_name'] ?? 'N/A'); ?></p>
                                </div>
                                <div class="detail-item full-width">
                                    <strong>Original Amount:</strong>
                                    <p>₱<?php echo number_format($linked_request_details['amount'], 2); ?></p>
                                </div>
                            </div>
                            <a href="requests.php?id=<?php echo htmlspecialchars($linked_request_details['id']); ?>" class="action-btn primary-btn">View Linked Request</a>
                        </div>
                    <?php endif; ?>

                    <div class="action-buttons-container">
                        <button class="action-btn" onclick="window.location.href='generate_disbursement_report.php?id=<?php echo htmlspecialchars($disbursement_details['id']); ?>'">Generate Report</button>
                    </div>
                </section>
            <?php else: ?>
                <h2>Disbursement Management</h2>
                <div class="overview-cards-container">
                    <div class="card">
                        <span class="card-icon">&#128176;</span>
                        <h3>Total Disbursed (YTD)</h3>
                        <p class="amount-text">₱<?php echo number_format($total_disbursed, 2); ?></p>
                    </div>
                    <div class="card">
                        <span class="card-icon">&#128220;</span>
                        <h3>Pending Payments</h3>
                        <p class="amount-text"><?php echo htmlspecialchars($pending_payments); ?></p>
                    </div>
                    <div class="card">
                        <span class="card-icon">&#128197;</span>
                        <h3>Recently Processed</h3>
                        <p class="amount-text"><?php echo htmlspecialchars($recent_payments); ?></p>
                    </div>
                </div>

                <div class="button-container">
                    <button id="recordDisbursementBtn" class="submit-button">Record New Disbursement</button>
                </div>
            
                <div class="disbursement-table card">
                    <h3>Disbursement History</h3>
                    <div class="filter-container">
                        <input type="text" id="search-bar" placeholder="Search by recipient or description..." />
                        <select id="status-filter">
                            <option value="">All Statuses</option>
                            <option value="Pending">Pending</option>
                            <option value="Disbursed">Disbursed</option>
                            <option value="Failed">Failed</option>
                        </select>
                    </div>

                    <table class="requests-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Request ID</th>
                                <th>Amount</th>
                                <th>Description</th>
                                <th>Disbursement Status</th>
                                <th>Disbursed By</th>
                                <th>Date</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($disbursements)): ?>
                                <tr>
                                    <td colspan="8" class="no-data">No disbursement records found.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($disbursements as $disbursement): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($disbursement['id']); ?></td>
                                        <td><?php echo htmlspecialchars($disbursement['request_id'] ?? 'N/A'); ?></td>
                                        <td><?php echo '₱' . number_format($disbursement['amount'], 2); ?></td>
                                        <td><?php echo htmlspecialchars($disbursement['description']); ?></td>
                                        <td>
                                            <span class="status-badge status-<?php echo strtolower($disbursement['disbursement_status']); ?>">
                                                <?php echo htmlspecialchars($disbursement['disbursement_status']); ?>
                                            </span>
                                        </td>
                                        <td><?php echo htmlspecialchars($disbursement['user_name']); ?></td>
                                        <td><?php echo htmlspecialchars(date('Y-m-d', strtotime($disbursement['created_at']))); ?></td>
                                        <td class="table-actions">
                                            <a href="disbursement.php?id=<?php echo htmlspecialchars($disbursement['id']); ?>" class="view-details-btn">View Details</a>
                                            <?php if ($disbursement['disbursement_status'] === 'Pending'): ?>
                                                <button class="action-btn process-payment-btn" onclick="processDisbursement(<?php echo htmlspecialchars($disbursement['id']); ?>)">Process Payment</button>
                                                <button class="action-btn danger-btn cancel-disbursement-btn" onclick="cancelDisbursement(<?php echo htmlspecialchars($disbursement['id']); ?>)">Cancel</button>
                                            <?php endif; ?>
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

    <div id="disbursementModal" class="modal">
        <div class="modal-content">
            <span class="close-button">&times;</span>
            <h3>Record New Disbursement</h3>
            <form id="disbursementForm" action="disbursement-process.php" method="POST">
                <div class="form-group">
                    <label for="request_id">Request ID (Optional):</label>
                    <input type="number" id="request_id" name="request_id" class="form-control" value="<?php echo htmlspecialchars($request_details_for_form['id'] ?? ''); ?>">
                </div>
                <div class="form-group">
                    <label for="disbursement_description">Overall Description:</label>
                    <textarea id="disbursement_description" name="description" rows="3" class="form-control" required><?php echo htmlspecialchars($request_details_for_form['description'] ?? ''); ?></textarea>
                </div>

                <div class="form-group">
                    <label for="expense_account_id">Expense Account:</label>
                    <select id="expense_account_id" name="expense_account_id" class="form-control" required>
                        <option value="">-- Select Expense Account --</option>
                        <?php foreach ($expense_accounts as $account): ?>
                            <option value="<?php echo htmlspecialchars($account['id']); ?>"
                                <?php echo ($request_details_for_form['expense_account_id'] ?? '') == $account['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($account['account_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <h4>Disbursement Items</h4>
                <div id="disbursement-items-container">
                    <?php if ($request_details_for_form): ?>
                        <div class="disbursement-item-row">
                            <div class="form-group">
                                <label>Item Description:</label>
                                <input type="text" name="item_description[]" class="form-control" value="<?php echo htmlspecialchars($request_details_for_form['request_type'] ?? ''); ?>" required>
                            </div>
                            <div class="form-group">
                                <label>Amount:</label>
                                <input type="number" name="item_amount[]" step="0.01" class="form-control" value="<?php echo htmlspecialchars($request_details_for_form['amount'] ?? ''); ?>" required>
                            </div>
                            <div class="form-group">
                                <label>Reference Number:</label>
                                <input type="text" name="item_reference[]" class="form-control" required>
                            </div>
                            <button type="button" class="remove-item-button">Remove</button>
                        </div>
                    <?php else: ?>
                        <div class="disbursement-item-row">
                            <div class="form-group">
                                <label>Item Description:</label>
                                <input type="text" name="item_description[]" class="form-control" required>
                            </div>
                            <div class="form-group">
                                <label>Amount:</label>
                                <input type="number" name="item_amount[]" step="0.01" class="form-control" required>
                            </div>
                            <div class="form-group">
                                <label>Reference Number:</label>
                                <input type="text" name="item_reference[]" class="form-control" required>
                            </div>
                            <button type="button" class="remove-item-button">Remove</button>
                        </div>
                    <?php endif; ?>
                </div>
                <button type="button" id="addItemBtn" class="add-item-button">Add Item</button>
                
                <div class="form-actions">
                    <button type="submit" class="submit-button">Record & Process Payment</button>
                </div>
            </form>
        </div>
    </div>
    
    <script src="./js/dashboard.js"></script>
    <script>
        // Get modal elements
        const disbursementModal = document.getElementById("disbursementModal");
        const recordDisbursementBtn = document.getElementById("recordDisbursementBtn");
        const closeButton = disbursementModal.querySelector(".close-button");
        const disbursementForm = document.getElementById("disbursementForm");
        const disbursementItemsContainer = document.getElementById("disbursement-items-container");
        const addItemBtn = document.getElementById("addItemBtn");

        // Function to add a new item row
        function createDisbursementItem(itemDescription = '', itemAmount = '') {
            const itemHtml = `
                <div class="disbursement-item-row">
                    <div class="form-group">
                        <label>Item Description:</label>
                        <input type="text" name="item_description[]" class="form-control" value="${itemDescription}" required>
                    </div>
                    <div class="form-group">
                        <label>Amount:</label>
                        <input type="number" name="item_amount[]" step="0.01" class="form-control" value="${itemAmount}" required>
                    </div>
                    <div class="form-group">
                        <label>Reference Number:</label>
                        <input type="text" name="item_reference[]" class="form-control" required>
                    </div>
                    <button type="button" class="remove-item-button">Remove</button>
                </div>
            `;
            disbursementItemsContainer.insertAdjacentHTML('beforeend', itemHtml);
        }

        // Initial item on modal open
        function resetModal() {
            disbursementForm.reset();
            disbursementItemsContainer.innerHTML = '';
            // Add one initial item row for a clean start
            createDisbursementItem();
        }

        // Open modal
        if (recordDisbursementBtn) {
            recordDisbursementBtn.onclick = function() {
                resetModal();
                disbursementModal.style.display = "block";
            }
        }
        
        // Close modal
        if (closeButton) {
            closeButton.onclick = function() {
                disbursementModal.style.display = "none";
            }
        }
        window.onclick = function(event) {
            if (event.target == disbursementModal) {
                disbursementModal.style.display = "none";
            }
        }

        // Add and remove item buttons
        if (addItemBtn) {
            addItemBtn.onclick = function() {
                createDisbursementItem();
            }
        }

        if (disbursementItemsContainer) {
            disbursementItemsContainer.addEventListener('click', function(event) {
                if (event.target.classList.contains('remove-item-button')) {
                    // Do not allow removal of the last item
                    if (disbursementItemsContainer.querySelectorAll('.disbursement-item-row').length > 1) {
                        event.target.closest('.disbursement-item-row').remove();
                    } else {
                        alert('You must have at least one disbursement item.');
                    }
                }
            });
        }

        // Handle form submission with fetch
        if (disbursementForm) {
            disbursementForm.addEventListener('submit', function(event) {
                event.preventDefault(); // Prevent default form submission

                const formData = new FormData(disbursementForm);

                fetch('disbursement-process.php', {
                    method: 'POST',
                    body: formData
                })
                .then(response => {
                    if (!response.ok) {
                        throw new Error('Network response was not ok');
                    }
                    return response.json();
                })
                .then(data => {
                    if (data.success) {
                        alert(data.message);
                        disbursementModal.style.display = "none";
                        window.location.href = 'disbursement.php?id=' + data.disbursement_id;
                    } else {
                        alert("Failed to record disbursement: " + data.message);
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert("An error occurred. Please try again.");
                });
            });
        }
        
        // --- Search and Filter Functionality (Client-Side) ---
        const searchBar = document.getElementById('search-bar');
        const statusFilter = document.getElementById('status-filter');
        const tableBody = document.querySelector('.requests-table tbody');
        const tableRows = tableBody.querySelectorAll('tr');

        function filterAndSearch() {
            const searchValue = searchBar.value.toLowerCase();
            const selectedStatus = statusFilter.value;

            const noDataRow = tableBody.querySelector('.no-data');
            if (noDataRow) {
                noDataRow.style.display = 'none';
            }
            
            let found = false;

            tableRows.forEach(row => {
                const recipient = row.cells[5].textContent.toLowerCase(); // Updated index
                const description = row.cells[3].textContent.toLowerCase();
                const disbursementStatus = row.cells[4].querySelector('.status-badge')?.textContent.trim();

                const matchesSearch = recipient.includes(searchValue) || description.includes(searchValue);
                const matchesFilter = selectedStatus === '' || disbursementStatus === selectedStatus;

                if (matchesSearch && matchesFilter) {
                    row.style.display = '';
                    found = true;
                } else {
                    row.style.display = 'none';
                }
            });

            if (!found && noDataRow) {
                noDataRow.style.display = '';
            }
        }
        
        if (searchBar && statusFilter) {
            searchBar.addEventListener('keyup', filterAndSearch);
            statusFilter.addEventListener('change', filterAndSearch);
        }

        // --- Check URL for request_id, populate, and open modal ---
        document.addEventListener('DOMContentLoaded', () => {
            const urlParams = new URLSearchParams(window.location.search);
            const requestId = urlParams.get('request_id');
            const requestIdInput = document.getElementById('request_id');
            const disbursementModal = document.getElementById('disbursementModal');
            const expenseAccountSelect = document.getElementById('expense_account_id');

            if (requestId && requestIdInput && expenseAccountSelect) {
                // The PHP code now handles populating the values, we just need to ensure the modal opens
                disbursementModal.style.display = 'block';
            }
        });

        // --- UPDATED: Process Payment Function ---
        function processDisbursement(disbursementId) {
            if (confirm('Are you sure you want to process this payment?')) {
                fetch('disbursement-process.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `disbursement_id=${disbursementId}&action=process` // Send the ID and the 'action'
                })
                .then(response => {
                    if (!response.ok) {
                        // Handle non-200 HTTP responses
                        throw new Error('Network response was not ok ' + response.statusText);
                    }
                    return response.json();
                })
                .then(data => {
                    if (data.success) {
                        alert('Payment processed successfully!');
                        window.location.reload(); // Reload the page
                    } else {
                        alert('Failed to process payment: ' + data.message);
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('An error occurred while processing the payment.');
                });
            }
        }

        // --- NEW: Cancel Disbursement Function ---
        function cancelDisbursement(disbursementId) {
            if (confirm('Are you sure you want to cancel this disbursement? This action cannot be undone.')) {
                fetch('disbursement-process.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `disbursement_id=${disbursementId}&action=cancel`
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        alert('Disbursement successfully cancelled!');
                        window.location.reload();
                    } else {
                        alert('Failed to cancel disbursement: ' + data.message);
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('An error occurred while cancelling the disbursement.');
                });
            }
        }
    </script>
</body>
</html>