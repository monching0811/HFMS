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

// Get the invoice ID and type from the URL
$invoice_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$invoice_type = isset($_GET['type']) ? $_GET['type'] : '';

$invoice_details = null;
$linked_transaction = null;
$journal_entry_details = null;

if ($invoice_id > 0 && ($invoice_type === 'payable' || $invoice_type === 'receivable')) {
    if ($invoice_type === 'payable') {
        // Fetch Accounts Payable details and its Journal Entry details
        $sql = "SELECT ap.*, je.created_at AS je_date, je.description AS je_description
                FROM accounts_payable ap
                LEFT JOIN general_ledger je ON ap.journal_entry_id = je.id
                WHERE ap.id = ?";
        
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $invoice_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $invoice_details = $result->fetch_assoc();
            
            // Assign the journal entry details directly
            if ($invoice_details['journal_entry_id']) {
                $journal_entry_details = [
                    'id' => $invoice_details['journal_entry_id'],
                    'created_at' => $invoice_details['je_date'],
                    'description' => $invoice_details['je_description']
                ];
            }
            
            // Fetch linked disbursement details if paid
            if ($invoice_details['status'] === 'Paid' || $invoice_details['status'] === 'Partially Paid') {
                $sql_linked = "SELECT * FROM disbursements WHERE accounts_payable_id = ?";
                $stmt_linked = $conn->prepare($sql_linked);
                $stmt_linked->bind_param("i", $invoice_id);
                $stmt_linked->execute();
                $linked_transaction = $stmt_linked->get_result()->fetch_assoc();
            }
        }
    } else if ($invoice_type === 'receivable') {
        // Fetch Accounts Receivable details
        $sql = "SELECT ar.* FROM accounts_receivable ar WHERE ar.id = ?";
                
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $invoice_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $invoice_details = $result->fetch_assoc();

            // Fetch linked collection and its journal entry details if paid
            if ($invoice_details['status'] === 'Paid' || $invoice_details['status'] === 'Partially Paid') {
                $sql_linked = "SELECT c.*, je.created_at AS je_date, je.description AS je_description, je.id AS journal_entry_id
                               FROM collections c
                               LEFT JOIN general_ledger je ON c.journal_entry_id = je.id
                               WHERE c.ar_invoice_id = ?";
                $stmt_linked = $conn->prepare($sql_linked);
                $stmt_linked->bind_param("i", $invoice_id);
                $stmt_linked->execute();
                $linked_transaction = $stmt_linked->get_result()->fetch_assoc();

                // Assign the journal entry details from the linked transaction
                if ($linked_transaction && isset($linked_transaction['journal_entry_id']) && $linked_transaction['journal_entry_id']) {
                    $journal_entry_details = [
                        'id' => $linked_transaction['journal_entry_id'],
                        'created_at' => $linked_transaction['je_date'],
                        'description' => $linked_transaction['je_description']
                    ];
                }
            }
        }
    }
}

$conn->close();

