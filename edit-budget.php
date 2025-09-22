<?php
session_start();
include_once 'db_connect.php';

// Check if the user is an Accountant
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'Accountant') {
    header("Location: login.php");
    exit();
}

$conn = connection();
$error_message = null;
$budget = null;

// Check if an ID is provided in the URL
if (isset($_GET['id']) && is_numeric($_GET['id'])) {
    $budget_id = $_GET['id'];

    // Fetch the budget data for editing
    $sql_fetch = "SELECT b.id, d.name as department_name, b.allocated_amount, b.fiscal_year 
                  FROM budgets b 
                  JOIN departments d ON b.department_id = d.id 
                  WHERE b.id = ?";
    
    $stmt = $conn->prepare($sql_fetch);
    $stmt->bind_param("i", $budget_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $budget = $result->fetch_assoc();
    } else {
        $error_message = "Budget not found.";
    }
} else {
    $error_message = "Invalid budget ID.";
}

// Handle form submission for updating the budget
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['update_budget'])) {
    $budget_id = $_POST['budget_id'];
    $new_allocated_amount = $_POST['allocated_amount'];
    
    // Basic validation
    if (!empty($new_allocated_amount) && is_numeric($new_allocated_amount) && $new_allocated_amount >= 0) {
        $sql_update = "UPDATE budgets SET allocated_amount = ? WHERE id = ?";
        $stmt_update = $conn->prepare($sql_update);
        $stmt_update->bind_param("di", $new_allocated_amount, $budget_id);

        if ($stmt_update->execute()) {
            $_SESSION['message'] = "Budget updated successfully!";
            header("Location: budget-management.php");
            exit();
        } else {
            $error_message = "Error updating budget: " . $conn->error;
        }
    } else {
        $error_message = "Invalid amount entered. Please enter a valid number.";
    }
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Edit Budget - HFMS</title>
    <link rel="stylesheet" href="./css/dashboard.css" />
</head>
<body>
    <header class="top-header">
        </header>

    <div class="dashboard-container">
        <aside class="sidebar">
            </aside>

        <main class="main-content">
            <h2>Edit Budget</h2>
            <?php if (!empty($error_message)): ?>
                <div class="error-message">
                    <?php echo htmlspecialchars($error_message); ?>
                </div>
            <?php endif; ?>

            <?php if ($budget): ?>
                <div class="edit-form-container card">
                    <form action="edit-budget.php?id=<?php echo htmlspecialchars($budget['id']); ?>" method="POST">
                        <input type="hidden" name="budget_id" value="<?php echo htmlspecialchars($budget['id']); ?>">

                        <div class="form-group">
                            <label for="department_name">Department:</label>
                            <input type="text" id="department_name" name="department_name" value="<?php echo htmlspecialchars($budget['department_name']); ?>" disabled />
                        </div>
                        
                        <div class="form-group">
                            <label for="fiscal_year">Fiscal Year:</label>
                            <input type="text" id="fiscal_year" name="fiscal_year" value="<?php echo htmlspecialchars($budget['fiscal_year']); ?>" disabled />
                        </div>

                        <div class="form-group">
                            <label for="allocated_amount">Allocated Amount:</label>
                            <input type="number" id="allocated_amount" name="allocated_amount" step="0.01" value="<?php echo htmlspecialchars($budget['allocated_amount']); ?>" required />
                        </div>

                        <div class="form-actions">
                            <button type="submit" name="update_budget" class="submit-button">Update Budget</button>
                            <a href="budget-management.php" class="cancel-link">Cancel</a>
                        </div>
                    </form>
                </div>
            <?php else: ?>
                <div class="info-message">
                    <p>No budget record found for editing.</p>
                </div>
            <?php endif; ?>
        </main>
    </div>
    <script src="./js/dashboard.js"></script>
</body>
</html>