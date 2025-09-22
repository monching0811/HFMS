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

// --- Summary Data Queries (Updated to handle Overdue status) ---

// Total Accounts Payable (including overdue and pending)
$sql_total_ap = "SELECT SUM(amount) AS total_ap FROM accounts_payable WHERE status != 'Paid'";
$result_total_ap = mysqli_query($conn, $sql_total_ap);
$total_ap = mysqli_fetch_assoc($result_total_ap)['total_ap'] ?? 0;

// Total Accounts Receivable (including overdue and outstanding)
$sql_total_ar = "SELECT SUM(amount) AS total_ar FROM accounts_receivable WHERE status != 'Paid'";
$result_total_ar = mysqli_query($conn, $sql_total_ar);
$total_ar = mysqli_fetch_assoc($result_total_ar)['total_ar'] ?? 0;

// Overdue Accounts Payable
$sql_overdue_ap = "SELECT SUM(amount) AS overdue_ap FROM accounts_payable WHERE due_date < CURDATE() AND status != 'Paid'";
$result_overdue_ap = mysqli_query($conn, $sql_overdue_ap);
$overdue_ap = mysqli_fetch_assoc($result_overdue_ap)['overdue_ap'] ?? 0;

// Overdue Accounts Receivable
$sql_overdue_ar = "SELECT SUM(amount) AS overdue_ar FROM accounts_receivable WHERE due_date < CURDATE() AND status != 'Paid'";
$result_overdue_ar = mysqli_query($conn, $sql_overdue_ar);
$overdue_ar = mysqli_fetch_assoc($result_overdue_ar)['overdue_ar'] ?? 0;

// --- Get All Accounts Payable Records (with calculated status) ---
$sql_ap_records = "
    SELECT 
        id, 
        invoice_id, 
        vendor, 
        description, 
        amount, 
        due_date,
        CASE
            WHEN status = 'Paid' THEN 'Paid'
            WHEN due_date < CURDATE() THEN 'Overdue'
            ELSE 'Pending'
        END AS status_computed
    FROM accounts_payable
    ORDER BY due_date ASC
";
$result_ap = mysqli_query($conn, $sql_ap_records);
$ap_records = [];
if ($result_ap) {
    while ($row = mysqli_fetch_assoc($result_ap)) {
        $ap_records[] = $row;
    }
}

// --- Get All Accounts Receivable Records (with calculated status) ---
$sql_ar_records = "
    SELECT 
        id, 
        invoice_id, 
        payer_name, 
        description, 
        amount, 
        due_date,
        status,
        CASE
            WHEN status = 'Paid' THEN 'Paid'
            WHEN status = 'Partially Paid' THEN 'Partially Paid'
            WHEN due_date < CURDATE() AND status != 'Paid' THEN 'Overdue'
            ELSE 'Outstanding'
        END AS status_computed
    FROM accounts_receivable
    ORDER BY due_date ASC
