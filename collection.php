<?php
session_start();
include_once 'db_connect.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'Accountant') {
    header("Location: login.php");
    exit();
}

$full_name = $_SESSION['full_name'];
$conn = connection();

// --- Get summary data ---
$sql_total_collections = "SELECT SUM(amount) AS total FROM collections WHERE YEAR(created_at) = YEAR(CURDATE())";
$result_total = mysqli_query($conn, $sql_total_collections);
$total_collections = mysqli_fetch_assoc($result_total)['total'] ?? 0;

$sql_outstanding = "SELECT SUM(amount) AS outstanding FROM accounts_receivable WHERE status IN ('Pending', 'Partially Paid', 'Overdue')";
$result_outstanding = mysqli_query($conn, $sql_outstanding);
$total_outstanding = mysqli_fetch_assoc($result_outstanding)['outstanding'] ?? 0;

$sql_recent_collections = "SELECT * FROM collections ORDER BY created_at DESC LIMIT 5";
$result_recent = mysqli_query($conn, $sql_recent_collections);
$recent_collections = [];
if ($result_recent && mysqli_num_rows($result_recent) > 0) {
    while ($row = mysqli_fetch_assoc($result_recent)) {
        $recent_collections[] = $row;
    }
}

// --- Get all outstanding AR records for the dropdown ---
$sql_outstanding_ar = "SELECT id, invoice_id, payer_name, amount FROM accounts_receivable WHERE status IN ('Pending', 'Partially Paid', 'Overdue') ORDER BY created_at DESC";
$result_outstanding_ar = mysqli_query($conn, $sql_outstanding_ar);
$outstanding_ar = [];
if ($result_outstanding_ar && mysqli_num_rows($result_outstanding_ar) > 0) {
    while ($row = mysqli_fetch_assoc($result_outstanding_ar)) {
        $outstanding_ar[] = $row;
    }
}

// --- Get all collection records for the table ---
$sql_all_collections = "SELECT c.*, u.full_name AS collected_by_name FROM collections c JOIN users u ON c.created_by = u.id ORDER BY c.created_at DESC";
$result_all = mysqli_query($conn, $sql_all_collections);

