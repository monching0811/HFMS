<?php
// Start a session to store user data
session_start();

// Include the file that contains the connection() function
include_once 'db_connect.php';

// Call the connection() function to get the database connection object
$conn = connection();

$error_message = "";

// Check if the form was submitted
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Get the username and password from the form
    $username = $_POST['username'];
    $password = $_POST['password'];

    // Prepare a SQL statement to prevent SQL injection
    $sql = "SELECT id, password_hash, role, full_name, department_id FROM Users WHERE username = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        // User exists, now verify the password
        $user = $result->fetch_assoc();
        
        // Use password_verify() to securely check the password hash
        if (password_verify($password, $user['password_hash'])) {
            // Password is correct, set session variables
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['full_name'] = $user['full_name'];
            $_SESSION['role'] = $user['role'];
            $_SESSION['department_id'] = $user['department_id'];

            // Redirect based on user role
            if ($user['role'] == 'Employee') {
                header("Location: employee-dashboard.php");
                exit();
            } elseif ($user['role'] == 'Accountant') {
                header("Location: accountant-dashboard.php");
                exit();
            } else {
                // For any other roles not yet implemented
                $error_message = "Your role is not an employee or an accountant. Access denied.";
            }
        } else {
            // Invalid password
            $error_message = "Invalid username or password.";
        }
    } else {
        // Username not found
        $error_message = "Invalid username or password.";
    }

    $stmt->close();
}

// Close the database connection
if (isset($conn)) {
    $conn->close();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>HFMS - Login</title>
    <link rel="stylesheet" href="./css/login.css" />
    <link
      href="https://fonts.googleapis.com/css2?family=Roboto:wght@400;700&display=swap"
      rel="stylesheet"
    />
</head>
<body>
    <header>
      <div class="logo-container">
        <img src="./images/bcp-logo.png" alt="BCP Logo" class="logo" />
        <h1>Hospital Financial Management System (HFMS)</h1>
      </div>
    </header>

    <main class="login-section">
      <div class="login-form-container">
        <h2>Log in to HFMS</h2>
        <form id="login-form" action="login.php" method="POST">
          <?php if (!empty($error_message)): ?>
            <p class="error-message"><?php echo $error_message; ?></p>
          <?php endif; ?>
          <div class="form-group">
            <label for="username">Username/Email</label>
            <input
              type="text"
              id="username"
              name="username"
              placeholder="Enter your username"
              required
            />
          </div>
          <div class="form-group">
            <label for="password">Password</label>
            <input
              type="password"
              id="password"
              name="password"
              placeholder="Enter your password"
              required
            />
          </div>
          <div class="form-options">
            <label>
              <input type="checkbox" name="remember-me" /> Remember Me
            </label>
            <a href="#" class="forgot-password">Forgot Password?</a>
          </div>
          <button type="submit" class="submit-button">Log In</button>
        </form>
      </div>
    </main>
</body>
</html>