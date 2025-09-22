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

// Check if a specific request ID is being viewed
$request_id = isset($_GET['id']) ? (int)$_GET['id'] : null;

// Handle the full request list view
if (!$request_id) {
    // Get all requests, joining with users and departments tables
    $sql = "SELECT r.id, r.request_type, r.amount, r.status, r.created_at, u.full_name AS requester_name, d.name AS department_name FROM requests r JOIN users u ON r.user_id = u.id JOIN departments d ON r.department_id = d.id ORDER BY r.created_at DESC";
    $result = mysqli_query($conn, $sql);

    $requests = [];
    if ($result && mysqli_num_rows($result) > 0) {
        while ($row = mysqli_fetch_assoc($result)) {
            $requests[] = $row;
        }
    }
} else {
    // Handle the request details view and redirect based on type
    $sql = "SELECT r.request_type FROM requests r WHERE r.id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $request_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $request_type_row = $result->fetch_assoc();
    $stmt->close();
    
    if ($request_type_row) {
        $request_type = $request_type_row['request_type'];
        
        // Redirect based on request type
        if (in_array($request_type, ['Accounts Payable', 'Accounts Receivable'])) {
            header("Location: ap_ar.php?id=" . $request_id);
            exit();
        } else {
            // Default behavior if not AP/AR
            $sql_details = "SELECT r.*, u.full_name AS requester_name, d.name AS department_name FROM requests r JOIN users u ON r.user_id = u.id JOIN departments d ON r.department_id = d.id WHERE r.id = ?";
            $stmt_details = $conn->prepare($sql_details);
            $stmt_details->bind_param("i", $request_id);
            $stmt_details->execute();
            $result_details = $stmt_details->get_result();
            $request_details = $result_details->fetch_assoc();
            $stmt_details->close();
        }
    } else {
        // Request ID not found, redirect back to list
        header("Location: requests.php");
        exit();
    }
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Requests - HFMS</title>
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
            <a href="requests.php" class="active">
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
            <?php if ($request_id && isset($request_details)): ?>
                <section class="request-details-section card">
                    <a href="requests.php" class="back-button">&larr; Back to Requests</a>
                    <h2>Financial Request Details</h2>
                    <div class="details-grid">
                        <div class="detail-item">
                            <strong>Request ID:</strong>
                            <p><?php echo htmlspecialchars($request_details['id']); ?></p>
                        </div>
                        <div class="detail-item">
                            <strong>Date Submitted:</strong>
                            <p><?php echo htmlspecialchars($request_details['created_at']); ?></p>
                        </div>
                        <div class="detail-item">
                            <strong>Requester:</strong>
                            <p><?php echo htmlspecialchars($request_details['requester_name']); ?></p>
                        </div>
                        <div class="detail-item">
                            <strong>Department:</strong>
                            <p><?php echo htmlspecialchars($request_details['department_name']); ?></p>
                        </div>
                        <div class="detail-item">
                            <strong>Request Type:</strong>
                            <p><?php echo htmlspecialchars($request_details['request_type']); ?></p>
                        </div>
                        <div class="detail-item">
                            <strong>Amount:</strong>
                            <p>₱<?php echo number_format(htmlspecialchars($request_details['amount']), 2); ?></p>
                        </div>
                        <div class="detail-item full-width">
                            <strong>Description:</strong>
                            <p><?php echo nl2br(htmlspecialchars($request_details['description'])); ?></p>
                        </div>
                        <div class="detail-item full-width">
                            <strong>Status:</strong>
                            <p><span class="status-badge status-<?php echo htmlspecialchars(strtolower($request_details['status'])); ?>"><?php echo htmlspecialchars($request_details['status']); ?></span></p>
                        </div>
                    </div>

                    <?php if (!empty($request_details['attachment_path'])): ?>
                        <div class="supporting-documents">
                            <h3>Supporting Documents</h3>
                            <a href="<?php echo htmlspecialchars($request_details['attachment_path']); ?>" class="action-btn download-btn" download>Download Attachment</a>
                        </div>
                    <?php endif; ?>

                    <?php if ($request_details['status'] === 'Pending'): ?>
                        <div class="action-section">
                            <h3>Take Action</h3>
                            <button class="action-btn approve-btn primary-btn" data-id="<?php echo htmlspecialchars($request_details['id']); ?>">Approve</button>
                            <button class="action-btn reject-btn danger-btn" data-id="<?php echo htmlspecialchars($request_details['id']); ?>">Reject</button>
                        </div>
                    <?php elseif ($request_details['status'] === 'Approved'): ?>
                        <div class="action-section">
                            <h3>Disbursement</h3>
                            <a href="disbursement.php?request_id=<?php echo htmlspecialchars($request_details['id']); ?>" class="action-btn process-btn">Record New Disbursement</a>
                        </div>
                    <?php endif; ?>
                </section>
            <?php else: ?>
                <section class="requests-list-section card">
                    <h2>Employee Financial Requests</h2>
                    <div class="filter-container">
                        <input type="text" id="search-bar" placeholder="Search by name, ID, or amount..." />
                        <select id="status-filter">
                            <option value="">All Statuses</option>
                            <option value="Pending">Pending</option>
                            <option value="Approved">Approved</option>
                            <option value="Rejected">Rejected</option>
                            <option value="Disbursed">Disbursed</option>
                        </select>
                    </div>
                    <table class="requests-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Date Submitted</th>
                                <th>Requester</th>
                                <th>Department</th>
                                <th>Type</th>
                                <th>Amount</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody id="requests-table-body">
                            <?php if (count($requests) > 0): ?>
                                <?php foreach ($requests as $request): ?>
                                    <tr data-status="<?php echo htmlspecialchars($request['status']); ?>">
                                        <td><?php echo htmlspecialchars($request['id']); ?></td>
                                        <td><?php echo htmlspecialchars($request['created_at']); ?></td>
                                        <td><?php echo htmlspecialchars($request['requester_name']); ?></td>
                                        <td><?php echo htmlspecialchars($request['department_name']); ?></td>
                                        <td><?php echo htmlspecialchars($request['request_type']); ?></td>
                                        <td>₱<?php echo number_format(htmlspecialchars($request['amount']), 2); ?></td>
                                        <td><span class="status-badge status-<?php echo htmlspecialchars(strtolower($request['status'])); ?>"><?php echo htmlspecialchars($request['status']); ?></span></td>
                                        <td class="table-actions">
                                            <a href="requests.php?id=<?php echo htmlspecialchars($request['id']); ?>" class="view-details-btn">View Details</a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="8">No financial requests found.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </section>
            <?php endif; ?>
        </main>
    </div>

    <div id="actionModal" class="modal">
        <div class="modal-content">
            <span class="close-btn">&times;</span>
            <h2 id="modal-title"></h2>
            <p>Please provide a reason or comments for this action.</p>
            <form id="actionForm" action="update_request_status.php" method="POST">
                <input type="hidden" id="requestId" name="request_id">
                <input type="hidden" id="requestStatus" name="status">
                <div class="form-group">
                    <label for="comments">Comments (Optional)</label>
                    <textarea id="comments" name="comments" rows="4"></textarea>
                </div>
                <button type="submit" id="modal-submit-btn">Submit</button>
            </form>
        </div>
    </div>
    <script src="./js/dashboard.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // General Modal and form handling
            const actionModal = document.getElementById('actionModal');
            const modalTitle = document.getElementById('modal-title');
            const requestIdInput = document.getElementById('requestId');
            const requestStatusInput = document.getElementById('requestStatus');
            const actionForm = document.getElementById('actionForm');

            // Find all action buttons
            const approveButtons = document.querySelectorAll('.approve-btn');
            const rejectButtons = document.querySelectorAll('.reject-btn');
            const closeBtn = actionModal.querySelector('.close-btn');

            approveButtons.forEach(button => {
                button.addEventListener('click', () => {
                    const requestId = button.getAttribute('data-id');
                    modalTitle.textContent = 'Approve Request';
                    requestIdInput.value = requestId;
                    requestStatusInput.value = 'Approved';
                    actionModal.style.display = 'block';
                });
            });

            rejectButtons.forEach(button => {
                button.addEventListener('click', () => {
                    const requestId = button.getAttribute('data-id');
                    modalTitle.textContent = 'Reject Request';
                    requestIdInput.value = requestId;
                    requestStatusInput.value = 'Rejected';
                    actionModal.style.display = 'block';
                });
            });

            closeBtn.addEventListener('click', () => {
                actionModal.style.display = 'none';
            });

            window.onclick = function(event) {
                if (event.target === actionModal) {
                    actionModal.style.display = 'none';
                }
            };
            
            // Handle form submission
            actionForm.addEventListener('submit', function(event) {
                event.preventDefault();
                const formData = new FormData(this);
                
                fetch(this.action, {
                    method: 'POST',
                    body: formData
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        alert(data.message);
                        window.location.reload();
                    } else {
                        alert("Error: " + data.message);
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('An error occurred. Please try again.');
                });
            });

            // The original logic here was correct, so I've updated it to use <a> tags instead of buttons for consistency with your link-based navigation.
            // The logic to redirect to disbursement.php with the ID in the URL is already correct.
            // const disburseButtons = document.querySelectorAll('.disburse-btn');
            // disburseButtons.forEach(button => {
            //      button.addEventListener('click', () => {
            //          const requestId = button.getAttribute('data-id');
            //          window.location.href = 'disbursement.php?request_id=' + requestId;
            //      });
            // });

            // --- Search and Filter Functionality ---
            const searchBar = document.getElementById('search-bar');
            const statusFilter = document.getElementById('status-filter');
            const tableBody = document.getElementById('requests-table-body');
            const rows = tableBody.getElementsByTagName('tr');

            const filterTable = () => {
                const searchValue = searchBar.value.toLowerCase();
                const statusValue = statusFilter.value.toLowerCase();

                for (let i = 0; i < rows.length; i++) {
                    const row = rows[i];
                    const id = row.cells[0].textContent.toLowerCase();
                    const requester = row.cells[2].textContent.toLowerCase();
                    const amount = row.cells[5].textContent.toLowerCase();
                    const status = row.getAttribute('data-status').toLowerCase();
                    
                    const matchesSearch = id.includes(searchValue) || requester.includes(searchValue) || amount.includes(searchValue);
                    const matchesStatus = (statusValue === '' || status === statusValue);

                    if (matchesSearch && matchesStatus) {
                        row.style.display = '';
                    } else {
                        row.style.display = 'none';
                    }
                }
            };

            searchBar.addEventListener('keyup', filterTable);
            statusFilter.addEventListener('change', filterTable);
        });
    </script>
</body>
</html>