if (!$invoice_details) {
    // Handle case where invoice is not found
    echo "<!DOCTYPE html><html><head><title>Invoice Not Found</title></head><body><h1>Invoice not found.</h1><a href='ap_ar.php'>Go back to AP/AR</a></body></html>";
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Invoice Details: #<?php echo htmlspecialchars($invoice_details['invoice_id']); ?> - HFMS</title>
    <link rel="stylesheet" href="./css/dashboard.css" />
    <style>
        .invoice-summary-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 20px;
        }
        .invoice-summary-card {
            background-color: #fff;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }
        .invoice-summary-card h4 {
            margin-top: 0;
            color: #555;
            font-size: 1rem;
        }
        .invoice-summary-card p {
            font-size: 1.5rem;
            font-weight: bold;
            color: #333;
            margin: 0;
        }
        .details-section {
            background-color: #fff;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            margin-top: 20px;
        }
        .details-section h2 {
            border-bottom: 2px solid #eee;
            padding-bottom: 10px;
            margin-bottom: 20px;
        }
        .detail-item {
            margin-bottom: 15px;
        }
        .detail-item strong {
            display: inline-block;
            width: 150px;
            color: #555;
        }
        .status-badge {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 12px;
            color: white;
            font-size: 0.8rem;
            font-weight: bold;
            text-transform: uppercase;
        }
        .status-badge.paid, .status-badge.outstanding {
            background-color: #4CAF50; /* Green */
        }
        .status-badge.pending {
            background-color: #ff9800; /* Orange */
        }
        .status-badge.overdue {
            background-color: #f44336; /* Red */
        }
        .status-badge.partially-paid {
            background-color: #2196F3; /* Blue */
        }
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
            background-color: #0056b3;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.2);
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
            <h1>Invoice Details: #<?php echo htmlspecialchars($invoice_details['invoice_id']); ?></h1>
            <a href="ap_ar.php" class="action-btn" style="background-color: #6c757d; margin-bottom: 20px;">&larr; Back to AP/AR</a>
            <section class="invoice-summary-cards">
                <div class="invoice-summary-card">
                    <h4>Invoice Type</h4>
                    <p><?php echo ($invoice_type === 'payable') ? 'Accounts Payable' : 'Accounts Receivable'; ?></p>
                </div>
                <div class="invoice-summary-card">
                    <h4>Invoice Amount</h4>
                    <p>₱<?php echo number_format($invoice_details['amount'], 2); ?></p>
                </div>
                <div class="invoice-summary-card">
                    <h4>Due Date</h4>
                    <p><?php echo htmlspecialchars($invoice_details['due_date']); ?></p>
                </div>
                <div class="invoice-summary-card">
                    <h4>Current Status</h4>
                    <p>
                        <span class="status-badge <?php echo strtolower(str_replace(' ', '-', $invoice_details['status'])); ?>">
                            <?php echo htmlspecialchars($invoice_details['status']); ?>
                        </span>
                    </p>
                </div>
            </section>
            <section class="details-section">
                <h2>Invoice Details</h2>
                <div class="detail-item">
                    <strong>Invoice ID:</strong> <?php echo htmlspecialchars($invoice_details['invoice_id']); ?>
                </div>
                <div class="detail-item">
                    <strong>
                        <?php echo ($invoice_type === 'payable') ? 'Vendor:' : 'Customer/Payer:'; ?>
                    </strong> 
                    <?php 
                        if ($invoice_type === 'payable') {
                            echo htmlspecialchars($invoice_details['vendor']);
                        } else if ($invoice_type === 'receivable') {
                            echo htmlspecialchars($invoice_details['payer_name']);
                        }
                    ?>
                </div>
                <div class="detail-item">
                    <strong>Description:</strong> <?php echo htmlspecialchars($invoice_details['description']); ?>
                </div>
                <div class="detail-item">
                    <strong>Date Created:</strong> <?php echo htmlspecialchars(date('Y-m-d', strtotime($invoice_details['created_at']))); ?>
                </div>
            </section>
            
            <?php if ($invoice_details['status'] === 'Paid' || $invoice_details['status'] === 'Partially Paid'): ?>
            <section class="details-section">
                <h2>Linked Transaction Details</h2>
                <?php if ($linked_transaction): ?>
                    <?php if ($invoice_type === 'payable'): ?>
                        <div class="detail-item">
                            <strong>Payment ID:</strong> <?php echo htmlspecialchars($linked_transaction['id']); ?>
                        </div>
                        <div class="detail-item">
                            <strong>Payment Date:</strong> <?php echo htmlspecialchars(date('Y-m-d', strtotime($linked_transaction['created_at']))); ?>
                        </div>
                        <div class="detail-item">
                            <strong>Payment Amount:</strong> ₱<?php echo number_format($linked_transaction['amount'], 2); ?>
                        </div>
                        <div class="detail-item">
                            <strong>Reference Number:</strong> <?php echo htmlspecialchars($linked_transaction['reference_number'] ?? 'N/A'); ?>
                        </div>
                        
                    <?php else: // Receivable ?>
                        <div class="detail-item">
                            <strong>Collection ID:</strong> <?php echo htmlspecialchars($linked_transaction['id']); ?>
                        </div>
                        <div class="detail-item">
                            <strong>Collection Date:</strong> <?php echo htmlspecialchars(date('Y-m-d', strtotime($linked_transaction['created_at']))); ?>
                        </div>
                        <div class="detail-item">
                            <strong>Collection Amount:</strong> ₱<?php echo number_format($linked_transaction['amount'], 2); ?>
                        </div>
                        <div class="detail-item">
                            <strong>Payment Method:</strong> <?php echo htmlspecialchars($linked_transaction['payment_method'] ?? 'N/A'); ?>
                        </div>
                        <?php if (isset($linked_transaction['reference_number'])): ?>
                        <div class="detail-item">
                            <strong>Reference Number:</strong> <?php echo htmlspecialchars($linked_transaction['reference_number']); ?>
                        </div>
                        <?php endif; ?>
                        
                    <?php endif; ?>
                <?php else: ?>
                    <p>No linked payment or collection record found.</p>
                <?php endif; ?>
            </section>
            <?php endif; ?>
            <section class="details-section">
                <h2>Transaction Record</h2>
                <?php if ($journal_entry_details): ?>
                <div class="detail-item">
                    <strong>Journal Entry ID:</strong> <?php echo htmlspecialchars($journal_entry_details['id']); ?>
                </div>
                <div class="detail-item">
                    <strong>Transaction Date:</strong> <?php echo htmlspecialchars($journal_entry_details['created_at']); ?>
                </div>
                <div class="detail-item">
                    <strong>Journal Description:</strong> <?php echo htmlspecialchars($journal_entry_details['description']); ?>
                </div>
                
                <?php else: ?>
                <p>No corresponding Journal Entry found for this invoice.</p>
                <?php endif; ?>
            </section>
        </main>
    </div>
    <script src="./js/dashboard.js"></script>
</body>
</html>