<?php
include_once 'db_connect.php';
include_once 'update_balances.php'; // Contains the updateAccountBalance function

$conn = connection();

if ($conn) {
    // Fetch all account IDs from the chart_of_accounts table
    $sql = "SELECT id FROM chart_of_accounts";
    $result = mysqli_query($conn, $sql);

    if ($result) {
        $account_ids = [];
        while ($row = mysqli_fetch_assoc($result)) {
            $account_ids[] = $row['id'];
        }
        mysqli_free_result($result);

        echo "Starting balance recalculation for all accounts...<br>";

        foreach ($account_ids as $accountId) {
            if (updateAccountBalance($conn, $accountId)) {
                echo "Successfully updated balance for account ID: {$accountId}<br>";
            } else {
                echo "Failed to update balance for account ID: {$accountId}<br>";
            }
        }

        echo "Recalculation complete.";

    } else {
        echo "Error fetching account IDs: " . mysqli_error($conn);
    }

    $conn->close();
} else {
    echo "Database connection failed.";
}
?>