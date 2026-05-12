<?php
require_once 'config.php';
requireLogin();
require_once('tcpdf/tcpdf.php');

$filter = $_GET['filter'] ?? 'month';

switch ($filter) {
    case 'today':
        $start_date = date('Y-m-d');
        $end_date = date('Y-m-d');
        $period_label = 'Today';
        break;
    case 'week':
        $start_date = date('Y-m-d', strtotime('monday this week'));
        $end_date = date('Y-m-d');
        $period_label = 'This Week';
        break;
    case 'month':
        $start_date = date('Y-m-01');
        $end_date = date('Y-m-d');
        $period_label = 'This Month';
        break;
    case 'all':
        $start_date = '2020-01-01';
        $end_date = date('Y-m-d');
        $period_label = 'All Time';
        break;
    default:
        $start_date = date('Y-m-01');
        $end_date = date('Y-m-d');
        $period_label = 'This Month';
}

// Get all data
$all_transactions = [];
$result = mysqli_query($conn, "
    SELECT t.*, u.name as user_name, u.unique_id, m.name as medicine_name, m.dosage
    FROM transactions t
    JOIN users u ON t.user_id = u.id
    JOIN medicines m ON t.medicine_id = m.id
    WHERE DATE(t.transaction_date) BETWEEN '$start_date' AND '$end_date'
    ORDER BY t.transaction_date DESC
");
while ($row = mysqli_fetch_assoc($result)) {
    $all_transactions[] = $row;
}

$total_transactions = count($all_transactions);
$total_dispensed = array_sum(array_column($all_transactions, 'quantity_dispensed'));
$unique_users = count(array_unique(array_column($all_transactions, 'user_id')));

$top_medicines = [];
$result = mysqli_query($conn, "
    SELECT m.name, m.dosage, SUM(t.quantity_dispensed) as total, COUNT(t.id) as transactions
    FROM transactions t
    JOIN medicines m ON t.medicine_id = m.id
    WHERE DATE(t.transaction_date) BETWEEN '$start_date' AND '$end_date'
    GROUP BY m.id ORDER BY total DESC LIMIT 10
");
while ($row = mysqli_fetch_assoc($result)) {
    $top_medicines[] = $row;
}

// Create PDF
$pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);

$pdf->SetCreator('Medicine Dispenser System');
$pdf->SetAuthor('Barangay Pasong Camachile 1');
$pdf->SetTitle('Medicine Dispenser Report - ' . $period_label);
$pdf->SetSubject('Transaction Report');

$pdf->SetMargins(15, 15, 15);
$pdf->SetHeaderMargin(5);
$pdf->SetFooterMargin(10);
$pdf->SetAutoPageBreak(TRUE, 15);

$pdf->AddPage();
$pdf->SetFont('helvetica', '', 10);

// Title
$pdf->SetFont('helvetica', 'B', 20);
$pdf->SetTextColor(45, 122, 79);
$pdf->Cell(0, 10, 'Medicine Dispenser Report', 0, 1, 'C');
$pdf->Ln(3);

// Report info
$pdf->SetFont('helvetica', '', 10);
$pdf->SetTextColor(0, 0, 0);
$pdf->Cell(0, 6, 'Barangay Pasong Camachile 1, General Trias, Cavite', 0, 1, 'C');
$pdf->Cell(0, 6, 'Period: ' . $period_label . ' (' . date('M d, Y', strtotime($start_date)) . ' - ' . date('M d, Y', strtotime($end_date)) . ')', 0, 1, 'C');
$pdf->Cell(0, 6, 'Generated: ' . date('F d, Y h:i A'), 0, 1, 'C');
$pdf->Ln(8);

// Summary
$pdf->SetFont('helvetica', 'B', 14);
$pdf->SetTextColor(45, 122, 79);
$pdf->Cell(0, 8, 'Summary Statistics', 0, 1);
$pdf->Ln(2);

$pdf->SetFont('helvetica', '', 10);
$pdf->SetFillColor(232, 245, 233);
$pdf->SetTextColor(0, 0, 0);

$colWidth = 45;
$pdf->Cell($colWidth, 8, 'Total Transactions:', 1, 0, 'L', true);
$pdf->SetFont('helvetica', 'B', 10);
$pdf->Cell($colWidth, 8, $total_transactions, 1, 0, 'C');
$pdf->SetFont('helvetica', '', 10);
$pdf->Cell($colWidth, 8, 'Medicines Dispensed:', 1, 0, 'L', true);
$pdf->SetFont('helvetica', 'B', 10);
$pdf->Cell($colWidth, 8, $total_dispensed, 1, 1, 'C');

$pdf->SetFont('helvetica', '', 10);
$pdf->Cell($colWidth, 8, 'Unique Users:', 1, 0, 'L', true);
$pdf->SetFont('helvetica', 'B', 10);
$pdf->Cell($colWidth, 8, $unique_users, 1, 0, 'C');
$pdf->SetFont('helvetica', '', 10);
$pdf->Cell($colWidth, 8, 'Avg per Transaction:', 1, 0, 'L', true);
$pdf->SetFont('helvetica', 'B', 10);
$pdf->Cell($colWidth, 8, $total_transactions > 0 ? round($total_dispensed / $total_transactions, 1) : 0, 1, 1, 'C');
$pdf->Ln(8);

// Top Medicines
$pdf->SetFont('helvetica', 'B', 14);
$pdf->SetTextColor(45, 122, 79);
$pdf->Cell(0, 8, 'Top 10 Medicines', 0, 1);
$pdf->Ln(2);

$pdf->SetFont('helvetica', 'B', 9);
$pdf->SetFillColor(45, 122, 79);
$pdf->SetTextColor(255, 255, 255);
$pdf->Cell(10, 7, '#', 1, 0, 'C', true);
$pdf->Cell(70, 7, 'Medicine Name', 1, 0, 'L', true);
$pdf->Cell(50, 7, 'Dosage', 1, 0, 'L', true);
$pdf->Cell(25, 7, 'Total', 1, 0, 'C', true);
$pdf->Cell(25, 7, 'Trans.', 1, 1, 'C', true);

$pdf->SetFont('helvetica', '', 9);
$pdf->SetTextColor(0, 0, 0);
$rank = 1;
foreach ($top_medicines as $med) {
    $pdf->Cell(10, 6, $rank++, 1, 0, 'C');
    $pdf->Cell(70, 6, $med['name'], 1, 0, 'L');
    $pdf->Cell(50, 6, $med['dosage'], 1, 0, 'L');
    $pdf->SetFont('helvetica', 'B', 9);
    $pdf->Cell(25, 6, $med['total'], 1, 0, 'C');
    $pdf->SetFont('helvetica', '', 9);
    $pdf->Cell(25, 6, $med['transactions'], 1, 1, 'C');
}
$pdf->Ln(8);

// All Transactions
$pdf->AddPage();
$pdf->SetFont('helvetica', 'B', 14);
$pdf->SetTextColor(45, 122, 79);
$pdf->Cell(0, 8, 'All Transactions (' . count($all_transactions) . ' records)', 0, 1);
$pdf->Ln(2);

$pdf->SetFont('helvetica', 'B', 8);
$pdf->SetFillColor(45, 122, 79);
$pdf->SetTextColor(255, 255, 255);
$pdf->Cell(35, 6, 'Date & Time', 1, 0, 'L', true);
$pdf->Cell(45, 6, 'User', 1, 0, 'L', true);
$pdf->Cell(50, 6, 'Medicine', 1, 0, 'L', true);
$pdf->Cell(35, 6, 'Dosage', 1, 0, 'L', true);
$pdf->Cell(15, 6, 'Qty', 1, 1, 'C', true);

$pdf->SetFont('helvetica', '', 8);
$pdf->SetTextColor(0, 0, 0);
foreach ($all_transactions as $trans) {
    $pdf->Cell(35, 5, date('M d, Y h:i A', strtotime($trans['transaction_date'])), 1, 0, 'L');
    $pdf->Cell(45, 5, substr($trans['user_name'], 0, 25), 1, 0, 'L');
    $pdf->Cell(50, 5, substr($trans['medicine_name'], 0, 30), 1, 0, 'L');
    $pdf->Cell(35, 5, substr($trans['dosage'], 0, 20), 1, 0, 'L');
    $pdf->SetFont('helvetica', 'B', 8);
    $pdf->Cell(15, 5, $trans['quantity_dispensed'], 1, 1, 'C');
    $pdf->SetFont('helvetica', '', 8);
}

// Output
$pdf->Output('Medicine_Report_' . $period_label . '_' . date('Y-m-d') . '.pdf', 'D');
?>