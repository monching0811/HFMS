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

// --- General Ledger Data Queries ---

// Step 1: Calculate balances for all accounts for the Chart of Accounts table
$balance_sql = "
    SELECT
        coa.id,
        coa.account_name,
        coa.account_type,
        coa.normal_balance,
        COALESCE(SUM(
            CASE
                WHEN coa.normal_balance = 'Debit' THEN gl_lines.debit - gl_lines.credit
                ELSE gl_lines.credit - gl_lines.debit
            END
        ), 0) AS current_balance
    FROM
        chart_of_accounts AS coa
    LEFT JOIN
        general_ledger_lines AS gl_lines ON coa.id = gl_lines.account_id
    GROUP BY
        coa.id
    ORDER BY
        coa.account_name ASC
";
$balance_result = mysqli_query($conn, $balance_sql);

$chart_of_accounts = [];
if ($balance_result) {
    while ($row = mysqli_fetch_assoc($balance_result)) {
        $chart_of_accounts[] = $row;
    }
}

// Step 2: Calculate the totals for the summary cards with dedicated queries
// Calculate Total Assets
$assets_sql = "
    SELECT
        COALESCE(SUM(
            CASE
                WHEN coa.normal_balance = 'Debit' THEN gl_lines.debit - gl_lines.credit
                ELSE gl_lines.credit - gl_lines.debit
            END
        ), 0) AS total_assets
    FROM
        chart_of_accounts AS coa
    LEFT JOIN
        general_ledger_lines AS gl_lines ON coa.id = gl_lines.account_id
    WHERE
        coa.account_type = 'Asset'
";
$assets_result = mysqli_query($conn, $assets_sql);
$total_assets = mysqli_fetch_assoc($assets_result)['total_assets'];

// Log the value of total assets
error_log("Total Assets calculated: " . $total_assets);

// Calculate Total Liabilities
$liabilities_sql = "
    SELECT
        COALESCE(SUM(
            CASE
                WHEN coa.normal_balance = 'Credit' THEN gl_lines.credit - gl_lines.debit
                ELSE gl_lines.debit - gl_lines.credit
            END
        ), 0) AS total_liabilities
    FROM
        chart_of_accounts AS coa
    LEFT JOIN
        general_ledger_lines AS gl_lines ON coa.id = gl_lines.account_id
    WHERE
        coa.account_type = 'Liability'
";
$liabilities_result = mysqli_query($conn, $liabilities_sql);
$total_liabilities = mysqli_fetch_assoc($liabilities_result)['total_liabilities'];

// Log the value of total liabilities
error_log("Total Liabilities calculated: " . $total_liabilities);

// Calculate Total Equity
$equity_sql = "
    SELECT
        COALESCE(SUM(
            CASE
                WHEN coa.normal_balance = 'Credit' THEN gl_lines.credit - gl_lines.debit
                ELSE gl_lines.debit - gl_lines.credit
            END
        ), 0) AS total_equity
    FROM
        chart_of_accounts AS coa
    LEFT JOIN
        general_ledger_lines AS gl_lines ON coa.id = gl_lines.account_id
    WHERE
        coa.account_type = 'Equity' OR coa.account_type = 'Revenue'
";

$equity_result = mysqli_query($conn, $equity_sql);
$total_equity_sum = mysqli_fetch_assoc($equity_result)['total_equity'];

// Log the total of Equity and Revenue
error_log("Equity + Revenue calculated: " . $total_equity_sum);

// Subtract total expenses from the total equity sum
$expense_sql = "
    SELECT
        COALESCE(SUM(
            CASE
                WHEN coa.normal_balance = 'Debit' THEN gl_lines.debit - gl_lines.credit
                ELSE gl_lines.credit - gl_lines.debit
            END
        ), 0) AS total_expenses
    FROM
        chart_of_accounts AS coa
    LEFT JOIN
        general_ledger_lines AS gl_lines ON coa.id = gl_lines.account_id
    WHERE
        coa.account_type = 'Expense'
";

$expense_result = mysqli_query($conn, $expense_sql);
$total_expenses = mysqli_fetch_assoc($expense_result)['total_expenses'];

// Log the total expenses
error_log("Total Expenses calculated: " . $total_expenses);

$total_equity = $total_equity_sum - $total_expenses;

// Log the final total equity
error_log("Final Total Equity calculated: " . $total_equity);

