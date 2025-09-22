<?php
// Include the FPDF library
require('fpdf/fpdf.php'); // Adjust path as necessary

// Include database connection
include_once 'db_connect.php';
$conn = connection();

// Check for the disbursement ID
$disbursement_id = isset($_GET['id']) ? (int)$_GET['id'] : null;

if (!$disbursement_id) {
    die("Error: No disbursement ID specified.");
}

// Fetch disbursement details
$sql_details = "
    SELECT
        d.id, d.request_id, d.amount, d.description, d.status, d.created_at,
        u.full_name AS created_by_user_name,
        r.request_type AS request_title,
        r.user_id AS recipient_user_id
    FROM disbursements d
    LEFT JOIN users u ON d.created_by_user_id = u.id
    LEFT JOIN requests r ON d.request_id = r.id
    WHERE d.id = ?
";
$stmt_details = $conn->prepare($sql_details);
$stmt_details->bind_param("i", $disbursement_id);
$stmt_details->execute();
$result_details = $stmt_details->get_result();
$disbursement_details = $result_details->fetch_assoc();
$stmt_details->close();

// Fetch disbursement items
$sql_items = "
    SELECT item_description, amount, reference_number, expense_account_id
    FROM disbursement_items
    WHERE disbursement_id = ?
";
$stmt_items = $conn->prepare($sql_items);
$stmt_items->bind_param("i", $disbursement_id);
$stmt_items->execute();
$result_items = $stmt_items->get_result();
$disbursement_items = $result_items->fetch_all(MYSQLI_ASSOC);
$stmt_items->close();


if (!$disbursement_details) {
    die("Error: Disbursement not found.");
}

// Get recipient name for manual disbursement or from the request
$recipient_name = "N/A";
if ($disbursement_details['request_id']) {
    // If there's a linked request, get the requester's name
    $sql_requester = "SELECT full_name FROM users WHERE id = ?";
    $stmt_requester = $conn->prepare($sql_requester);
    $stmt_requester->bind_param("i", $disbursement_details['recipient_user_id']);
    $stmt_requester->execute();
    $result_requester = $stmt_requester->get_result();
    $requester_data = $result_requester->fetch_assoc();
    if ($requester_data) {
        $recipient_name = $requester_data['full_name'];
    }
    $stmt_requester->close();
} else {
    // For manual disbursements, we'll use a placeholder or the created_by user
    $recipient_name = $disbursement_details['created_by_user_name'];
}


// --- Start PDF Generation ---
$pdf = new FPDF();
$pdf->AddPage();
$pdf->SetFont('Arial', 'B', 16);

// Header
$pdf->Cell(0, 10, 'Disbursement Report - HFMS', 0, 1, 'C');
$pdf->SetFont('Arial', 'B', 12);
$pdf->Cell(0, 10, 'Disbursement ID: ' . $disbursement_details['id'], 0, 1);
$pdf->Line(10, 30, 200, 30); // Draw a line

// Details
$pdf->Ln(10);
$pdf->SetFont('Arial', '', 10);
$pdf->Cell(50, 7, 'Recipient:', 0);
$pdf->Cell(0, 7, $recipient_name, 0, 1);
$pdf->Cell(50, 7, 'Date:', 0);
$pdf->Cell(0, 7, date('Y-m-d H:i:s', strtotime($disbursement_details['created_at'])), 0, 1);
$pdf->Cell(50, 7, 'Total Amount:', 0);
$pdf->Cell(0, 7, 'P' . number_format($disbursement_details['amount'], 2), 0, 1);
$pdf->Cell(50, 7, 'Status:', 0);
$pdf->Cell(0, 7, $disbursement_details['status'], 0, 1);
$pdf->Cell(50, 7, 'Overall Description:', 0);
$pdf->MultiCell(0, 7, $disbursement_details['description']);

// Itemized Breakdown
$pdf->Ln(10);
$pdf->SetFont('Arial', 'B', 10);
$pdf->Cell(0, 10, 'Itemized Breakdown', 0, 1);
$pdf->SetFillColor(244, 247, 249);
$pdf->Cell(70, 7, 'Description', 1, 0, 'L', true);
$pdf->Cell(40, 7, 'Account', 1, 0, 'L', true);
$pdf->Cell(40, 7, 'Amount', 1, 0, 'L', true);
$pdf->Cell(40, 7, 'Reference Number', 1, 1, 'L', true);