";
$result_ar = mysqli_query($conn, $sql_ar_records);
$ar_records = [];
if ($result_ar) {
    while ($row = mysqli_fetch_assoc($result_ar)) {
        $ar_records[] = $row;
    }
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AP/AR - HFMS</title>
    <link rel="stylesheet" href="./css/dashboard.css">
    <style>
        /* Consistent Button and Filter Styles */
        .primary-btn, .action-btn {
            display: inline-block;
            background-color: #4CAF50; /* Green initial color */
            color: white;
            padding: 8px 12px;
            border: none;
            border-radius: 4px;
            text-decoration: none;
            font-size: 14px;
            cursor: pointer;
            transition: background-color 0.3s;
        }
        .primary-btn:hover, .action-btn:hover {
            background-color: #0056b3; /* Darker blue on hover */
        }
        
        .filter-container {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
            flex-wrap: wrap;
        }
        .filter-container input[type="text"],
        .filter-container select {
            padding: 8px;
            border: 1px solid #ccc;
            border-radius: 4px;
            font-size: 14px;
            flex: 1;
        }

        /* Existing CSS for layout and cards */
        .summary-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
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
        .overdue-card {
            background-color: #fcebeb;
            border: 1px solid #e57373;
        }
        .section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }
        .status-tag {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 12px;
            color: white;
            font-size: 0.8rem;
            font-weight: bold;
            text-transform: uppercase;
        }
        .status-tag.paid { background-color: #4CAF50; }
        .status-tag.pending { background-color: #ff9800; }
        .status-tag.overdue { background-color: #f44336; }
        .status-tag.outstanding { background-color: #ff9800; }
        .status-tag.partially-paid { background-color: #2196f3; }

        /* Modal Styles */
        .modal {
            display: none; /* Hidden by default */
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            overflow: auto;
            background-color: rgba(0,0,0,0.4); /* Black w/ opacity */
            justify-content: center;
            align-items: center;
        }
        .modal-content {
            background-color: #fefefe;
            padding: 20px;
            border: 1px solid #888;
            width: 90%;
            max-width: 500px;
            border-radius: 8px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.3);
            position: relative;
        }
        .close-btn {
            color: #aaa;
            float: right;
            font-size: 28px;
            font-weight: bold;
        }
        .close-btn:hover,
        .close-btn:focus {
            color: black;
            text-decoration: none;
            cursor: pointer;
        }
    </style>
</head>
<body>
    <header class="top-header">
        <div class="logo-container">
            <img src="./images/bcp-logo.png" alt="BCP Logo" class="logo">
            <h1>HFMS</h1>
        </div>
        <div class="user-info-container">
            <div class="profile-dropdown" id="profile-dropdown">
                <div class="profile-info">
                    <span class="profile-name">Hi, <?php echo htmlspecialchars($full_name); ?>!</span>
                    <span class="profile-icon">&#9660;</span>
                </div>
                <div class="dropdown-menu">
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
            <a href="collection.php">
                <span class="icon">&#128184;</span> Collection
            </a>
            <a href="general-ledger.php">
                <span class="icon">&#128220;</span> General Ledger
            </a>
            <a href="ap_ar.php" class="active">
                <span class="icon">&#128187;</span> AP/AR
            </a>
            <a href="#">
                <span class="icon">&#128202;</span> Reports
            </a>
        </aside>

        <main class="main-content">
            <h1>Accounts Payable & Receivable</h1>

            <section class="summary-cards">
                <div class="summary-card">
                    <h3>Total Money Owed by Hospital (AP)</h3>
                    <p>₱<?php echo number_format($total_ap, 2); ?></p>
                </div>
                <div class="summary-card">
                    <h3>Total Money Owed to Hospital (AR)</h3>
                    <p>₱<?php echo number_format($total_ar, 2); ?></p>
                </div>
                <div class="summary-card overdue-card">
                    <h3>Overdue Payments (AP)</h3>
                    <p>₱<?php echo number_format($overdue_ap, 2); ?></p>
                </div>
                <div class="summary-card overdue-card">
                    <h3>Overdue Collections (AR)</h3>
                    <p>₱<?php echo number_format($overdue_ar, 2); ?></p>
                </div>
            </section>
            
            <hr>
            
            <section class="card requests-list-section">
                <div class="section-header">
                    <h2>Accounts Payable</h2>
                    <button class="primary-btn" id="add-ap-btn">Add New Bill</button>
                </div>
                <div class="filter-container">
                    <input type="text" id="ap-search-bar" placeholder="Search Payables..." />
                    <select id="ap-status-filter">
                        <option value="">All Statuses</option>
                        <option value="Pending">Pending</option>
                        <option value="Paid">Paid</option>
                        <option value="Overdue">Overdue</option>
                    </select>
                </div>
                <table class="requests-table">
                    <thead>
                        <tr>
                            <th>Invoice ID</th>
                            <th>Vendor</th>
                            <th>Description</th>
                            <th>Amount</th>
                            <th>Due Date</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody id="ap-table-body">
                        <?php if (count($ap_records) > 0): ?>
                            <?php foreach ($ap_records as $record): ?>
                                <tr data-status="<?php echo htmlspecialchars(strtolower($record['status_computed'])); ?>">
                                    <td><?php echo htmlspecialchars($record['invoice_id']); ?></td>
                                    <td><?php echo htmlspecialchars($record['vendor']); ?></td>
                                    <td><?php echo htmlspecialchars($record['description']); ?></td>
                                    <td>₱<?php echo number_format(htmlspecialchars($record['amount']), 2); ?></td>
                                    <td><?php echo htmlspecialchars($record['due_date']); ?></td>
                                    <td><span class="status-tag <?php echo strtolower($record['status_computed']); ?>"><?php echo htmlspecialchars($record['status_computed']); ?></span></td>
                                    <td class="table-actions">
                                        <a href="invoice_details.php?id=<?php echo htmlspecialchars($record['id']); ?>&type=payable" class="action-btn">View Details</a>
                                        <?php if ($record['status_computed'] !== 'Paid'): ?>
                                            <a href="#" class="primary-btn pay-now-btn" data-id="<?php echo htmlspecialchars($record['id']); ?>" data-invoice-id="<?php echo htmlspecialchars($record['invoice_id']); ?>" data-amount="<?php echo htmlspecialchars($record['amount']); ?>">Pay Now</a>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7">No accounts payable records found.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </section>
            
            <hr>
            
            <section class="card requests-list-section">
                <div class="section-header">
                    <h2>Accounts Receivable</h2>
                    <button class="primary-btn" id="add-ar-btn">Add New Invoice</button>
                </div>
                <div class="filter-container">
                    <input type="text" id="ar-search-bar" placeholder="Search Receivables..." />
                    <select id="ar-status-filter">
                        <option value="">All Statuses</option>
                        <option value="Outstanding">Outstanding</option>
                        <option value="Partially Paid">Partially Paid</option>
                        <option value="Paid">Paid</option>
                        <option value="Overdue">Overdue</option>
                    </select>
                </div>
                <table class="requests-table">
                    <thead>
                        <tr>
                            <th>Invoice ID</th>
                            <th>Customer/Payer</th>
                            <th>Description</th>
                            <th>Amount</th>
                            <th>Due Date</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody id="ar-table-body">
                        <?php if (count($ar_records) > 0): ?>
                            <?php foreach ($ar_records as $record): ?>
                                <tr data-status="<?php echo htmlspecialchars(strtolower(str_replace(' ', '-', $record['status_computed']))); ?>">
                                    <td><?php echo htmlspecialchars($record['invoice_id']); ?></td>
                                    <td><?php echo htmlspecialchars($record['payer_name']); ?></td>
                                    <td><?php echo htmlspecialchars($record['description']); ?></td>
                                    <td>₱<?php echo number_format(htmlspecialchars($record['amount']), 2); ?></td>
                                    <td><?php echo htmlspecialchars($record['due_date']); ?></td>
                                    <td><span class="status-tag <?php echo strtolower(str_replace(' ', '-', $record['status_computed'])); ?>"><?php echo htmlspecialchars($record['status_computed']); ?></span></td>
                                    <td class="table-actions">
                                        <a href="invoice_details.php?id=<?php echo htmlspecialchars($record['id']); ?>&type=receivable" class="action-btn">View Details</a>
                                        <?php if ($record['status_computed'] !== 'Paid'): ?>
                                            <a href="record_payment.php?id=<?php echo htmlspecialchars($record['id']); ?>" class="primary-btn">Record Payment</a>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7">No accounts receivable records found.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </section>

        </main>
    </div>

    <div id="payNowModal" class="modal">
        <div class="modal-content">
            <span class="close-btn">&times;</span>
            <h2>Record Payment for Invoice <span id="pay-now-invoice-id"></span></h2>
            <form id="pay-now-form" action="process_payment.php" method="POST">
                <input type="hidden" name="ap_id" id="pay-now-ap-id">

                <div class="form-group">
                    <label for="paid-amount">Amount to Pay</label>
                    <input type="number" id="pay-now-amount" name="paid_amount" step="0.01" required readonly>
                </div>

                <div class="form-group">
                    <label for="payment-method">Payment Method</label>
                    <input type="text" id="pay-now-method" name="payment_method" required>
                </div>

                <div class="form-group">
                    <label for="transaction-date">Transaction Date</label>
                    <input type="date" id="pay-now-date" name="transaction_date" required>
                </div>
                
                <button type="submit" class="primary-btn">Confirm Payment</button>
            </form>
        </div>
    </div>

    <div id="addInvoiceModal" class="modal">
        <div class="modal-content">
            <span class="close-btn">&times;</span>
            <h2 id="modal-title"></h2>
            <form id="add-invoice-form">
                <input type="hidden" name="invoice_type" id="modal-invoice-type">
                
                <div class="form-group">
                    <label for="invoice_id">Invoice ID</label>
                    <input type="text" id="modal-invoice-id" name="invoice_id" required>
                </div>
                
                <div class="form-group" id="vendor-group">
                    <label for="vendor">Vendor Name</label>
                    <input type="text" id="modal-vendor" name="vendor">
                </div>
                
                <div class="form-group" id="payer-group" style="display:none;">
                    <label for="payer_name">Customer/Payer Name</label>
                    <input type="text" id="modal-payer-name" name="payer_name">
                </div>

                <div class="form-group">
                    <label for="description">Description</label>
                    <textarea id="modal-description" name="description" rows="3" required></textarea>
                </div>
                
                <div class="form-group">
                    <label for="amount">Amount</label>
                    <input type="number" id="modal-amount" name="amount" step="0.01" required>
                </div>

                <div class="form-group">
                    <label for="due_date">Due Date</label>
                    <input type="date" id="modal-due-date" name="due_date" required>
                </div>
                
                <div class="form-group">
                    <label for="status">Status</label>
                    <select id="modal-status" name="status" required>
                        <option value="Outstanding" selected>Outstanding</option>
                        <option value="Partially Paid">Partially Paid</option>
                        <option value="Paid">Paid</option>
                    </select>
                </div>

                <button type="submit" class="primary-btn">Record Invoice</button>
            </form>
        </div>
    </div>

    <script src="./js/dashboard.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const setupTableFilters = (searchBarId, filterId, tableBodyId) => {
                const searchBar = document.getElementById(searchBarId);
                const statusFilter = document.getElementById(filterId);
                const tableBody = document.getElementById(tableBodyId);
                const rows = tableBody.getElementsByTagName('tr');

                const filterTable = () => {
                    const searchValue = searchBar.value.toLowerCase();
                    const statusValue = statusFilter.value.toLowerCase();

                    let foundRecords = false;

                    for (let i = 0; i < rows.length; i++) {
                        const row = rows[i];
                        if (row.cells.length <= 1) {
                            continue;
                        }

                        const textContent = row.textContent.toLowerCase();
                        const rowStatus = row.getAttribute('data-status');

                        const matchesSearch = textContent.includes(searchValue);
                        const matchesStatus = statusValue === '' || rowStatus === statusValue;

                        if (matchesSearch && matchesStatus) {
                            row.style.display = '';
                            foundRecords = true;
                        } else {
                            row.style.display = 'none';
                        }
                    }

                    // Check if the "no records found" row should be shown
                    const noRecordsRow = tableBody.querySelector('.no-records');
                    if (!foundRecords && !noRecordsRow) {
                        const newRow = document.createElement('tr');
                        newRow.classList.add('no-records');
                        newRow.innerHTML = `<td colspan="7">No records found.</td>`;
                        tableBody.appendChild(newRow);
                    } else if (foundRecords && noRecordsRow) {
                        noRecordsRow.remove();
                    }
                };
                
                searchBar.addEventListener('keyup', filterTable);
                statusFilter.addEventListener('change', filterTable);
            };

            setupTableFilters('ap-search-bar', 'ap-status-filter', 'ap-table-body');
            setupTableFilters('ar-search-bar', 'ar-status-filter', 'ar-table-body');

            // --- Modal Logic for Add Invoice ---
            const addInvoiceModal = document.getElementById("addInvoiceModal");
            const apBtn = document.getElementById("add-ap-btn");
            const arBtn = document.getElementById("add-ar-btn");
            const closeAddInvoiceBtn = addInvoiceModal.querySelector(".close-btn");
            const modalTitle = document.getElementById("modal-title");
            const addInvoiceForm = document.getElementById("add-invoice-form");
            const invoiceTypeInput = document.getElementById("modal-invoice-type");
            const vendorGroup = document.getElementById("vendor-group");
            const payerGroup = document.getElementById("payer-group");
            
            apBtn.onclick = function() {
                addInvoiceModal.style.display = "flex";
                modalTitle.textContent = "Add New Accounts Payable Invoice";
                invoiceTypeInput.value = "ap";
                vendorGroup.style.display = "block";
                payerGroup.style.display = "none";
                document.getElementById('modal-vendor').setAttribute('required', 'required');
                document.getElementById('modal-payer-name').removeAttribute('required');
            }
            
            arBtn.onclick = function() {
                addInvoiceModal.style.display = "flex";
                modalTitle.textContent = "Add New Accounts Receivable Invoice";
                invoiceTypeInput.value = "ar";
                vendorGroup.style.display = "none";
                payerGroup.style.display = "block";
                document.getElementById('modal-payer-name').setAttribute('required', 'required');
                document.getElementById('modal-vendor').removeAttribute('required');
            }

            closeAddInvoiceBtn.onclick = function() {
                addInvoiceModal.style.display = "none";
                addInvoiceForm.reset();
            }

            window.onclick = function(event) {
                if (event.target == addInvoiceModal) {
                    addInvoiceModal.style.display = "none";
                    addInvoiceForm.reset();
                }
            }

            // AJAX Form submission for Add Invoice
            addInvoiceForm.addEventListener('submit', function(e) {
                e.preventDefault();

                const formData = new FormData(addInvoiceForm);
                
                fetch('add_invoice.php', {
                    method: 'POST',
                    body: formData
                })
                .then(response => response.text())
                .then(data => {
                    if (data.includes("Invoice recorded successfully!")) {
                        alert("Invoice recorded successfully!");
                        addInvoiceModal.style.display = "none";
                        addInvoiceForm.reset();
                        location.reload(); 
                    } else {
                        alert("Error: " + data);
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert("An error occurred. Please try again.");
                });
            });

            // --- Modal Logic for Pay Now ---
            const payNowModal = document.getElementById("payNowModal");
            const closePayNowBtn = payNowModal.querySelector(".close-btn");
            const payNowButtons = document.querySelectorAll(".pay-now-btn");
            const payNowForm = document.getElementById("pay-now-form");
            const payNowIdInput = document.getElementById("pay-now-ap-id");
            const payNowAmountInput = document.getElementById("pay-now-amount");
            const payNowInvoiceIdDisplay = document.getElementById("pay-now-invoice-id");

            payNowButtons.forEach(button => {
                button.addEventListener('click', function(e) {
                    e.preventDefault();
                    const apId = this.getAttribute('data-id');
                    const invoiceId = this.getAttribute('data-invoice-id');
                    const amount = this.getAttribute('data-amount');
                    
                    payNowIdInput.value = apId;
                    payNowAmountInput.value = amount;
                    payNowInvoiceIdDisplay.textContent = invoiceId;
                    
                    payNowModal.style.display = "flex";
                });
            });

            closePayNowBtn.onclick = function() {
                payNowModal.style.display = "none";
            }

            window.onclick = function(event) {
                if (event.target == payNowModal) {
                    payNowModal.style.display = "none";
                }
            }
        });
    </script>
</body>
</html>