// Step 3: Fetch and pair Journal Entries
$journal_entries = [];
$gl_sql = "
    SELECT
        gl.id,
        gl.created_at AS transaction_date,
        gl.description,
        gl.source_document_type,
        u.full_name AS created_by_name,
        GROUP_CONCAT(
            CASE WHEN gl_lines.debit > 0 THEN CONCAT(coa.account_name, ' (₱', FORMAT(gl_lines.debit, 2), ')') ELSE NULL END
            SEPARATOR '<br>'
        ) AS debit_accounts,
        GROUP_CONCAT(
            CASE WHEN gl_lines.credit > 0 THEN CONCAT(coa.account_name, ' (₱', FORMAT(gl_lines.credit, 2), ')') ELSE NULL END
            SEPARATOR '<br>'
        ) AS credit_accounts
    FROM
        general_ledger AS gl
    JOIN
        general_ledger_lines AS gl_lines ON gl.id = gl_lines.journal_entry_id
    JOIN
        chart_of_accounts AS coa ON gl_lines.account_id = coa.id
    JOIN
        users AS u ON gl.created_by = u.id
    GROUP BY
        gl.id
    ORDER BY
        gl.created_at DESC, gl.id DESC
";
$gl_result = mysqli_query($conn, $gl_sql);

if ($gl_result && mysqli_num_rows($gl_result) > 0) {
    while ($row = mysqli_fetch_assoc($gl_result)) {
        $journal_entries[] = $row;
    }
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>General Ledger - HFMS</title>
    <link rel="stylesheet" href="./css/dashboard.css" />
    <style>
        :root {
            --primary-color: #004d99;
            --secondary-color: #0073e6;
            --accent-color: #ff9900;
            --background-color: #f4f7f6;
            --surface-color: #ffffff;
            --text-color: #333333;
            --subtle-text-color: #666666;
            --border-color: #e0e0e0;
            --box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            --transition-speed: 0.3s;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: Arial, sans-serif;
        }

        body {
            background-color: var(--background-color);
            color: var(--text-color);
            line-height: 1.6;
        }

        .top-header {
            background-color: var(--surface-color);
            padding: 1rem 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: var(--box-shadow);
        }

        .logo-container {
            display: flex;
            align-items: center;
        }

        .logo {
            height: 40px;
            margin-right: 10px;
        }

        .user-info-container {
            position: relative;
            display: flex;
            align-items: center;
        }

        .notification-icon {
            position: relative;
            cursor: pointer;
            margin-right: 20px;
        }

        .bell-icon {
            font-size: 1.5rem;
            color: var(--subtle-text-color);
        }

        .notification-count {
            position: absolute;
            top: -5px;
            right: -5px;
            background-color: var(--accent-color);
            color: white;
            border-radius: 50%;
            padding: 2px 6px;
            font-size: 0.75rem;
        }

        .notifications-dropdown {
            position: absolute;
            top: 50px;
            right: 0;
            background-color: var(--surface-color);
            border: 1px solid var(--border-color);
            border-radius: 8px;
            box-shadow: var(--box-shadow);
            width: 300px;
            max-height: 400px;
            overflow-y: auto;
            z-index: 1000;
            display: none;
        }

        .notifications-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 10px 15px;
            border-bottom: 1px solid var(--border-color);
        }

        .notifications-header h4 {
            margin: 0;
        }

        #mark-all-read {
            font-size: 0.8rem;
            color: var(--secondary-color);
            text-decoration: none;
        }

        #notification-list {
            list-style: none;
            padding: 0;
        }

        .profile-dropdown {
            position: relative;
            cursor: pointer;
        }

        .profile-info {
            display: flex;
            align-items: center;
        }

        .profile-name {
            margin-right: 10px;
            font-weight: bold;
            color: var(--primary-color);
        }

        .profile-icon {
            font-size: 1rem;
            color: var(--subtle-text-color);
        }

        .dropdown-menu {
            position: absolute;
            top: 40px;
            right: 0;
            background-color: var(--surface-color);
            border: 1px solid var(--border-color);
            border-radius: 8px;
            box-shadow: var(--box-shadow);
            width: 150px;
            z-index: 1000;
            display: none;
            padding: 5px 0;
        }

        .dropdown-menu a {
            display: block;
            padding: 10px 15px;
            text-decoration: none;
            color: var(--text-color);
            transition: background-color var(--transition-speed);
        }

        .dropdown-menu a:hover {
            background-color: var(--background-color);
        }

        .dashboard-container {
            display: flex;
            min-height: calc(100vh - 64px);
        }

        .sidebar {
            width: 250px;
            background-color: var(--surface-color);
            padding: 2rem 1rem;
            box-shadow: var(--box-shadow);
            display: flex;
            flex-direction: column;
        }

        .sidebar a {
            display: flex;
            align-items: center;
            padding: 12px 15px;
            margin-bottom: 10px;
            color: var(--text-color);
            text-decoration: none;
            border-radius: 8px;
            /* In-update na transition para sa smooth na animation */
            transition: background-color var(--transition-speed), color var(--transition-speed), box-shadow 0.3s ease, transform 0.3s ease;
        }

        .sidebar a:hover,
        .sidebar a.active {
            /* Bagong kulay mula sa image na Collection module */
            color: #005f73;
            color: white;
            /* Nagdagdag ng shadow at bahagyang galaw para sa interactive effect */
            box-shadow: 0 4px 8px rgba(0, 115, 230, 0.2);
            transform: translateY(-2px);
        }

        .sidebar .icon {
            margin-right: 10px;
        }

        .main-content {
            flex-grow: 1;
            padding: 2rem;
            display: flex;
            flex-direction: column;
            gap: 1.5rem;
        }
        
        .summary-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 20px;
        }
        .summary-card {
            background-color: var(--surface-color);
            padding: 20px;
            border-radius: 8px;
            box-shadow: var(--box-shadow);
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
        .requests-list-section {
            background-color: var(--surface-color);
            padding: 20px;
            border-radius: 8px;
            box-shadow: var(--box-shadow);
            overflow-x: auto;
        }
        .requests-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }
        .requests-table th, .requests-table td {
            padding: 12px 15px;
            text-align: left;
            border-bottom: 1px solid var(--border-color);
        }
        .requests-table th {
            background-color: var(--background-color);
            font-weight: bold;
        }
        .filter-container {
            display: flex;
            justify-content: flex-end;
            margin-bottom: 15px;
        }
        .action-btn, .primary-btn {
            display: inline-block;
            /* Baguhin ang kulay sa berde */
            background-color: #28a745; 
            color: white;
            padding: 8px 12px;
            border: none;
            border-radius: 4px;
            text-decoration: none;
            font-size: 14px;
            cursor: pointer;
            transition: background-color var(--transition-speed);
        }

        .action-btn:hover, .primary-btn:hover {
            /* Magiging asul ang kulay kapag hinover */
            background-color: #1c3151ff; 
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
            <a href="general-ledger.php" class="active">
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
            <h1>General Ledger</h1>

            <section class="summary-cards">
                <div class="summary-card">
                    <h3>Total Assets</h3>
                    <p>₱<?php echo number_format($total_assets, 2); ?></p>
                </div>
                <div class="summary-card">
                    <h3>Total Liabilities</h3>
                    <p>₱<?php echo number_format($total_liabilities, 2); ?></p>
                </div>
                <div class="summary-card">
                    <h3>Total Equity</h3>
                    <p>₱<?php echo number_format($total_equity, 2); ?></p>
                </div>
            </section>

            <section class="card requests-list-section">
                <h2>Chart of Accounts</h2>
                <table class="requests-table">
                    <thead>
                        <tr>
                            <th>Account Name</th>
                            <th>Account Type</th>
                            <th>Normal Balance</th>
                            <th>Current Balance</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($chart_of_accounts) > 0): ?>
                            <?php foreach ($chart_of_accounts as $account): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($account['account_name']); ?></td>
                                    <td><?php echo htmlspecialchars($account['account_type']); ?></td>
                                    <td><?php echo htmlspecialchars($account['normal_balance']); ?></td>
                                    <td>₱<?php echo number_format($account['current_balance'], 2); ?></td>
                                    <td class="table-actions">
                                        <button class="action-btn" data-account-id="<?php echo htmlspecialchars($account['id']); ?>">View Transactions</button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="5">No accounts found.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </section>
            
            <section class="card requests-list-section" style="margin-top: 20px;">
                <h2>Journal Entries</h2>
                <div class="filter-container">
                    <button class="primary-btn" onclick="window.location.href='new-journal-entry.php'">+ New Journal Entry</button>
                </div>
                <table class="requests-table">
                    <thead>
                        <tr>
                            <th>Entry ID</th>
                            <th>Date</th>
                            <th>Description</th>
                            <th>Source Document</th>
                            <th>Debits</th>
                            <th>Credits</th>
                            <th>Created By</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($journal_entries) > 0): ?>
                            <?php foreach ($journal_entries as $entry): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($entry['id']); ?></td>
                                    <td><?php echo htmlspecialchars($entry['transaction_date']); ?></td>
                                    <td><?php echo htmlspecialchars($entry['description']); ?></td>
                                    <td><?php echo htmlspecialchars($entry['source_document_type']); ?></td>
                                    <td><?php echo $entry['debit_accounts']; ?></td>
                                    <td><?php echo $entry['credit_accounts']; ?></td>
                                    <td><?php echo htmlspecialchars($entry['created_by_name']); ?></td>
                                    <td class="table-actions">
                                        <a href="journal-entry-details.php?id=<?php echo htmlspecialchars($entry['id']); ?>" class="action-btn">View Details</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="8">No journal entries found.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </section>
        </main>
    </div>
    <script src="./js/dashboard.js"></script>
    <script>
        // JavaScript for handling the "View Transactions" button
        document.addEventListener('DOMContentLoaded', function() {
            document.querySelectorAll('.action-btn[data-account-id]').forEach(button => {
                button.addEventListener('click', function() {
                    const accountId = this.getAttribute('data-account-id');
                    window.location.href = `account-transactions.php?id=${accountId}`;
                });
            });
        });
    </script>
</body>
</html>