$pdf->SetFont('Arial', '', 10);
if (!empty($disbursement_items)) {
    foreach ($disbursement_items as $item) {
        $account_name = "N/A"; // Changed variable name to avoid conflict
        if ($disbursement_details['request_id']) {
            // For linked disbursements, get the account name from the original request
            $sql_account = "SELECT ca.account_name FROM requests r LEFT JOIN chart_of_accounts ca ON r.expense_account_id = ca.id WHERE r.id = ?";
            $stmt_account = $conn->prepare($sql_account);
            $stmt_account->bind_param("i", $disbursement_details['request_id']);
            $stmt_account->execute();
            $result_account = $stmt_account->get_result();
            $account_data = $result_account->fetch_assoc();
            $account_name = $account_data['account_name'] ?? "N/A";
            $stmt_account->close();
        } else {
            // For manual disbursements, get the account name from the disbursement_items table
            $sql_account = "SELECT account_name FROM chart_of_accounts WHERE id = ?";
            $stmt_account = $conn->prepare($sql_account);
            $stmt_account->bind_param("i", $item['expense_account_id']);
            $stmt_account->execute();
            $result_account = $stmt_account->get_result();
            $account_data = $result_account->fetch_assoc();
            $account_name = $account_data['account_name'] ?? "N/A";
            $stmt_account->close();
        }
        $pdf->Cell(70, 7, $item['item_description'], 1, 0);
        $pdf->Cell(40, 7, $account_name, 1, 0);
        $pdf->Cell(40, 7, 'P' . number_format($item['amount'], 2), 1, 0);
        $pdf->Cell(40, 7, $item['reference_number'], 1, 1);
    }
} else {
    $pdf->Cell(190, 7, 'No itemized details found.', 1, 1, 'C');
}

// Linked Request (if available)
if ($disbursement_details['request_id']) {
    $sql_linked_request = "
        SELECT r.id, r.request_type, u.full_name AS requester_name, d.name AS department_name, r.amount
        FROM requests r
        LEFT JOIN users u ON r.user_id = u.id
        LEFT JOIN departments d ON r.department_id = d.id
        WHERE r.id = ?
    ";
    $stmt_linked = $conn->prepare($sql_linked_request);
    $stmt_linked->bind_param("i", $disbursement_details['request_id']);
    $stmt_linked->execute();
    $result_linked = $stmt_linked->get_result();
    $linked_request_details = $result_linked->fetch_assoc();
    $stmt_linked->close();

    $pdf->Ln(10);
    $pdf->SetFont('Arial', 'B', 10);
    $pdf->Cell(0, 10, 'Linked Request Information', 0, 1);
    $pdf->SetFont('Arial', '', 10);
    $pdf->Cell(50, 7, 'Request ID:', 0);
    $pdf->Cell(0, 7, $linked_request_details['id'], 0, 1);
    $pdf->Cell(50, 7, 'Request Type:', 0);
    $pdf->Cell(0, 7, $linked_request_details['request_type'], 0, 1);
    $pdf->Cell(50, 7, 'Requester:', 0);
    $pdf->Cell(0, 7, $linked_request_details['requester_name'], 0, 1);
    $pdf->Cell(50, 7, 'Department:', 0);
    $pdf->Cell(0, 7, $linked_request_details['department_name'], 0, 1);
    $pdf->Cell(50, 7, 'Original Amount:', 0);
    $pdf->Cell(0, 7, 'P' . number_format($linked_request_details['amount'], 2), 0, 1);
}

// Footer
$pdf->SetY(-15);
$pdf->SetFont('Arial', 'I', 8);
$pdf->Cell(0, 10, 'Page ' . $pdf->PageNo() . '/{nb}', 0, 0, 'C');

$pdf->Output('I', 'Disbursement_Report_' . $disbursement_details['id'] . '.pdf');
exit;

// Correct place to close the connection is here, at the very end
mysqli_close($conn);
?>