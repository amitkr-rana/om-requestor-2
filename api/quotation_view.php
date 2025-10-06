<?php
require_once '../includes/functions.php';
require_once '../includes/quotation_pdf.php';

// Only approvers can access this endpoint
if ($_SESSION['role'] !== 'approver') {
    http_response_code(403);
    echo json_encode(['error' => 'Access denied']);
    exit;
}

header('Content-Type: text/html; charset=UTF-8');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

$quotation_id = (int)($_GET['id'] ?? 0);

if ($quotation_id <= 0) {
    http_response_code(400);
    echo '<h1>Error: Invalid quotation ID</h1>';
    exit;
}

try {
    // Verify quotation exists and user has access
    $quotation = $db->fetch(
        "SELECT q.*
         FROM quotations_new q
         WHERE q.id = ? AND q.organization_id = ?",
        [$quotation_id, $_SESSION['organization_id']]
    );

    if (!$quotation) {
        http_response_code(404);
        echo '<h1>Error: Quotation not found or access denied</h1>';
        exit;
    }

    // Only allow viewing of sent quotations (pending approval)
    if ($quotation['status'] !== 'sent') {
        http_response_code(403);
        echo '<h1>Error: This quotation is not available for viewing</h1>';
        exit;
    }

    // Use the same QuotationPDF class that admin uses for consistency
    $pdfGenerator = new QuotationPDF();
    $pdfGenerator->previewPDF($quotation_id);

} catch (Exception $e) {
    http_response_code(500);
    echo '<h1>Error: Failed to load quotation</h1><p>' . htmlspecialchars($e->getMessage()) . '</p>';
}
?>