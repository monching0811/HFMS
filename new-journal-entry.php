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

// Fetch all accounts for the dropdown menu
$accounts_sql = "SELECT id, account_name FROM chart_of_accounts ORDER BY account_name ASC";
$accounts_result = mysqli_query($conn, $accounts_sql);
$accounts = [];
if ($accounts_result && mysqli_num_rows($accounts_result) > 0) {
    while ($row = mysqli_fetch_assoc($accounts_result)) {
        $accounts[] = $row;
    }
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Record New Journal Entry - HFMS</title>
    <link rel="stylesheet" href="./css/dashboard.css" />
    <style>
        .form-section {
            background-color: #fff;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }
        .form-section h2 {
            border-bottom: 2px solid #eee;
            padding-bottom: 10px;
            margin-bottom: 20px;
        }
        .entry-line {
            display: grid;
            grid-template-columns: 3fr 1fr 1fr 50px;
            gap: 10px;
            align-items: center;
            margin-bottom: 10px;
        }
        .entry-line select, .entry-line input {
            width: 100%;
        }
        .entry-totals {
            display: flex;
            justify-content: space-between;
            margin-top: 20px;
            font-weight: bold;
            border-top: 1px solid #ccc;
            padding-top: 10px;
        }
        .error {
            color: red;
            font-weight: bold;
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
            <a href="#">
                <span class="icon">&#128187;</span> AP/AR
            </a>
            <a href="#">
                <span class="icon">&#128202;</span> Reports
            </a>
        </aside>

        <main class="main-content">
            <h1>Record New Journal Entry</h1>
            <section class="form-section">
                <form id="journalEntryForm" action="process_journal_entry.php" method="POST">
                    <div class="form-group">
                        <label for="transaction_date">Date</label>
                        <input type="date" id="transaction_date" name="transaction_date" required />
                    </div>
                    <div class="form-group">
                        <label for="source_document_type">Source Document Type</label>
                        <select id="source_document_type" name="source_document_type" required>
                            <option value="">Select Type</option>
                            <option value="Manual">Manual</option>
                            <option value="Invoice">Invoice</option>
                            <option value="Payment">Payment</option>
                            <option value="Collection">Collection</option>
                            <option value="Payroll">Payroll</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="description">Description</label>
                        <textarea id="description" name="description" rows="3" required></textarea>
                    </div>

                    <div class="form-group">
                        <h3>Debit/Credit Entries</h3>
                        <div id="entry-lines-container">
                            <div class="entry-line">
                                <label>Account</label>
                                <label>Debit</label>
                                <label>Credit</label>
                            </div>
                        </div>
                        <button type="button" class="primary-btn" id="add-line-btn">+ Add Line</button>
                    </div>

                    <div class="entry-totals">
                        <div>Total Debits: <span id="total-debits">₱0.00</span></div>
                        <div>Total Credits: <span id="total-credits">₱0.00</span></div>
                    </div>
                    <p id="balance-error" class="error" style="display:none;">Total debits must equal total credits.</p>

                    <button type="submit" class="primary-btn" style="margin-top: 20px;">Save Journal Entry</button>
                </form>
            </section>
        </main>
    </div>
    <script src="./js/dashboard.js"></script>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        const container = document.getElementById('entry-lines-container');
        const addLineBtn = document.getElementById('add-line-btn');
        const form = document.getElementById('journalEntryForm');
        const totalDebitsSpan = document.getElementById('total-debits');
        const totalCreditsSpan = document.getElementById('total-credits');
        const balanceError = document.getElementById('balance-error');

        const accounts = <?php echo json_encode($accounts); ?>;

        function createAccountDropdown() {
            let options = '<option value="">Select Account</option>';
            accounts.forEach(account => {
                options += `<option value="${account.id}">${account.account_name}</option>`;
            });
            return `<select name="account_id[]" required>${options}</select>`;
        }

        function addEntryLine() {
            const line = document.createElement('div');
            line.classList.add('entry-line');
            line.innerHTML = `
                ${createAccountDropdown()}
                <input type="number" name="debit[]" step="0.01" value="0.00" oninput="calculateTotals()" />
                <input type="number" name="credit[]" step="0.01" value="0.00" oninput="calculateTotals()" />
                <button type="button" class="remove-line-btn">X</button>
            `;
            container.appendChild(line);
            line.querySelector('.remove-line-btn').addEventListener('click', () => {
                line.remove();
                calculateTotals();
            });
        }

        window.calculateTotals = function() {
            let totalDebits = 0;
            let totalCredits = 0;

            document.querySelectorAll('input[name="debit[]"]').forEach(input => {
                totalDebits += parseFloat(input.value) || 0;
            });
            document.querySelectorAll('input[name="credit[]"]').forEach(input => {
                totalCredits += parseFloat(input.value) || 0;
            });

            totalDebitsSpan.textContent = `₱${totalDebits.toFixed(2)}`;
            totalCreditsSpan.textContent = `₱${totalCredits.toFixed(2)}`;

            if (Math.abs(totalDebits - totalCredits) > 0.01) { // Use tolerance
                balanceError.style.display = 'block';
            } else {
                balanceError.style.display = 'none';
            }
        };

        addLineBtn.addEventListener('click', addEntryLine);
        
        // Add an initial two lines for the form
        addEntryLine();
        addEntryLine();

        form.addEventListener('submit', async function(e) {
            e.preventDefault();

            const totalDebits = parseFloat(totalDebitsSpan.textContent.substring(1));
            const totalCredits = parseFloat(totalCreditsSpan.textContent.substring(1));

            if (Math.abs(totalDebits - totalCredits) > 0.01) { // Use tolerance
                alert("Journal entry is not balanced. Total debits must equal total credits.");
                return;
            }

            const formData = new FormData(form);

            try {
                const response = await fetch('process_journal_entry.php', {
                    method: 'POST',
                    body: formData
                });

                if (response.ok) {
                    const result = await response.json();
                    if (result.success) {
                        alert(result.message);
                        form.reset();
                        // Clear and add initial lines
                        while(container.children.length > 1) {
                            container.lastChild.remove();
                        }
                        addEntryLine();
                        addEntryLine();
                        calculateTotals();
                        // Redirect on success
                        window.location.href = 'general-ledger.php'; 
                    } else {
                        // This case handles a JSON response with an error
                        alert('Error: ' + result.message);
                    }
                } else {
                    // This case handles non-OK network responses (e.g., 500 server error)
                    const errorText = await response.text();
                    console.error('Server error:', errorText);
                    alert('An unexpected server error occurred. See console for details.');
                }
            } catch (error) {
                // This case handles network errors (e.g., no internet, request blocked)
                console.error('Fetch error:', error);
                alert('An unexpected network error occurred. Please try again.');
            }
        });
    });
</script>
</body>
</html>