$all_collections = [];
if ($result_all && mysqli_num_rows($result_all) > 0) {
    while ($row = mysqli_fetch_assoc($result_all)) {
        $all_collections[] = $row;
    }
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Collections - HFMS</title>
    <link rel="stylesheet" href="./css/dashboard.css" />
    <style>
        .summary-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 20px;
        }
        .summary-card {
            background-color: #fff;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            text-align: center;
        }
        .summary-card h3 {
            margin-top: 0;
            font-size: 1.2rem;
            color: #555;
        }
        .summary-card p {
            font-size: 2rem;
            font-weight: bold;
            color: #333;
        }
        .form-section {
            background-color: #fff;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            margin-bottom: 20px;
        }
        .form-section h2 {
            margin-top: 0;
            border-bottom: 2px solid #eee;
            padding-bottom: 10px;
            margin-bottom: 20px;
        }
        .collections-table {
            width: 100%;
        }
        /* Style for consistent buttons and links */
        .action-btn, .primary-btn {
            display: inline-block;
            background-color: #4CAF50; /* Green */
            color: white;
            padding: 8px 12px;
            border: none;
            border-radius: 4px;
            text-decoration: none;
            font-size: 14px;
            cursor: pointer;
            transition: background-color 0.3s, transform 0.2s, box-shadow 0.2s;
            white-space: nowrap;
        }
        .action-btn:hover, .primary-btn:hover {
            background-color: #0056b3; /* Mas matingkad na asul */
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.2); /* Mas matingkad na anino */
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
            <a href="disbursement.php">
                <span class="icon">&#128179;</span> Disbursement
            </a>
            <a href="collection.php" class="active">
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
            <h1>Collection Management</h1>

            <section class="summary-cards">
                <div class="summary-card">
                    <h3>Total Collections (This Year)</h3>
                    <p>₱<?php echo number_format($total_collections, 2); ?></p>
                </div>
                <div class="summary-card">
                    <h3>Total Outstanding</h3>
                    <p>₱<?php echo number_format($total_outstanding, 2); ?></p>
                </div>
                <div class="summary-card">
                    <h3>Recently Collected</h3>
                    <ul>
                        <?php if (!empty($recent_collections)): ?>
                            <?php foreach ($recent_collections as $rc): ?>
                                <li><?php echo htmlspecialchars($rc['payer_name']); ?> - ₱<?php echo number_format($rc['amount'], 2); ?></li>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <li>No recent collections.</li>
                        <?php endif; ?>
                    </ul>
                </div>
            </section>

            <section class="form-section">
                <h2>Record New Collection</h2>
                <form id="recordCollectionForm" action="process_collection.php" method="POST">
                    

                    <div class="form-group">
                        <label for="payer_name">Payer Name</label>
                        <input type="text" id="payer_name" name="payer_name" required />
                    </div>
                    
                    <div class="form-group">
                        <label for="payer_type">Payer Type</label>
                        <select id="payer_type" name="payer_type" required>
                            <option value="">Select Payer Type</option>
                            <option value="Patient">Patient</option>
                            <option value="Insurance">Insurance</option>
                            <option value="HMO">HMO</option>
                            <option value="Government Agency">Government Agency</option>
                            <option value="Other">Other</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="date_received">Date Received</label>
                        <input type="date" id="date_received" name="date_received" required />
                    </div>
                    
                    <div class="form-group">
                        <label for="amount">Amount</label>
                        <input type="number" id="amount" name="amount" step="0.01" required />
                    </div>
                    <div class="form-group">
                        <label for="payment_method">Payment Method</label>
                        <select id="payment_method" name="payment_method" required>
                            <option value="">Select Method</option>
                            <option value="Cash">Cash</option>
                            <option value="Bank Transfer">Bank Transfer</option>
                            <option value="Check">Check</option>
                            <option value="Card">Card</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="reference_number">Reference Number</label>
                        <input type="text" id="reference_number" name="reference_number" />
                    </div>
                    <div class="form-group">
                        <label for="description">Description</label>
                        <textarea id="description" name="description" rows="3"></textarea>
                    </div>
                    <button type="submit" class="primary-btn">Record Payment</button>
                </form>
            </section>

            <section class="card requests-list-section">
                <h2>Collection History</h2>
                <div class="filter-container">
                    <input type="text" id="search-bar" placeholder="Search by Payer, ID, or amount..." />
                    <select id="payer-type-filter">
                        <option value="">All Payer Types</option>
                        <option value="Patient">Patient</option>
                        <option value="Insurance">Insurance</option>
                        <option value="HMO">HMO</option>
                        <option value="Government Agency">Government Agency</option>
                        <option value="Other">Other</option>
                    </select>
                </div>
                <table class="requests-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Date</th>
                            <th>Payer</th>
                            <th>Payer Type</th>
                            <th>Amount</th>
                            <th>Method</th>
                            <th>Reference #</th>
                            <th>Collected By</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody id="collections-table-body">
                        <?php if (count($all_collections) > 0): ?>
                            <?php foreach ($all_collections as $collection): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($collection['id']); ?></td>
                                    <td><?php echo htmlspecialchars($collection['created_at']); ?></td>
                                    <td><?php echo htmlspecialchars($collection['payer_name']); ?></td>
                                    <td><?php echo htmlspecialchars($collection['payer_type']); ?></td>
                                    <td>₱<?php echo number_format(htmlspecialchars($collection['amount']), 2); ?></td>
                                    <td><?php echo htmlspecialchars($collection['payment_method']); ?></td>
                                    <td><?php echo htmlspecialchars($collection['reference_number']); ?></td>
                                    <td><?php echo htmlspecialchars($collection['collected_by_name']); ?></td>
                                    <td class="table-actions">
                                        <a href="collection_details.php?id=<?php echo htmlspecialchars($collection['id']); ?>" class="action-btn">View Details</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="9">No collection records found.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </section>
        </main>
    </div>

    <script src="./js/dashboard.js"></script>
    <script>
    document.addEventListener('DOMContentLoaded', function() {
    // Handle form submission via AJAX
    const form = document.getElementById('recordCollectionForm');
    form.addEventListener('submit', function(e) {
        e.preventDefault(); // This is crucial to prevent the page from reloading

        const formData = new FormData(this);

        fetch(this.action, {
            method: 'POST',
            body: formData
        })
        .then(response => {
            // Check if the response is OK and then parse it as JSON
            if (!response.ok) {
                // If the response is not a JSON, handle it as a general error.
                // This prevents the "Unexpected token '<'" error.
                throw new Error(`HTTP error! Status: ${response.status}`);
            }
            return response.json();
        })
        .then(data => {
            if (data.success) {
                alert(data.message); // Show the success message
                window.location.reload(); // Reload the page to update the table
            } else {
                alert("Error: " + data.message); // Show the error message from the server
            }
        })
        .catch(error => {
            console.error('Fetch Error:', error);
            // Alert a more user-friendly message
            alert('An unexpected error occurred. Please try again or check the console for details.');
        });
    });

    // --- Search and Filter Functionality (no changes needed here) ---
    const searchBar = document.getElementById('search-bar');
    const payerTypeFilter = document.getElementById('payer-type-filter');
    const tableBody = document.getElementById('collections-table-body');
    const rows = tableBody.getElementsByTagName('tr');

    const filterTable = () => {
        const searchValue = searchBar.value.toLowerCase();
        const payerTypeValue = payerTypeFilter.value.toLowerCase();

        let hasVisibleRows = false;

        for (let i = 0; i < rows.length; i++) {
            const row = rows[i];
            
            // Skip the "No records found" row if it exists
            if (row.cells.length <= 1) {
                continue;
            }
            
            const id = row.cells[0].textContent.toLowerCase();
            const payer = row.cells[2].textContent.toLowerCase();
            const payerType = row.cells[3].textContent.toLowerCase();
            const amount = row.cells[4].textContent.toLowerCase();
            
            const matchesSearch = id.includes(searchValue) || payer.includes(searchValue) || amount.includes(searchValue);
            const matchesPayerType = (payerTypeValue === '' || payerType === payerTypeValue);

            if (matchesSearch && matchesPayerType) {
                row.style.display = '';
                hasVisibleRows = true;
            } else {
                row.style.display = 'none';
            }
        }

        // Handle "No records found" message
        const noRecordsRow = document.getElementById('no-records-row');
        if (noRecordsRow) {
            noRecordsRow.style.display = hasVisibleRows ? 'none' : 'table-row';
        }
    };

    searchBar.addEventListener('keyup', filterTable);
    payerTypeFilter.addEventListener('change', filterTable);

    // Initial filter on page load
    filterTable();
});
</body>
</html>