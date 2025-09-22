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

// Check if a collection ID is provided in the URL
$collection_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($collection_id === 0) {
    echo "<h1>Error: No collection ID provided.</h1>";
    exit();
}

// Fetch the collection details, including the user who collected it
$sql = "SELECT c.*, u.full_name AS collected_by_name FROM collections c JOIN users u ON c.created_by = u.id WHERE c.id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $collection_id);
$stmt->execute();
$result = $stmt->get_result();
$collection_details = $result->fetch_assoc();
$stmt->close();

if (!$collection_details) {
    echo "<h1>Error: Collection record not found.</h1>";
    exit();
}

// --- Fetching Linked Accounts Receivable (AR) details ---
$linked_ar_details = null; 
if (isset($collection_details['ar_id']) && $collection_details['ar_id']) {
    $sql_ar = "SELECT * FROM accounts_receivable WHERE id = ?";
    $stmt_ar = $conn->prepare($sql_ar);
    $stmt_ar->bind_param("i", $collection_details['ar_id']);
    $stmt_ar->execute();
    $result_ar = $stmt_ar->get_result();
    $linked_ar_details = $result_ar->fetch_assoc();
    $stmt_ar->close();
}

// --- General Ledger (GL) Audit Trail ---
$gl_details = null;
$gl_lines = [];
if (isset($collection_details['journal_entry_id'])) {
    $gl_sql = "SELECT * FROM general_ledger WHERE id = ?";
    $gl_stmt = $conn->prepare($gl_sql);
    $gl_stmt->bind_param("i", $collection_details['journal_entry_id']);
    $gl_stmt->execute();
    $gl_result = $gl_stmt->get_result();
    $gl_details = $gl_result->fetch_assoc();
    $gl_stmt->close();
    
    if ($gl_details) {
        $gl_lines_sql = "SELECT gl_lines.*, accounts.account_name, accounts.account_type FROM general_ledger_lines gl_lines JOIN chart_of_accounts accounts ON gl_lines.account_id = accounts.id WHERE gl_lines.journal_entry_id = ?";
        $gl_lines_stmt = $conn->prepare($gl_lines_sql);
        $gl_lines_stmt->bind_param("i", $gl_details['id']);
        $gl_lines_stmt->execute();
        $gl_lines_result = $gl_lines_stmt->get_result();
        while ($row = $gl_lines_result->fetch_assoc()) {
            $gl_lines[] = $row;
        }
        $gl_lines_stmt->close();
    }
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Collection Details: #<?php echo htmlspecialchars($collection_details['id']); ?> - HFMS</title>
    <link rel="stylesheet" href="./css/dashboard.css" />
    <style>
        .details-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 20px;
        }
        .detail-item {
            background-color: #f9f9f9;
            padding: 15px;
            border-radius: 8px;
            border: 1px solid #ddd;
        }
        .detail-item strong {
            display: block;
            margin-bottom: 5px;
            color: #555;
        }
        .detail-item p {
            margin: 0;
            font-size: 1.1rem;
            color: #333;
        }
        .full-width {
            grid-column: 1 / -1;
        }
        .action-buttons {
            margin-top: 20px;
            text-align: right;
        }
        .linked-info-section, .audit-trail-section {
            background-color: #fff;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            margin-top: 20px;
        }
        .gl-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 15px;
        }
        .gl-table th, .gl-table td {
            border: 1px solid #ddd;
            padding: 8px;
            text-align: left;
        }
        .gl-table th {
            background-color: #f2f2f2;
        }
        .debit-column {
            color: #28a745; /* green */
        }
        .credit-column {
            color: #dc3545; /* red */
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
            <a href="reports.php">
                <span class="icon">&#128202;</span> Reports
            </a>
        </aside>

        <main class="main-content">
            <section class="card request-details-section">
                <a href="collection.php" class="back-button">&larr; Back to Collections</a>
                <h2>Collection Details: #<?php echo htmlspecialchars($collection_details['id']); ?></h2>
                
                <div class="details-grid">
                    <div class="detail-item">
                        <strong>Payer Name:</strong>
                        <p><?php echo htmlspecialchars($collection_details['payer_name']); ?></p>
                    </div>
                    <div class="detail-item">
                        <strong>Payer Type:</strong>
                        <p><?php echo htmlspecialchars($collection_details['payer_type']); ?></p>
                    </div>
                    <div class="detail-item">
                        <strong>Amount:</strong>
                        <p>₱<?php echo number_format(htmlspecialchars($collection_details['amount']), 2); ?></p>
                    </div>
                    <div class="detail-item">
                        <strong>Payment Method:</strong>
                        <p><?php echo htmlspecialchars($collection_details['payment_method']); ?></p>
                    </div>
                    <div class="detail-item">
                        <strong>Reference Number:</strong>
                        <p><?php echo htmlspecialchars($collection_details['reference_number'] ?: 'N/A'); ?></p>
                    </div>
                    <div class="detail-item">
                        <strong>Date Recorded:</strong>
                        <p><?php echo htmlspecialchars(date('M d, Y', strtotime($collection_details['created_at']))); ?></p>
                    </div>
                    <div class="detail-item">
                        <strong>Collected By:</strong>
                        <p><?php echo htmlspecialchars($collection_details['collected_by_name']); ?></p>
                    </div>
                    <div class="detail-item full-width">
                        <strong>Description:</strong>
                        <p><?php echo nl2br(htmlspecialchars($collection_details['description'] ?: 'N/A')); ?></p>
                    </div>
                </div>

                <div class="linked-info-section">
                    <h3>Linked Invoice / Accounts Receivable</h3>
                    <?php if ($linked_ar_details): ?>
                        <p>Invoice/AR ID: #<?php echo htmlspecialchars($linked_ar_details['id']); ?></p>
                        <p>Payer Name: <?php echo htmlspecialchars($linked_ar_details['payer_name']); ?></p>
                        <p>Amount Due: ₱<?php echo number_format(htmlspecialchars($linked_ar_details['amount']), 2); ?></p>
                        <a href="ar_details.php?id=<?php echo htmlspecialchars($linked_ar_details['id']); ?>" class="action-btn">View AR Details</a>
                    <?php else: ?>
                        <p>This collection is not currently linked to an Accounts Receivable record.</p>
                    <?php endif; ?>
                </div>

                <div class="audit-trail-section">
                    <h3>Transaction Record (General Ledger)</h3>
                    <?php if ($gl_details && !empty($gl_lines)): ?>
                        <p><strong>Transaction Date:</strong> <?php echo htmlspecialchars(date('M d, Y', strtotime($gl_details['created_at']))); ?></p>
                        <p><strong>Description:</strong> <?php echo nl2br(htmlspecialchars($gl_details['description'])); ?></p>
                        <table class="gl-table">
                            <thead>
                                <tr>
                                    <th>Account</th>
                                    <th>Debit</th>
                                    <th>Credit</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($gl_lines as $line): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($line['account_name']); ?> (<?php echo htmlspecialchars($line['account_type']); ?>)</td>
                                        <td class="debit-column">
                                            <?php echo ($line['debit'] > 0) ? '₱' . number_format($line['debit'], 2) : ''; ?>
                                        </td>
                                        <td class="credit-column">
                                            <?php echo ($line['credit'] > 0) ? '₱' . number_format($line['credit'], 2) : ''; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <p class="text-muted">No General Ledger record found for this collection.</p>
                    <?php endif; ?>
                </div>

                <div class="action-buttons">
                    <button class="action-btn primary-btn" onclick="window.print()">Print/Export Receipt</button>
                </div>
            </section>
        </main>
    </div>

    <script src="./js/dashboard.js"></script>
</body>
</html>