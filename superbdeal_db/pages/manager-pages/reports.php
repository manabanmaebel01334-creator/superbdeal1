<?php
// =========================================================
// 1. PHP BLOCK TO HANDLE ALL BACKEND LOGIC
// =========================================================
if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    session_start();
}

// Ensure config is loaded
// We use a relative path that should work from the manager/ folder
require_once __DIR__ .'/../../config.php'; 

// --- Helper Function ---
/**
 * Returns a start and end date based on a selected range.
 * @param string $range - e.g., '7days', '1month'
 * @return array ['start_date' => 'Y-m-d H:i:s', 'end_date' => 'Y-m-d H:i:s']
 */
function get_date_interval($range) {
    $end_date = date('Y-m-d 23:59:59');
    $start_date = date('Y-m-d 00:00:00');

    switch ($range) {
        case '7days':
            $start_date = date('Y-m-d 00:00:00', strtotime('-6 days'));
            break;
        case '1month':
            $start_date = date('Y-m-d 00:00:00', strtotime('-1 month'));
            break;
        case '2months':
            $start_date = date('Y-m-d 00:00:00', strtotime('-2 months'));
            break;
        case '3months':
            $start_date = date('Y-m-d 00:00:00', strtotime('-3 months'));
            break;
        case '6months':
            $start_date = date('Y-m-d 00:00:00', strtotime('-6 months'));
            break;
    }
    return ['start_date' => $start_date, 'end_date' => $end_date];
}

$action = $_REQUEST['action'] ?? null;
$pdo = $GLOBALS['pdo'] ?? null;

// Centralized error handling for AJAX
function send_json_error($message, $code = 500) {
    http_response_code($code);
    echo json_encode(['status' => 'error', 'message' => $message]);
    exit;
}

// =========================================================
// --- REPORT RENDERING FUNCTIONS (PDF PREVIEW) ---
// =========================================================

// --- General PDF HTML Template (Includes KPI Box and Detailed Table Structure) ---
function get_base_pdf_html($report_title, $start_date, $end_date, $kpi_html, $detailed_table_html, $username, $date_generated) {
    
    // --- Formatted Period Dates ---
    $formatted_start_date_period = date('F d, Y', strtotime($start_date));
    $formatted_end_date_period = date('F d, Y', strtotime($end_date));

    $html = '<!DOCTYPE html>
    <html>
    <head>
        <title>' . htmlspecialchars($report_title) . ' Report</title>
        <style>
            /* Base styles for viewing */
            body { font-family: Arial, Helvetica, sans-serif; margin: 0; color: #333; font-size: 10pt; background-color: #f0f0f0; }
            .report-page { background-color: white; padding: 40px; margin: 20px auto; max-width: 800px; box-shadow: 0 0 10px rgba(0,0,0,0.2); }
            
            /* Print styles for high-quality browser printing */
            @page {
                size: A4;
                margin: 20mm;
            }
            @media print {
                body { background: none; }
                .report-page { box-shadow: none; margin: 0; padding: 0; }
                .print-controls { display: none; }
                
                /* Header */
                .header { border-bottom: 3px solid #333; padding-bottom: 15px; margin-bottom: 25px; }
                .logo-placeholder { font-size: 16pt; font-weight: bold; color: #2c3e50; margin-bottom: 5px; } 
                h1 { margin: 0; font-size: 24pt; color: #2c3e50; font-weight: 700; }
                h2 { margin: 5px 0 0 0; font-size: 12pt; font-weight: normal; color: #7f8c8d; }

                /* Executive Summary Boxes (KPI style) */
                .kpi-container {
                    display: flex;
                    justify-content: space-between;
                    margin-bottom: 30px;
                    padding: 0 5px; 
                }
                .kpi-box {
                    flex: 1;
                    padding: 15px 10px;
                    border: 1px solid #ddd;
                    border-left: none; 
                    text-align: center;
                    background-color: #fcfcfc;
                    box-shadow: 0 2px 4px rgba(0,0,0,0.05);
                }
                .kpi-box:first-child { 
                    border-left: 1px solid #ddd;
                    border-top-left-radius: 5px;
                    border-bottom-left-radius: 5px;
                }
                .kpi-box:last-child {
                    border-top-right-radius: 5px;
                    border-bottom-right-radius: 5px;
                }

                .kpi-label { font-size: 9pt; color: #7f8c8d; text-transform: uppercase; margin-bottom: 5px; font-weight: bold; }
                .kpi-value { font-family: \'Arial Black\', Gadget, sans-serif; font-size: 16pt; font-weight: 700; color: #007bff; }
                
                /* Table Section Header */
                .section-title {
                    font-size: 14pt;
                    font-weight: bold;
                    color: #2c3e50;
                    margin-top: 35px; 
                    margin-bottom: 15px;
                    border-bottom: 2px solid #333; 
                    padding-bottom: 5px;
                }

                /* Table Styling */
                table { width: 100%; border-collapse: collapse; margin-top: 0; table-layout: fixed; }
                th, td { padding: 8px 12px; border: none; font-size: 9pt; border-bottom: 1px solid #eee; }
                
                /* Header row */
                th { 
                    background-color: #e9e9e9; 
                    color: #2c3e50; 
                    font-weight: bold; 
                    text-transform: uppercase;
                    border-bottom: 2px solid #ccc;
                    border-top: 1px solid #ccc;
                    font-size: 8pt;
                }
                
                /* Alternating row colors (subtle) */
                tr:nth-child(even) { background-color: #fcfcfc; }
                
                /* Footer */
                .footer { border-top: 1px solid #ccc; padding-top: 15px; margin-top: 40px; font-size: 9pt; text-align: center; color: #7f8c8d; }
            }
        </style>
        <script>
            // Function to manually trigger the print/save dialog
            function triggerSaveAsPdf() {
                window.print();
            }
        </script>
    </head>
    <body>
        <div class="print-controls" style="text-align: center; padding: 20px 0; background-color: #333; color: white;">
            <p style="font-size: 14px; margin-bottom: 10px;">To save this report as a PDF, click the button below and select "Save as PDF" or "Print to PDF" in the destination settings.</p>
            <button onclick="triggerSaveAsPdf()" style="padding: 10px 20px; background-color: #007bff; color: white; border: none; border-radius: 5px; cursor: pointer; font-weight: bold; margin: 5px;">
                Save as PDF (Triggers Print Dialog)
            </button>
            <button onclick="window.close()" style="padding: 10px 20px; background-color: #ccc; color: #333; border: none; border-radius: 5px; cursor: pointer; font-weight: bold; margin: 5px;">
                Close Preview
            </button>
        </div>
        
        <div class="report-page">
            <div class="header">
                <div class="logo-placeholder">SUPERBDEAL CORP.</div>
                <h1>' . htmlspecialchars($report_title) . '</h1>
                <h2>For the Period ' . $formatted_start_date_period . ' – ' . $formatted_end_date_period . '</h2>
            </div>
            
            ' . $kpi_html . '

            <div class="section-title">Detailed Transaction Data</div>
            ' . $detailed_table_html . '
            
            <div class="footer">
                Generated by: ' . htmlspecialchars($username) . ' | Generated on: ' . htmlspecialchars($date_generated) . '
                <!-- Page numbers handled automatically by browser print function (Page X of Y) -->
            </div>
        </div>
    </body></html>';
    
    return $html;
}

// --- 1. FINANCIAL REPORT RENDERER ---
function render_pdf_html_financial($report_title, $start_date, $end_date, $report_data, $summary) {
    $username = 'Manager';
    $date_generated = date('Y-m-d H:i:s');
    
    // Summary values
    $total_paid_f = '₱' . number_format($summary['total_paid'], 2);
    $total_partial_paid_f = '₱' . number_format($summary['total_partial_paid'], 2);
    $grand_total_f = '₱' . number_format($summary['grand_total'], 2);
    $total_orders = count($report_data); 

    // KPI Summary HTML
    $kpi_html = '<div class="kpi-container">
                <div class="kpi-box" style="border-left: 1px solid #ddd; background-color: #e6f7ff;">
                    <div class="kpi-label">Total Sales (Gross)</div>
                    <div class="kpi-value" style="color: #007bff;">' . $grand_total_f . '</div>
                </div>
                <div class="kpi-box" style="background-color: #f0fff0;">
                    <div class="kpi-label">Total Amount Collected (Paid)</div>
                    <div class="kpi-value" style="color: #28a745;">' . $total_paid_f . '</div>
                </div>
                <div class="kpi-box" style="background-color: #fff0f0;">
                    <div class="kpi-label">Partial / Outstanding Payments</div>
                    <div class="kpi-value" style="color: #dc3545;">' . $total_partial_paid_f . '</div>
                </div>
                <div class="kpi-box" style="background-color: #f7f7f7;">
                    <div class="kpi-label">Total Orders Completed</div>
                    <div class="kpi-value" style="color: #555;">' . $total_orders . '</div>
                </div>
            </div>';

    // Detailed Table HTML
    if (empty($report_data)) {
        $detailed_table_html = '<p>No completed transaction data found for this period to display in the detailed table.</p>';
    } else {
        $detailed_table_html = '<table>
            <thead>
                <tr>
                    <th class="col-date" style="width: 35%; text-align: left;">Date & Time</th>
                    <th class="col-amount" style="width: 25%; text-align: right;">Amount</th>
                    <th class="col-payment" style="width: 20%; text-align: left;">Payment Method</th>
                    <th class="col-status" style="width: 20%; text-align: left;">Payment Status</th>
                </tr>
            </thead>
            <tbody>';

        foreach ($report_data as $row) {
            $formatted_amount = '₱' . number_format((float)$row['amount'], 2);
            $formatted_date = date('F d, Y H:i:s', strtotime($row['created_at'])); 
            
            $detailed_table_html .= '<tr>
                <td class="col-date">' . htmlspecialchars($formatted_date) . '</td>
                <td class="col-amount">' . htmlspecialchars($formatted_amount) . '</td>
                <td class="col-payment">' . htmlspecialchars($row['payment_method']) . '</td>
                <td class="col-status">' . htmlspecialchars($row['payment_status']) . '</td>
            </tr>';
        }
        $detailed_table_html .= '</tbody></table>';
    }
    
    return get_base_pdf_html($report_title, $start_date, $end_date, $kpi_html, $detailed_table_html, $username, $date_generated);
}

// --- 2. INVENTORY (TYRES) REPORT RENDERER ---
function render_pdf_html_tyres($report_title, $start_date, $end_date, $report_data, $summary) {
    global $pdo;
    $username = 'Manager';
    $date_generated = date('Y-m-d H:i:s');
    
    // KPI Data
    $total_units_sold = number_format($summary['total_units_sold']);
    $total_tyre_revenue_f = '₱' . number_format($summary['total_tyre_revenue'], 2);

    // Get Current Stock (separate query required as it's not time-bound)
    $current_stock = 0;
    try {
        $stmt_stock = $pdo->query("SELECT SUM(stock) FROM tyres");
        $current_stock = $stmt_stock->fetchColumn() ?? 0;
    } catch (PDOException $e) {
        // Log error, but proceed with 0
        error_log("Tyre stock query failed: " . $e->getMessage());
    }

    // KPI Summary HTML
    $kpi_html = '<div class="kpi-container" style="justify-content: space-around;">
                <div class="kpi-box" style="width: 30%; border-left: 1px solid #ddd; background-color: #e6f7ff;">
                    <div class="kpi-label">Total Sales Revenue (Tyres)</div>
                    <div class="kpi-value" style="color: #007bff;">' . $total_tyre_revenue_f . '</div>
                </div>
                <div class="kpi-box" style="width: 30%; background-color: #f0fff0;">
                    <div class="kpi-label">Total Units Sold (Period)</div>
                    <div class="kpi-value" style="color: #28a745;">' . $total_units_sold . '</div>
                </div>
                <div class="kpi-box" style="width: 30%; background-color: #f7f7f7;">
                    <div class="kpi-label">Current Total Tyre Stock</div>
                    <div class="kpi-value" style="color: #555;">' . number_format($current_stock) . '</div>
                </div>
            </div>';

    // Detailed Table HTML
    if (empty($report_data)) {
        $detailed_table_html = '<p>No tyre sales data found for this period to display in the detailed table.</p>';
    } else {
        $detailed_table_html = '<table>
            <thead>
                <tr>
                    <th style="width: 25%; text-align: left;">Date & Time</th>
                    <th style="width: 20%; text-align: left;">Brand</th>
                    <th style="width: 30%; text-align: left;">Tyre Title</th>
                    <th style="width: 10%; text-align: right;">Qty</th>
                    <th style="width: 15%; text-align: right;">Amount</th>
                </tr>
            </thead>
            <tbody>';

        foreach ($report_data as $row) {
            $formatted_amount = '₱' . number_format((float)$row['amount'], 2);
            $formatted_date = date('F d, Y H:i', strtotime($row['created_at'])); 
            
            $detailed_table_html .= '<tr>
                <td style="width: 25%; text-align: left;">' . htmlspecialchars($formatted_date) . '</td>
                <td style="width: 20%; text-align: left;">' . htmlspecialchars($row['brand']) . '</td>
                <td style="width: 30%; text-align: left;">' . htmlspecialchars($row['title']) . '</td>
                <td style="width: 10%; text-align: right;">' . htmlspecialchars($row['quantity']) . '</td>
                <td style="width: 15%; text-align: right; font-weight: bold;">' . htmlspecialchars($formatted_amount) . '</td>
            </tr>';
        }
        $detailed_table_html .= '</tbody></table>';
    }
    
    return get_base_pdf_html($report_title, $start_date, $end_date, $kpi_html, $detailed_table_html, $username, $date_generated);
}

// --- 3. INVENTORY (SERVICES) REPORT RENDERER ---
function render_pdf_html_services($report_title, $start_date, $end_date, $report_data, $summary) {
    $username = 'Manager';
    $date_generated = date('Y-m-d H:i:s');
    
    // KPI Data
    $total_services_count = number_format($summary['total_services_count']);
    $total_service_revenue_f = '₱' . number_format($summary['total_service_revenue'], 2);
    $most_popular_service = htmlspecialchars($summary['most_popular_service'] ?? 'N/A');
    
    // KPI Summary HTML
    $kpi_html = '<div class="kpi-container" style="justify-content: space-around;">
                <div class="kpi-box" style="width: 30%; border-left: 1px solid #ddd; background-color: #f0fff0;">
                    <div class="kpi-label">Total Service Revenue</div>
                    <div class="kpi-value" style="color: #28a745;">' . $total_service_revenue_f . '</div>
                </div>
                <div class="kpi-box" style="width: 30%; background-color: #e6f7ff;">
                    <div class="kpi-label">Total Services Performed</div>
                    <div class="kpi-value" style="color: #007bff;">' . $total_services_count . '</div>
                </div>
                <div class="kpi-box" style="width: 30%; background-color: #f7f7f7;">
                    <div class="kpi-label">Most Popular Service (Period)</div>
                    <div class="kpi-value" style="font-size: 11pt; color: #555; padding-top: 5px;">' . $most_popular_service . '</div>
                </div>
            </div>';

    // Detailed Table HTML
    if (empty($report_data)) {
        $detailed_table_html = '<p>No service transaction data found for this period to display in the detailed table.</p>';
    } else {
        $detailed_table_html = '<table>
            <thead>
                <tr>
                    <th style="width: 30%; text-align: left;">Date & Time</th>
                    <th style="width: 40%; text-align: left;">Service Title</th>
                    <th style="width: 10%; text-align: right;">Qty</th>
                    <th style="width: 20%; text-align: right;">Amount</th>
                </tr>
            </thead>
            <tbody>';

        foreach ($report_data as $row) {
            $formatted_amount = '₱' . number_format((float)$row['amount'], 2);
            $formatted_date = date('F d, Y H:i', strtotime($row['created_at'])); 
            
            $detailed_table_html .= '<tr>
                <td style="width: 30%; text-align: left;">' . htmlspecialchars($formatted_date) . '</td>
                <td style="width: 40%; text-align: left;">' . htmlspecialchars($row['service']) . '</td>
                <td style="width: 10%; text-align: right;">' . htmlspecialchars($row['quantity']) . '</td>
                <td style="width: 20%; text-align: right; font-weight: bold;">' . htmlspecialchars($formatted_amount) . '</td>
            </tr>';
        }
        $detailed_table_html .= '</tbody></table>';
    }
    
    return get_base_pdf_html($report_title, $start_date, $end_date, $kpi_html, $detailed_table_html, $username, $date_generated);
}

// --- NEW/COPIED: Profile Fetching Function for Header Sync ---
function json_response($data) {
    echo json_encode(['status' => 'success', 'data' => $data]);
    exit;
}
function json_error($message, $code = 400) {
    http_response_code($code);
    echo json_encode(['status' => 'error', 'message' => $message]);
    exit;
}

// =========================================================
// ACTION HANDLER (AJAX and GET requests)
// =========================================================
if ($pdo && $action && $_SERVER['REQUEST_METHOD'] === 'GET') {
    header('Content-Type: application/json');
    
    // --- COPIED: GET_PROFILE ACTION from dashboard.php ---
    if ($action === 'get_profile') {
        $user_id = $_SESSION['user_id'] ?? null;
        if (!$user_id) {
            http_response_code(401);
            echo json_encode(['error' => 'User not authenticated.']);
            exit;
        }
        
        $stmt = $pdo->prepare("SELECT email, fullname, preferences FROM users WHERE id = ?");
        $stmt->execute([$user_id]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($user) {
            $user['preferences'] = json_decode($user['preferences'], true) ?? [];
            // Force dark mode preference for consistency
            $user['preferences']['isDarkMode'] = true; 
            json_response($user);
        } else {
            json_error('User not found.', 404);
        }
    }
    // --- END COPIED ACTION ---

    $report_type = $_GET['report_type'] ?? 'financial';
    $date_range = $_GET['date_range'] ?? '1month';
    $chart_view = $_GET['chart_view'] ?? 'trend'; 
    
    $dates = get_date_interval($date_range);
    $start_date = $dates['start_date'];
    $end_date = $dates['end_date'];

    try {
        // ... (existing get_charts, get_stats, get_table_data logic)
        // =========================================================
        // ACTION 1: GET_CHARTS (AJAX)
        // Fetches data for the main chart
        // =========================================================
        if ($action === 'get_charts') {
            $labels = [];
            $datasets = [];

            if ($report_type === 'financial') {
                $stmt = $pdo->prepare("
                    SELECT 
                        DATE_FORMAT(created_at, '%Y-%m-%d') as date, 
                        SUM(amount) as value 
                    FROM orders 
                    WHERE status = 'completed' 
                      AND created_at BETWEEN :start_date AND :end_date
                    GROUP BY date
                    ORDER BY date ASC
                ");
                $stmt->execute(['start_date' => $start_date, 'end_date' => $end_date]);
                $data = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                $datasets[] = [
                    'label' => 'Total Sales (₱)',
                    'data' => array_column($data, 'value'),
                    'backgroundColor' => 'rgba(0, 229, 255, 0.7)',
                    'borderColor' => '#00e5ff',
                ];
                $labels = array_column($data, 'date');

            } else if ($report_type === 'inventory_tyres') {
                
                if ($chart_view === 'performance') {
                    // --- PERFORMANCE VIEW (Bar Chart) ---
                    $stmt = $pdo->prepare("
                        SELECT 
                            t.title, 
                            SUM(o.quantity) as value
                        FROM orders o
                        JOIN tyres t ON o.item_id = t.id
                        WHERE o.status = 'completed' 
                          AND o.is_tyre = 1
                          AND o.created_at BETWEEN :start_date AND :end_date
                        GROUP BY o.item_id, t.title
                        ORDER BY value DESC
                        LIMIT 15
                    ");
                    $stmt->execute(['start_date' => $start_date, 'end_date' => $end_date]);
                    $data = $stmt->fetchAll(PDO::FETCH_ASSOC);
                    
                    $datasets[] = [
                        'label' => 'Tyres Sold',
                        'data' => array_column($data, 'value'),
                        'backgroundColor' => 'rgba(0, 229, 255, 0.7)', // Primary
                        'borderColor' => '#00e5ff',
                    ];
                    $labels = array_column($data, 'title'); // X-axis is item names

                } else {
                    // --- TREND VIEW (Line Chart) ---
                    $stmt = $pdo->prepare("
                        SELECT 
                            DATE_FORMAT(o.created_at, '%Y-%m-%d') as date,
                            t.title, 
                            SUM(o.quantity) as value
                        FROM orders o
                        JOIN tyres t ON o.item_id = t.id
                        WHERE o.status = 'completed' 
                          AND o.is_tyre = 1
                          AND o.created_at BETWEEN :start_date AND :end_date
                        GROUP BY date, o.item_id, t.title
                        ORDER BY date ASC
                    ");
                    $stmt->execute(['start_date' => $start_date, 'end_date' => $end_date]);
                    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
                    
                    // --- Process data for multi-line chart ---
                    $all_dates_set = [];
                    $data_pivot = []; // [item_title][date] => value
                    $item_names = [];
                    
                    foreach ($results as $row) {
                        $all_dates_set[$row['date']] = true;
                        $item_names[$row['title']] = true;
                        $data_pivot[$row['title']][$row['date']] = $row['value'];
                    }
                    
                    $labels = array_keys($all_dates_set);
                    sort($labels);
                    
                    $color_palette = [
                        ['bg' => 'rgba(0, 229, 255, 0.7)', 'border' => '#00e5ff'], // Primary
                        ['bg' => 'rgba(245, 158, 11, 0.7)', 'border' => '#f59e0b'], // Warning
                        ['bg' => 'rgba(239, 68, 68, 0.7)', 'border' => '#ef4444'], // Danger
                        ['bg' => 'rgba(168, 85, 247, 0.7)', 'border' => '#a855f7'], // Purple
                        ['bg' => 'rgba(236, 72, 153, 0.7)', 'border' => '#ec4899'], // Pink
                        ['bg' => 'rgba(52, 211, 153, 0.7)', 'border' => '#34d399'], // Emerald
                        ['bg' => 'rgba(132, 204, 22, 0.7)', 'border' => '#84cc16'], // Lime
                        ['bg' => 'rgba(99, 102, 241, 0.7)', 'border' => '#6366f1'], // Indigo
                    ];
                    $color_index = 0;
                    
                    foreach (array_keys($item_names) as $title) {
                        $color = $color_palette[$color_index % count($color_palette)];
                        $dataset = ['label' => $title, 'data' => [], 'backgroundColor' => $color['bg'], 'borderColor' => $color['border']];
                        foreach ($labels as $date) {
                            $dataset['data'][] = $data_pivot[$title][$date] ?? 0;
                        }
                        $datasets[] = $dataset;
                        $color_index++;
                    }
                    // --- End of multi-line processing ---
                }

            } else if ($report_type === 'inventory_services') {
                
                 if ($chart_view === 'performance') {
                    // --- PERFORMANCE VIEW (Bar Chart) ---
                    $stmt = $pdo->prepare("
                        SELECT 
                            o.service as title, 
                            COUNT(o.id) as value
                        FROM orders o
                        WHERE o.status = 'completed' 
                          AND o.is_tyre = 0
                          AND o.service IS NOT NULL
                          AND o.created_at BETWEEN :start_date AND :end_date
                        GROUP BY o.service
                        ORDER BY value DESC
                        LIMIT 15
                    ");
                    $stmt->execute(['start_date' => $start_date, 'end_date' => $end_date]);
                    $data = $stmt->fetchAll(PDO::FETCH_ASSOC);
                    
                    $datasets[] = [
                        'label' => 'Services Done',
                        'data' => array_column($data, 'value'),
                        'backgroundColor' => 'rgba(16, 185, 129, 0.7)', // Success
                        'borderColor' => '#10b981',
                    ];
                    $labels = array_column($data, 'title'); // X-axis is item names

                 } else {
                    // --- TREND VIEW (Line Chart) ---
                    $stmt = $pdo->prepare("
                        SELECT 
                            DATE_FORMAT(o.created_at, '%Y-%m-%d') as date,
                            o.service as title, 
                            COUNT(o.id) as value
                        FROM orders o
                        WHERE o.status = 'completed' 
                          AND o.is_tyre = 0
                          AND o.service IS NOT NULL
                          AND o.created_at BETWEEN :start_date AND :end_date
                        GROUP BY date, o.service
                        ORDER BY date ASC
                    ");
                    $stmt->execute(['start_date' => $start_date, 'end_date' => $end_date]);
                    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
                    
                    // --- Process data for multi-line chart ---
                    $all_dates_set = [];
                    $data_pivot = []; // [item_title][date] => value
                    $item_names = [];
                    
                    foreach ($results as $row) {
                        $all_dates_set[$row['date']] = true;
                        $item_names[$row['title']] = true;
                        $data_pivot[$row['title']][$row['date']] = $row['value'];
                    }
                    
                    $labels = array_keys($all_dates_set);
                    sort($labels);
                    
                    $color_palette = [
                        ['bg' => 'rgba(16, 185, 129, 0.7)', 'border' => '#10b981'], // Success
                        ['bg' => 'rgba(0, 229, 255, 0.7)', 'border' => '#00e5ff'], // Primary
                        ['bg' => 'rgba(245, 158, 11, 0.7)', 'border' => '#f59e0b'], // Warning
                        ['bg' => 'rgba(239, 68, 68, 0.7)', 'border' => '#ef4444'], // Danger
                        ['bg' => 'rgba(168, 85, 247, 0.7)', 'border' => '#a855f7'], // Purple
                        ['bg' => 'rgba(236, 72, 153, 0.7)', 'border' => '#ec4899'], // Pink
                        ['bg' => 'rgba(52, 211, 153, 0.7)', 'border' => '#34d399'], // Emerald
                        ['bg' => 'rgba(132, 204, 22, 0.7)', 'border' => '#84cc16'], // Lime
                        ['bg' => 'rgba(99, 102, 241, 0.7)', 'border' => '#6366f1'], // Indigo
                    ];
                    $color_index = 0;
                    
                    foreach (array_keys($item_names) as $title) {
                        $color = $color_palette[$color_index % count($color_palette)];
                        $dataset = ['label' => $title, 'data' => [], 'backgroundColor' => $color['bg'], 'borderColor' => $color['border']];
                        foreach ($labels as $date) {
                            $dataset['data'][] = $data_pivot[$title][$date] ?? 0;
                        }
                        $datasets[] = $dataset;
                        $color_index++;
                    }
                    // --- End of multi-line processing ---
                }
            }

            echo json_encode([
                'status' => 'success', 
                'chart_type' => $report_type,
                'chart_view' => $chart_view, // Pass view back to JS
                'labels' => $labels,
                'datasets' => $datasets,
            ]);
            exit;
        }

        // =========================================================
        // ACTION 4: GET_STATS (AJAX) - (Was Action 4)
        // Fetches data for stat cards dynamically
        // =========================================================
        if ($action === 'get_stats') {
            $response_data = [
                'status' => 'success',
                'report_type' => $report_type,
                'stat_1_label' => 'N/A',
                'stat_1_value' => 0,
                'stat_2_label' => 'N/A',
                'stat_2_value' => 0, // Reset to 0 default
            ];

            if ($report_type === 'financial') {
                // Get Total Orders
                $stmt_orders = $pdo->prepare("
                    SELECT COUNT(id) 
                    FROM orders 
                    WHERE status = 'completed' 
                      AND created_at BETWEEN :start_date AND :end_date
                ");
                $stmt_orders->execute(['start_date' => $start_date, 'end_date' => $end_date]);
                $response_data['stat_1_value'] = $stmt_orders->fetchColumn() ?? 0;
                $response_data['stat_1_label'] = 'Total Orders Completed';
                
                // Get Total Sales
                $stmt_sales = $pdo->prepare("
                    SELECT SUM(amount) 
                    FROM orders 
                    WHERE status = 'completed' 
                      AND created_at BETWEEN :start_date AND :end_date
                ");
                $stmt_sales->execute(['start_date' => $start_date, 'end_date' => $end_date]);
                $response_data['stat_2_value'] = $stmt_sales->fetchColumn() ?? 0.00;
                $response_data['stat_2_label'] = 'Total Sales';

            } else if ($report_type === 'inventory_tyres') { 
                // --- Kept as original for 'inventory_tyres' ---
                
                // Get Total Stock on Hand (from 'tyres' table)
                $stmt_stock = $pdo->query("SELECT SUM(stock) FROM tyres");
                $response_data['stat_1_value'] = $stmt_stock->fetchColumn() ?? 0;
                $response_data['stat_1_label'] = 'Total Tyre Stock (Current)';
                
                // Get Tyres Sold (Period)
                $stmt_tyres_sold = $pdo->prepare("
                    SELECT SUM(quantity) 
                    FROM orders 
                    WHERE status = 'completed' 
                      AND is_tyre = 1
                      AND created_at BETWEEN :start_date AND :end_date
                ");
                $stmt_tyres_sold->execute(['start_date' => $start_date, 'end_date' => $end_date]);
                $response_data['stat_2_value'] = $stmt_tyres_sold->fetchColumn() ?? 0;
                $response_data['stat_2_label'] = "Tyres Sold (Period)";

            } else { // inventory_services
                // --- MODIFIED for 'inventory_services' as requested ---
                
                // Get Total Service Done (Period)
                $stmt_services_done = $pdo->prepare("
                    SELECT COUNT(id) 
                    FROM orders 
                    WHERE status = 'completed' 
                      AND is_tyre = 0
                      AND created_at BETWEEN :start_date AND :end_date
                ");
                $stmt_services_done->execute(['start_date' => $start_date, 'end_date' => $end_date]);
                $response_data['stat_1_value'] = $stmt_services_done->fetchColumn() ?? 0;
                $response_data['stat_1_label'] = "Total Service Done";
                
                // Get Service Trend (Most popular service title)
                // --- FIX: Read from o.service, remove JOIN. Order by COUNT. ---
                $stmt_service_trend = $pdo->prepare("
                    SELECT o.service as title
                    FROM orders o
                    WHERE o.status = 'completed' 
                      AND o.is_tyre = 0
                      AND o.service IS NOT NULL
                      AND o.created_at BETWEEN :start_date AND :end_date
                    GROUP BY o.service
                    ORDER BY COUNT(o.id) DESC
                    LIMIT 1
                ");
                $stmt_service_trend->execute(['start_date' => $start_date, 'end_date' => $end_date]);
                // Value is now a string (name), or 'N/A'
                $service_trend_value = $stmt_service_trend->fetchColumn(); // Get the value
                // Check if fetchColumn returned false (no rows) or an empty string, and set to 'N/A'
                $response_data['stat_2_value'] = ($service_trend_value) ? $service_trend_value : 'N/A';
                $response_data['stat_2_label'] = "Service Trend";
            }
            
            echo json_encode($response_data);
            exit;
        }

        // =========================================================
        // ACTION 5: GET_TABLE_DATA (AJAX) - NEW
        // Fetches HTML for the dynamic table
        // =========================================================
        if ($action === 'get_table_data') {
            header('Content-Type: text/html'); // This action returns HTML
            ob_start();
            
            if ($report_type === 'financial') {
                $stmt = $pdo->prepare("
                    SELECT created_at, id, user_id, amount, payment_method, payment_status 
                    FROM orders 
                    WHERE status = 'completed' 
                      AND created_at BETWEEN :start_date AND :end_date
                    ORDER BY created_at DESC
                    LIMIT 100
                ");
                $stmt->execute(['start_date' => $start_date, 'end_date' => $end_date]);
                $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                if (empty($results)) {
                    echo '<p class="p-6 text-secondary">No sales data found for this period.</p>';
                } else {
                    echo '<div class="overflow-x-auto"><table class="w-full min-w-[600px]">';
                    echo '<thead><tr>';
                    echo '<th class="table-header text-left">Date</th>';
                    echo '<th class="table-header text-left">Order ID</th>';
                    echo '<th class="table-header text-left">User ID</th>';
                    echo '<th class="table-header text-right">Amount</th>';
                    echo '<th class="table-header text-left">Payment Method</th>';
                    echo '<th class="table-header text-left">Payment Status</th>';
                    echo '</tr></thead><tbody>';
                    foreach ($results as $row) {
                        echo '<tr class="border-b border-border-color/50 hover:bg-bg-light">';
                        echo '<td class="p-4 text-sm">' . htmlspecialchars(date('M d, Y H:i', strtotime($row['created_at']))) . '</td>';
                        echo '<td class="p-4 text-sm">' . htmlspecialchars($row['id']) . '</td>';
                        echo '<td class="p-4 text-sm">' . htmlspecialchars($row['user_id']) . '</td>';
                        echo '<td class="p-4 text-sm text-right">₱' . number_format($row['amount'], 2) . '</td>';
                        echo '<td class="p-4 text-sm capitalize">' . htmlspecialchars($row['payment_method']) . '</td>';
                        echo '<td class="p-4 text-sm capitalize">' . htmlspecialchars($row['payment_status']) . '</td>';
                        echo '</tr>';
                    }
                    echo '</tbody></table></div>';
                }

            } else if ($report_type === 'inventory_services') {
                // --- FIX: Read from o.service, remove JOIN ---
                $stmt = $pdo->prepare("
                    SELECT o.created_at, o.service as title, o.quantity, o.amount 
                    FROM orders o
                    WHERE o.is_tyre = 0 
                      AND o.status = 'completed' 
                      AND o.service IS NOT NULL
                      AND o.created_at BETWEEN :start_date AND :end_date
                    ORDER BY o.created_at DESC
                    LIMIT 100
                ");
                $stmt->execute(['start_date' => $start_date, 'end_date' => $end_date]);
                $results = $stmt->fetchAll(PDO::FETCH_ASSOC);

                if (empty($results)) {
                    echo '<p class="p-6 text-secondary">No service data found for this period.</p>';
                } else {
                    echo '<div class="overflow-x-auto"><table class="w-full min-w-[600px]">';
                    echo '<thead><tr>';
                    echo '<th class="table-header text-left">Date</th>';
                    echo '<th class="table-header text-left">Service Title</th>';
                    echo '<th class="table-header text-right">Quantity</th>';
                    echo '<th class="table-header text-right">Amount</th>';
                    echo '</tr></thead><tbody>';
                    foreach ($results as $row) {
                        echo '<tr class="border-b border-border-color/50 hover:bg-bg-light">';
                        echo '<td class="p-4 text-sm">' . htmlspecialchars(date('M d, Y H:i', strtotime($row['created_at']))) . '</td>';
                        echo '<td class="p-4 text-sm">' . htmlspecialchars($row['title']) . '</td>';
                        echo '<td class="p-4 text-sm text-right">' . htmlspecialchars($row['quantity']) . '</td>';
                        echo '<td class="p-4 text-sm text-right">₱' . number_format($row['amount'], 2) . '</td>';
                        echo '</tr>';
                    }
                    echo '</tbody></table></div>';
                }
            } else if ($report_type === 'inventory_tyres') {
                $stmt = $pdo->prepare("
                    SELECT o.created_at, t.brand, t.title, o.quantity, o.amount 
                    FROM orders o
                    JOIN tyres t ON o.item_id = t.id
                    WHERE o.is_tyre = 1
                      AND o.status = 'completed' 
                      AND o.created_at BETWEEN :start_date AND :end_date
                    ORDER BY o.created_at DESC
                    LIMIT 100
                ");
                $stmt->execute(['start_date' => $start_date, 'end_date' => $end_date]);
                $results = $stmt->fetchAll(PDO::FETCH_ASSOC);

                if (empty($results)) {
                    echo '<p class="p-6 text-secondary">No tyre sales data found for this period.</p>';
                } else {
                    echo '<div class="overflow-x-auto"><table class="w-full min-w-[600px]">';
                    echo '<thead><tr>';
                    echo '<th class="table-header text-left">Date</th>';
                    echo '<th class="table-header text-left">Brand</th>';
                    echo '<th class="table-header text-left">Tyre Title</th>';
                    echo '<th class="table-header text-right">Quantity</th>';
                    echo '<th class="table-header text-right">Amount</th>';
                    echo '</tr></thead><tbody>';
                    foreach ($results as $row) {
                        echo '<tr class="border-b border-border-color/50 hover:bg-bg-light">';
                        echo '<td class="p-4 text-sm">' . htmlspecialchars(date('M d, Y H:i', strtotime($row['created_at']))) . '</td>';
                        echo '<td class="p-4 text-sm">' . htmlspecialchars($row['brand']) . '</td>';
                        echo '<td class="p-4 text-sm">' . htmlspecialchars($row['title']) . '</td>';
                        echo '<td class="p-4 text-sm text-right">' . htmlspecialchars($row['quantity']) . '</td>';
                        echo '<td class="p-4 text-sm text-right">₱' . number_format($row['amount'], 2) . '</td>';
                        echo '</tr>';
                    }
                    echo '</tbody></table></div>';
                }
            }
            
            echo ob_get_clean();
            exit;
        }

    } catch (PDOException $e) {
        // Handle AJAX errors
        send_json_error('Query failed: ' . $e->getMessage());
    }
}


// =========================================================
// ACTION 2: GENERATE_REPORT (POST Form Download)
// Generates a downloadable CSV or PDF file
// =========================================================
if ($action === 'generate_report' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    
    if (!$pdo) {
        die("Database connection failed.");
    }

    $report_type = $_POST['report_type'] ?? 'financial';
    $date_range = $_POST['date_range'] ?? '1month';
    $output_format = $_POST['output_format'] ?? 'csv';
    
    $dates = get_date_interval($date_range);
    $start_date = $dates['start_date'];
    $end_date = $dates['end_date'];

    $report_data = [];
    $report_title = ucwords(str_replace('_', ' ', $report_type)) . ' Report';
    $summary = [];

    try {
        if ($report_type === 'financial') {
            // --- Financial Data Collection ---
            $stmt = $pdo->prepare("
                SELECT id, created_at, user_id, amount, payment_method, payment_status 
                FROM orders 
                WHERE status = 'completed' 
                  AND created_at BETWEEN :start_date AND :end_date
                ORDER BY created_at DESC
            ");
            $stmt->execute(['start_date' => $start_date, 'end_date' => $end_date]);
            $report_data = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Calculate financial summaries
            $summary = ['total_paid' => 0.00, 'total_partial_paid' => 0.00, 'grand_total' => 0.00];
            foreach ($report_data as $row) {
                $amount = (float)$row['amount'];
                $summary['grand_total'] += $amount;
                $status = strtolower($row['payment_status']); 
                
                if ($status === 'paid' || $status === 'completed') {
                    $summary['total_paid'] += $amount;
                } else if ($status === 'partial' || $status === 'partially paid') {
                    $summary['total_partial_paid'] += $amount;
                }
            }
            
        } else if ($report_type === 'inventory_tyres') {
            // --- Tyre Data Collection ---
            $stmt = $pdo->prepare("
                SELECT 
                    o.id, o.created_at, t.brand, t.title, o.quantity, o.amount 
                FROM orders o
                JOIN tyres t ON o.item_id = t.id
                WHERE o.status = 'completed' AND o.is_tyre = 1 AND o.created_at BETWEEN :start_date AND :end_date
                ORDER BY o.created_at DESC
            ");
            $stmt->execute(['start_date' => $start_date, 'end_date' => $end_date]);
            $report_data = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Calculate Tyre Summaries (KPIs)
            $total_tyre_revenue = array_sum(array_column($report_data, 'amount'));
            $total_units_sold = array_sum(array_column($report_data, 'quantity'));
            $summary = ['total_tyre_revenue' => $total_tyre_revenue, 'total_units_sold' => $total_units_sold];
            
        } else if ($report_type === 'inventory_services') {
            // --- Service Data Collection ---
            $stmt = $pdo->prepare("
                SELECT 
                    o.id, o.created_at, o.service, o.quantity, o.amount 
                FROM orders o
                WHERE o.status = 'completed' AND o.is_tyre = 0 AND o.created_at BETWEEN :start_date AND :end_date
                ORDER BY o.created_at DESC
            ");
            $stmt->execute(['start_date' => $start_date, 'end_date' => $end_date]);
            $report_data = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Calculate Service Summaries (KPIs)
            $total_service_revenue = array_sum(array_column($report_data, 'amount'));
            $total_services_count = count($report_data); 
            
            // Find most popular service
            $stmt_popular = $pdo->prepare("
                SELECT o.service as title
                FROM orders o
                WHERE o.status = 'completed' AND o.is_tyre = 0 AND o.service IS NOT NULL
                  AND o.created_at BETWEEN :start_date AND :end_date
                GROUP BY o.service
                ORDER BY COUNT(o.id) DESC
                LIMIT 1
            ");
            $stmt_popular->execute(['start_date' => $start_date, 'end_date' => $end_date]);
            $most_popular_service = $stmt_popular->fetchColumn() ?? 'N/A';

            $summary = [
                'total_service_revenue' => $total_service_revenue, 
                'total_services_count' => $total_services_count, 
                'most_popular_service' => $most_popular_service
            ];
        }

    } catch (PDOException $e) {
        // Fallback error message if SQL fails
        if ($output_format === 'csv') {
            header('Content-Type: text/csv');
            header('Content-Disposition: attachment; filename="Error_Report.csv"');
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Error generating report:', $e->getMessage()]);
            fclose($output);
        } else {
            header('Content-Type: text/plain');
            die("Error generating report: " . $e->getMessage());
        }
        exit;
    }
    
    // --- Output Generation (Conditional) ---

    if ($output_format === 'csv') {
        
        // 1. Filename format
        $safe_report_type = preg_replace('/[^a-zA-Z]/', '_', $report_type);
        $start_date_only = date('Ymd', strtotime($start_date));
        $end_date_only = date('Ymd', strtotime($end_date));
        $filename = "{$safe_report_type}_Report_{$start_date_only}_to_{$end_date_only}.csv";
        
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: must-revalidate');
        header('Pragma: public');
        
        $output = fopen('php://output', 'w');

        // 2. Report Header Section & Headers
        fputcsv($output, [strtoupper($report_title) . " – " . date('Y-m-d', strtotime($start_date)) . " to " . date('Y-m-d', strtotime($end_date))]);
        fputcsv($output, ["Date Generated: " . date('Y-m-d H:i:s')]);
        fputcsv($output, ['']); // Blank line
        
        // Define CSV Headers based on report type
        $csv_headers = [];
        if ($report_type === 'financial') {
            // --- Financial Headers ---
            $csv_headers = ['DATE', 'AMOUNT', 'PAYMENT METHOD', 'PAYMENT STATUS'];
        } else if ($report_type === 'inventory_tyres') {
            // --- Tyre Headers ---
            $csv_headers = ['DATE', 'BRAND', 'TYRE TITLE', 'QUANTITY', 'AMOUNT'];
        } else if ($report_type === 'inventory_services') {
            // --- Service Headers ---
            $csv_headers = ['DATE', 'SERVICE TITLE', 'QUANTITY', 'AMOUNT'];
        }
        fputcsv($output, $csv_headers);
        fputcsv($output, ['']); // Blank line after headers
        
        // 2.5. Insert KPI Summary (Financial only, as requested)
        if ($report_type === 'financial' && !empty($summary)) {
            fputcsv($output, ["--- FINANCIAL SUMMARY ---"]);
            fputcsv($output, ["GRAND TOTAL:", number_format($summary['grand_total'], 2, '.', '')]);
            fputcsv($output, ["TOTAL COLLECTED (PAID):", number_format($summary['total_paid'], 2, '.', '')]);
            fputcsv($output, ["TOTAL OUTSTANDING (PARTIAL/PENDING):", number_format($summary['total_partial_paid'], 2, '.', '')]);
            fputcsv($output, ['']); // Blank line after summary
            fputcsv($output, ["--- DETAILED TRANSACTION DATA ---"]);
            fputcsv($output, ['']); // Blank line before data
        }
        
        // 2.5. Insert KPI Summary (Tyres)
        if ($report_type === 'inventory_tyres' && !empty($summary)) {
            fputcsv($output, ["--- INVENTORY (TYRES) SUMMARY ---"]);
            fputcsv($output, ["TOTAL REVENUE (TYRES):", number_format($summary['total_tyre_revenue'], 2, '.', '')]);
            fputcsv($output, ["TOTAL UNITS SOLD:", number_format($summary['total_units_sold'])]);
            fputcsv($output, ['']); // Blank line after summary
            fputcsv($output, ["--- DETAILED TRANSACTION DATA ---"]);
            fputcsv($output, ['']); // Blank line before data
        }

        // 2.5. Insert KPI Summary (Services)
        if ($report_type === 'inventory_services' && !empty($summary)) {
            fputcsv($output, ["--- INVENTORY (SERVICES) SUMMARY ---"]);
            fputcsv($output, ["TOTAL REVENUE (SERVICES):", number_format($summary['total_service_revenue'], 2, '.', '')]);
            fputcsv($output, ["TOTAL SERVICES PERFORMED:", number_format($summary['total_services_count'])]);
            fputcsv($output, ["MOST POPULAR SERVICE:", $summary['most_popular_service']]);
            fputcsv($output, ['']); // Blank line after summary
            fputcsv($output, ["--- DETAILED TRANSACTION DATA ---"]);
            fputcsv($output, ['']); // Blank line before data
        }

        // 3. Data Rows
        foreach ($report_data as $row) {
             $csv_row = [];
             if ($report_type === 'financial') {
                $csv_row = [
                    date('Y-m-d H:i:s', strtotime($row['created_at'])),
                    number_format((float)$row['amount'], 2, '.', ''),
                    $row['payment_method'],
                    $row['payment_status'],
                ];
            } else if ($report_type === 'inventory_tyres') {
                $csv_row = [
                    date('Y-m-d H:i:s', strtotime($row['created_at'])),
                    $row['brand'],
                    $row['title'],
                    $row['quantity'],
                    number_format((float)$row['amount'], 2, '.', ''),
                ];
            } else if ($report_type === 'inventory_services') {
                $csv_row = [
                    date('Y-m-d H:i:s', strtotime($row['created_at'])),
                    $row['service'],
                    $row['quantity'],
                    number_format((float)$row['amount'], 2, '.', ''),
                ];
            }
            fputcsv($output, $csv_row);
        }
        
        fclose($output);
        exit;

    } else if ($output_format === 'pdf') {
        
        // 2. Send professional HTML for client-side printing
        header('Content-Type: text/html');
        
        if ($report_type === 'financial') {
            echo render_pdf_html_financial($report_title, $start_date, $end_date, $report_data, $summary);
        } else if ($report_type === 'inventory_tyres') {
             echo render_pdf_html_tyres($report_title, $start_date, $end_date, $report_data, $summary);
        } else if ($report_type === 'inventory_services') {
             echo render_pdf_html_services($report_title, $start_date, $end_date, $report_data, $summary);
        }
        exit;
    }
}

// --- PHP Variable Injection for Absolute Path (Copied from dashboard.php) ---
$notification_endpoint = './notification.php?action=get_notifications';
if (isset($_SERVER['REQUEST_URI'])) {
    $uri_parts = explode('/', trim($_SERVER['REQUEST_URI'], '/'));
    if (end($uri_parts) === 'reports.php') {
        array_pop($uri_parts);
    }
    $base_dir = implode('/', $uri_parts);
    // Assuming notification.php is sibling to reports.php
    $notification_endpoint = '/' . trim($base_dir, '/') . '/notification.php?action=get_notifications';
}


// =========================================================
// ACTION 3: INITIAL PAGE LOAD DATA (for stat cards)
// =========================================================
$initial_report_type = 'financial';
$initial_range = '1month'; // Default range
$dates = get_date_interval($initial_range);

// Default stats (Financial)
$stat_1_label = 'Total Orders Completed';
$stat_2_label = 'Total Sales';
$stat_1_value = 0;
$stat_2_value = 0.00;
$chart_title = 'Financial Performance Overview';

try {
    $stmt_orders = $pdo->prepare("
        SELECT COUNT(id) 
        FROM orders 
        WHERE status = 'completed' 
          AND created_at BETWEEN :start_date AND :end_date
    ");
    $stmt_orders->execute(['start_date' => $dates['start_date'], 'end_date' => $dates['end_date']]);
    $stat_1_value = $stmt_orders->fetchColumn() ?? 0;

    $stmt_sales = $pdo->prepare("
        SELECT SUM(amount) 
        FROM orders 
        WHERE status = 'completed' 
          AND created_at BETWEEN :start_date AND :end_date
    ");
    $stmt_sales->execute(['start_date' => $dates['start_date'], 'end_date' => $dates['end_date']]);
    $stat_2_value = $stmt_sales->fetchColumn() ?? 0.00;

} catch (PDOException $e) {
    error_log("Reports.php stat card error: " . $e->getMessage());
    $stat_1_label = "Error";
    $stat_2_label = "Error";
}
// =========================================================
?>
<!DOCTYPE html>
<html lang="en" class="dark">
<head>
<meta charset="utf-8"/>
<meta content="width=device-width, initial-scale=1.0" name="viewport"/>
<title>Manager Reports Dashboard</title>
<!-- Global CSS is still external, as per original file structure -->
<link href="../../assets/css/global.css" rel="stylesheet"/> 
<link href="https://fonts.googleapis.com/css2?family=Orbitron:wght@400;500;700&display=swap" rel="stylesheet"/>
<link href="https://fonts.googleapis.com/icon?family=Material+Icons" rel="stylesheet"/>
<script src="https://cdn.tailwindcss.com?plugins=forms,typography"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<!-- Include Chart.js date adapter for time series -->
<script src="https://cdn.jsdelivr.net/npm/chartjs-adapter-date-fns@3.0.0/dist/chartjs-adapter-date-fns.bundle.min.js"></script>
<script>
    // --- JAVASCRIPT PATH VARIABLE INJECTION (Copied from dashboard.php) ---
    const NOTIFICATION_ENDPOINT_URL = '<?php echo $notification_endpoint; ?>';
    
    // Minimal Tailwind config from dashboard.php for consistency
    tailwind.config = {
        darkMode: "class",
        theme: {
            extend: {
                colors: {
                    'primary': '#00e5ff',
                    'success': '#10b981',
                    'danger': '#ef4444',
                    'warning': '#f59e0b',
                    'info': '#3b82f6', // Added from dashboard.php
                },
                fontFamily: {
                    display: ['Orbitron', 'sans-serif'],
                    body: ['Roboto', 'sans-serif'],
                },
                boxShadow: {
                    'glow-primary': '0 0 10px 2px rgba(0, 229, 255, 0.5)',
                    'glow-primary-hover': '0 0 15px 5px rgba(0, 229, 255, 0.7)',
                    'glow-danger': '0 0 10px 2px rgba(239, 68, 68, 0.5)', // Added from dashboard.php
                },
                borderColor: theme => ({
                    ...theme('colors'),
                    'border-color': 'rgba(0, 229, 255, 0.3)',
                }),
                backgroundColor: theme => ({
                    ...theme('colors'),
                    'bg-main': '#0a192f',
                    'bg-card': '#1a2a44',
                    'bg-light': '#2a3a54',
                }),
                textColor: theme => ({
                    ...theme('colors'),
                    'text-main': '#c9d1d9',
                    'primary': '#00e5ff',
                    'secondary': '#8899a8',
                })
            },
        },
        plugins: [
            function({ addComponents, theme }) {
                addComponents({
                    '.card': {
                        backgroundColor: theme('backgroundColor.bg-card'),
                        borderRadius: theme('borderRadius.xl'),
                        boxShadow: '0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -2px rgba(0, 0, 0, 0.1), 0 0 15px rgba(0, 229, 255, 0.1)',
                        border: `1px solid ${theme('borderColor.border-color')}`,
                        transition: 'all 0.3s ease-in-out',
                        '&:hover': {
                            boxShadow: theme('boxShadow.glow-primary-hover'),
                        },
                    },
                    '.sidebar-link': {
                        color: theme('textColor.text-main'),
                        '&:hover': {
                            color: theme('textColor.primary'),
                            backgroundColor: theme('backgroundColor.bg-light'),
                            borderRadius: theme('borderRadius.lg'),
                        },
                        '&.active': {
                            color: theme('textColor.primary'),
                            backgroundColor: theme('backgroundColor.bg-light'),
                            boxShadow: theme('boxShadow.glow-primary'),
                            fontWeight: theme('fontWeight.bold'),
                            borderRadius: theme('borderRadius.lg'),
                        },
                    },
                    '.primary-button': {
                        backgroundColor: theme('colors.primary'),
                        color: theme('colors.gray.900'),
                        fontWeight: theme('fontWeight.bold'),
                        padding: '0.75rem 1.5rem',
                        borderRadius: theme('borderRadius.full'),
                        transition: 'all 0.3s ease-in-out',
                        boxShadow: theme('boxShadow.glow-primary'),
                        '&:hover': {
                            boxShadow: theme('boxShadow.glow-primary-hover'),
                            backgroundColor: theme('colors.primary'),
                            transform: 'translateY(-2px)',
                        },
                        '&:active': {
                            transform: 'translateY(0)',
                        }
                    },
                    '.table-header': {
                        padding: theme('spacing.4'),
                        fontWeight: theme('fontWeight.bold'),
                        textTransform: 'uppercase',
                        letterSpacing: theme('letterSpacing.wider'),
                        color: theme('textColor.primary'),
                        borderBottom: `2px solid ${theme('borderColor.border-color')}`,
                        fontSize: '0.75rem', /* text-xs */
                    },
                    /* NEW: Chart toggle button styles */
                    '.chart-toggle-btn': {
                        padding: '0.375rem 1rem', /* py-1.5 px-4 */
                        borderRadius: theme('borderRadius.full'),
                        fontSize: '0.75rem', /* text-xs */
                        fontWeight: theme('fontWeight.semibold'),
                        color: theme('textColor.secondary'),
                        display: 'flex',
                        alignItems: 'center',
                        transition: 'all 0.2s ease-in-out',
                        cursor: 'pointer',
                        '&:hover': {
                            color: theme('textColor.text-main'),
                        },
                        '&.active': {
                            backgroundColor: theme('colors.primary'),
                            color: theme('backgroundColor.bg-main'),
                            boxShadow: theme('boxShadow.glow-primary'),
                        },
                    }
                });
            }
        ],
    };
</script>
<style>
    /* Custom utility classes based on Tailwind config */
    .dark {
        --bg-main: #0a192f;
        --bg-card: #1a2a44;
        --border-color: rgba(0, 229, 255, 0.3);
        --text-main: #c9d1d9;
        --text-secondary: #8899a8;
        --primary: #00e5ff;
        --danger: #ef4444; /* Added for notification badge */
    }
    .dashboard-container {
        height: 100vh;
        overflow-y: auto;
    }
    .data-card-value {
        font-family: 'Orbitron', sans-serif;
        color: var(--primary);
        font-size: 2.25rem; /* text-4xl */
        font-weight: 700;
        margin-top: 0.25rem;
    }
    .data-card-title {
        font-family: 'Orbitron', sans-serif;
        color: var(--text-secondary);
        font-size: 0.875rem; /* text-sm */
    }
    /* Custom focus styles for form elements */
    select:focus, input:focus {
        --tw-ring-color: var(--primary);
        --tw-border-color: var(--primary);
    }
    .form-radio {
        color: var(--primary);
    }
    .form-radio:focus {
        --tw-ring-color: var(--primary);
    }
    /* Loader styles */
    .loader-active {
        display: flex !important;
        opacity: 1 !important;
    }
    .loader-inactive {
        display: none !important;
        opacity: 0 !important;
    }
    /* Simple skeleton loader for card text */
    .skeleton-text {
        background-color: var(--bg-light);
        color: transparent;
        border-radius: 4px;
        animation: pulse 1.5s cubic-bezier(0.4, 0, 0.6, 1) infinite;
    }
    @keyframes pulse {
        0%, 100% { opacity: 1; }
        50% { opacity: .5; }
    }
</style>
</head>
<body class="bg-bg-main font-body text-text-main antialiased dashboard-container">

<div class="flex">
    <!-- Sidebar -->
    <aside class="w-64 fixed top-0 left-0 h-full bg-bg-card border-r border-border-color p-4 flex flex-col z-30">
        <div class="text-2xl font-display text-primary mb-8 border-b border-border-color pb-4">
            Manager Portal
        </div>
        <nav class="space-y-2 flex-grow">
            <a href="dashboard.php" class="flex items-center sidebar-link p-3">
                <span class="material-icons mr-3 text-lg">dashboard</span>
                Dashboard
            </a>
            <a href="staff.php" class="flex items-center sidebar-link p-3">
                <span class="material-icons mr-3 text-lg">group</span>
                Staff
            </a>
            <a href="orders.php" class="flex items-center sidebar-link p-3">
                <span class="material-icons mr-3 text-lg">build</span>
                Orders
            </a>
            <a href="inventory.php" class="flex items-center sidebar-link p-3">
                <span class="material-icons mr-3 text-lg">inventory_2</span>
                Inventory
            </a>
            <a href="payments.php" class="flex items-center sidebar-link p-3">
                <span class="material-icons mr-3 text-lg">payments</span>
                Payments
            </a>
            <a href="reports.php" class="flex items-center sidebar-link active p-3">
                <span class="material-icons mr-3 text-lg">analytics</span>
                Reports
            </a>
        </nav>
        
        <div class="mt-8 text-center border-t border-border-color pt-4">
            <p class="text-sm text-secondary">V 1.4.0</p>
        </div>
    </aside>

    <!-- Main Content -->
    <div class="flex-1 ml-64 p-8">
        <!-- ================================================================= -->
        <!-- START: HEADER (COPIED FROM DASHBOARD.PHP)                         -->
        <!-- ================================================================= -->
        <header class="flex justify-between items-center pb-6 border-b border-border-color/50 mb-8">
            <div>
                <h1 class="text-3xl font-display text-primary">Reports Dashboard</h1>
                <!-- Dynamic Welcome message and role -->
                <span id="dashboard-user-name" class="text-lg text-secondary font-body skeleton-text">Welcome...</span>
            </div>
            <div class="flex items-center space-x-4">
                <div class="relative">
                    <button id="notification-icon-button" onclick="toggleNotificationDropdown(event)" class="relative p-2 rounded-full bg-bg-light hover:bg-bg-light/75 transition duration-150 text-text-main hover:text-primary">
                        <span class="material-icons">notifications</span>
                        <!-- Notification Count (Updated by JS) -->
                        <span id="notification-count" class="absolute top-0 right-0 inline-flex items-center justify-center w-5 h-5 text-xs font-bold leading-none text-gray-900 transform translate-x-1/2 -translate-y-1/2 bg-danger rounded-full ring-2 ring-bg-main hidden">...</span>
                    </button>
                    <!-- Notification Dropdown -->
                    <div id="notification-dropdown" class="absolute right-0 mt-2 w-72 bg-bg-main border border-border-color rounded-lg shadow-xl py-2 z-50 transform origin-top-right transition-all duration-200 opacity-0 scale-95 pointer-events-none">
                        <div id="notification-dropdown-header" class="px-4 py-2 text-sm font-semibold text-primary border-b border-border-color/50">Notifications (Loading...)</div>
                        
                        <!-- DYNAMIC LIST CONTAINER -->
                        <div id="notification-dropdown-list">
                            <div class="px-4 py-3 text-sm text-secondary">Loading...</div>
                        </div>
                        
                        <a href="orders.php" class="block text-center text-xs text-primary py-2 hover:underline">View All Orders & Inventory</a>
                    </div>
                </div>
                <div class="relative">
                    <button id="profile-icon-button" onclick="toggleProfileDropdown(event)" class="flex items-center p-2 rounded-full bg-bg-light hover:bg-bg-light/75 transition duration-150">
                         <img id="dashboard-user-avatar" 
                             src="https://placehold.co/32x32/0a192f/00e5ff?text=M" 
                             onerror="this.onerror=null; this.src='https://placehold.co/32x32/0a192f/00e5ff?text=M';" 
                             alt="Manager Profile" 
                             class="w-8 h-8 rounded-full border-2 border-primary object-cover">
                        <span id="profile-arrow" class="material-icons text-sm ml-2 text-primary transition-transform duration-200">keyboard_arrow_down</span>
                    </button>
                    <div id="profile-dropdown" class="absolute right-0 mt-2 w-48 bg-bg-main border border-border-color rounded-lg shadow-xl py-1 z-50 transform origin-top-right transition-all duration-200 opacity-0 scale-95 pointer-events-none">
                        <a href="#" onclick="openSettingsModal(event); closeProfileDropdown();" class="flex items-center px-4 py-2 text-sm text-text-main hover:bg-bg-light hover:text-primary">
                            <span class="material-icons mr-2 text-base">account_circle</span>
                            Profile & Settings
                        </a>
                        <a href="../../logout.php" class="block px-4 py-2 text-sm text-text-main hover:bg-bg-light hover:text-primary border-t border-border-color/50 mt-1 pt-2">Log Out</a>
                    </div>
                </div>
            </div>
        </header>
        <!-- ================================================================= -->
        <!-- END: HEADER                                                       -->
        <!-- ================================================================= -->

        <main>
            <!-- Custom Report Form -->
            <div class="card p-6 mb-8">
                <h2 class="text-xl font-display text-text-main mb-4 border-b border-border-color/50 pb-2">Generate Custom Report</h2>
                
                <form id="custom-report-form" method="POST" action="reports.php" target="_blank">
                    <input type="hidden" name="action" value="generate_report">
                    <input type="hidden" id="hidden-chart-view" name="chart_view" value="trend">
                    
                    <div class="grid grid-cols-1 md:grid-cols-4 gap-6 items-end">
                        <!-- Report Type -->
                        <div class="md:col-span-1">
                            <label for="custom-report-type" class="block text-sm font-bold mb-1 text-text-main">Report Type</label>
                            <select id="custom-report-type" name="report_type" required class="w-full p-3 rounded-xl bg-bg-light border border-border-color text-text-main focus:ring-primary focus:border-primary transition duration-150">
                                <option value="financial">Financial Performance</option>
                                <option value="inventory_tyres">Inventory (Tyres)</option>
                                <option value="inventory_services">Inventory (Services)</option>
                            </select>
                        </div>

                        <!-- Date Range -->
                        <div class="md:col-span-1">
                            <label for="custom-date-range" class="block text-sm font-bold mb-1 text-text-main">Date Range</label>
                            <select id="custom-date-range" name="date_range" required class="w-full p-3 rounded-xl bg-bg-light border border-border-color text-text-main focus:ring-primary focus:border-primary transition duration-150">
                                <option value="7days">Last 7 Days</option>
                                <option value="1month" selected>Last 1 Month</option>
                                <option value="2months">Last 2 Months</option>
                                <option value="3months">Last 3 Months</option>
                                <option value="6months">Last 6 Months</option>
                            </select>
                        </div>

                        <!-- Output Format -->
                        <div class="md:col-span-1">
                            <label class="block text-sm font-bold mb-2 text-text-main">Output Format</label>
                            <div class="flex space-x-4 pt-2">
                                <label class="inline-flex items-center">
                                    <input type="radio" name="output_format" value="csv" required class="form-radio text-primary bg-bg-main border-border-color focus:ring-primary" checked>
                                    <span class="ml-2 text-text-main flex items-center"><span class="material-icons text-base mr-1">cloud_queue</span> CSV</span>
                                </label>
                                <label class="inline-flex items-center">
                                    <input type="radio" name="output_format" value="pdf" required class="form-radio text-primary bg-bg-main border-border-color focus:ring-primary">
                                    <span class="ml-2 text-text-main flex items-center"><span class="material-icons text-base mr-1">picture_as_pdf</span> PDF</span>
                                </label>
                            </div>
                        </div>
                        
                        <!-- Buttons -->
                        <div class="md:col-span-1 flex space-x-3">
                            <button type="submit" class="primary-button flex items-center justify-center w-full" title="Download Report">
                                <span class="material-icons mr-2">cloud_download</span>
                                Generate
                            </button>
                        </div>
                    </div>
                </form>
            </div>

            <!-- Stat Cards (Dynamic) -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-8">
                <div class="card p-6 relative">
                    <p id="stat-card-1-title" class="data-card-title"><?php echo htmlspecialchars($stat_1_label); ?></p>
                    <p id="stat-card-1-value" class="data-card-value"><?php echo htmlspecialchars($stat_1_value); ?></p>
                    <div id="stat-card-1-loader" class="absolute inset-0 flex items-center justify-center bg-bg-card/50 transition-opacity duration-300 opacity-0 pointer-events-none">
                         <span class="material-icons text-primary text-xl animate-spin">sync</span>
                    </div>
                </div>
                <div class="card p-6 relative">
                    <p id="stat-card-2-title" class="data-card-title"><?php echo htmlspecialchars($stat_2_label); ?></p>
                    <p id="stat-card-2-value" class="data-card-value">₱<?php echo number_format($stat_2_value, 2); ?></p>
                     <div id="stat-card-2-loader" class="absolute inset-0 flex items-center justify-center bg-bg-card/50 transition-opacity duration-300 opacity-0 pointer-events-none">
                         <span class="material-icons text-primary text-xl animate-spin">sync</span>
                    </div>
                </div>
            </div>

            <!-- Dynamic Chart -->
            <div class="grid grid-cols-1 gap-6">
                <div>
                    <!-- NEW: Chart Header with Toggle -->
                    <div class="flex justify-between items-center pb-2 border-b border-border-color/50">
                        <h2 id="chart-title" class="text-xl font-display text-text-main"><?php echo htmlspecialchars($chart_title); ?></h2>
                        
                        <!-- NEW: Chart View Toggle -->
                        <div id="chart-toggle-container" class="hidden">
                            <div class="flex items-center bg-bg-light rounded-full p-1 border border-border-color">
                                <button id="btn-trend-view" class="chart-toggle-btn active">
                                    <span class="material-icons mr-1 text-sm">timeline</span>
                                    Trend View
                                </button>
                                <button id="btn-performance-view" class="chart-toggle-btn">
                                    <span class="material-icons mr-1 text-sm">bar_chart</span>
                                    Performance View
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="card p-6 h-[450px] relative">
                        <canvas id="mainDashboardChart"></canvas>
                        <div id="chart-loader" class="absolute inset-0 flex items-center justify-center bg-bg-card/50 transition-opacity duration-300 opacity-0 pointer-events-none">
                            <span class="material-icons text-primary text-3xl animate-spin">sync</span>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Dynamic Table -->
            <div class="mt-8">
                <h2 id="table-title" class="text-xl font-display text-text-main mb-4 border-b border-border-color/50 pb-2"><?php echo $initial_report_type === 'financial' ? 'Total Sales Table' : 'Service Trend Table'; ?></h2>
                <div id="table-container" class="card p-0 relative min-h-[200px]">
                    <!-- Loader -->
                    <div id="table-loader" class="absolute inset-0 flex items-center justify-center bg-bg-card/50 z-10 transition-opacity duration-300 opacity-0 pointer-events-none">
                        <span class="material-icons text-primary text-3xl animate-spin">sync</span>
                    </div>
                    <!-- Content wrapper for table -->
                    <div id="table-content-wrapper">
                        <!-- Table will be injected here -->
                        <p class="p-6 text-secondary">Select filters to load data.</p>
                    </div>
                </div>
            </div>

        </main>
    </div>
</div>

<!-- Include the profile/settings modal (assumed to be one level up, parallel to the manager/ folder) -->
<?php include '../settings.php'; ?>

<!-- Iframe for report downloads -->
<iframe name="report-download-iframe" style="display:none;"></iframe>

<!-- External JS files are now merged below -->
<script>
    // --- Chart.js Global Instances ---
    let mainDashboardChartInstance = null;
    let currentChartView = 'trend'; // Default view
    
    // --- UI Element Refs ---
    const loaders = {
        stat1: document.getElementById('stat-card-1-loader'),
        stat2: document.getElementById('stat-card-2-loader'),
        chart: document.getElementById('chart-loader'),
        table: document.getElementById('table-loader')
    };
    
    const elements = {
        nameDisplay: document.getElementById('dashboard-user-name'), // Added for profile
        avatar: document.getElementById('dashboard-user-avatar'),     // Added for profile
        notificationCount: document.getElementById('notification-count'), // Added for notification
        notificationHeader: document.getElementById('notification-dropdown-header'), // Added for notification
        notificationList: document.getElementById('notification-dropdown-list'), // Added for notification
        stat1: {
            title: document.getElementById('stat-card-1-title'),
            value: document.getElementById('stat-card-1-value')
        },
        stat2: {
            title: document.getElementById('stat-card-2-title'),
            value: document.getElementById('stat-card-2-value')
        },
        chart: {
            title: document.getElementById('chart-title'),
            canvas: document.getElementById('mainDashboardChart'),
            toggleContainer: document.getElementById('chart-toggle-container'),
            btnTrend: document.getElementById('btn-trend-view'),
            btnPerformance: document.getElementById('btn-performance-view')
        },
        table: {
            title: document.getElementById('table-title'),
            content: document.getElementById('table-content-wrapper')
        },
        filters: {
            reportType: document.getElementById('custom-report-type'),
            dateRange: document.getElementById('custom-date-range'),
            hiddenChartView: document.getElementById('hidden-chart-view')
        }
    };


    // --- Utility Functions ---
    const formatCurrency = (value) => {
        if (typeof value !== 'number') {
            value = parseFloat(value) || 0;
        }
        return new Intl.NumberFormat('en-PH', {
            style: 'currency',
            currency: 'PHP',
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        }).format(value);
    };
    
    const formatUnits = (value) => {
         return new Intl.NumberFormat('en-US').format(value);
    };

    // --- Loading State Helpers ---
    function showAllLoaders() {
        Object.values(loaders).forEach(loader => {
            if(loader) loader.classList.replace('opacity-0', 'opacity-100');
            if(loader) loader.classList.replace('pointer-events-none', 'pointer-events-auto');
        });
        if(elements.nameDisplay) elements.nameDisplay.classList.add('skeleton-text');
    }
    function hideAllLoaders() {
         Object.values(loaders).forEach(loader => {
            if(loader) loader.classList.replace('opacity-100', 'opacity-0');
            if(loader) loader.classList.replace('pointer-events-auto', 'pointer-events-none');
        });
        if(elements.nameDisplay) elements.nameDisplay.classList.remove('skeleton-text');
    }

    // --- Chart Initialization Functions ---

    /**
     * Creates or updates the Main Dashboard Chart
     * @param {Array} labels - X-axis labels (dates or categories)
     * @param {Array} datasets - Array of dataset objects from backend
     * @param {string} chartType - 'financial', 'inventory_tyres', or 'inventory_services'
     * @param {string} chartView - 'trend' or 'performance'
     */
    function updateMainChart(labels, datasets, chartType, chartView) {
        const ctx = elements.chart.canvas;
        if (!ctx) return;

        if (!labels || labels.length === 0) {
            console.warn("No chart data received, displaying empty chart.");
            labels = [];
            datasets = [];
        }

        // --- MODIFIED: Determine chart type and axis based on both params ---
        const isFinancial = (chartType === 'financial');
        const isTrendView = (chartView === 'trend');
        
        let chartTitle = 'Financial Performance Overview';
        let chartRenderType = 'bar';
        let isTimeSeries = false;

        if (isFinancial) {
            chartRenderType = 'line'; // Financial defaults to line for trend
            isTimeSeries = true;
            chartTitle = 'Financial Performance Overview';
        } else if (isTrendView) {
            chartRenderType = 'line';
            isTimeSeries = true;
            chartTitle = (chartType === 'inventory_tyres') ? 'Tyre Sales Trend Chart' : 'Service Trend Chart';
        } else { // Performance View
            chartRenderType = 'bar';
            isTimeSeries = false; // X-axis is category
            chartTitle = (chartType === 'inventory_tyres') ? 'Total Tyres Sold (Performance)' : 'Total Services Done (Performance)';
        }
        
        elements.chart.title.textContent = chartTitle;

        if (mainDashboardChartInstance) {
            mainDashboardChartInstance.destroy();
        }
        
        // --- MODIFIED: Datasets processing to handle line charts ---
        const processedDatasets = datasets.map(ds => ({
            ...ds,
            borderWidth: chartRenderType === 'line' ? 2 : 1, // Thinner for lines
            borderRadius: 5, // Only applies to bars
            fill: chartRenderType === 'line' ? false : true, // No fill for lines
            tension: chartRenderType === 'line' ? 0.4 : 0, // Curve for lines
            pointRadius: chartRenderType === 'line' ? 5 : 0, // Show points for lines
        }));

        mainDashboardChartInstance = new Chart(ctx, {
            // --- MODIFIED: Chart type is now dynamic ---
            type: chartRenderType,
            data: {
                labels: labels,
                datasets: processedDatasets
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'top',
                        labels: { color: '#c9d1d9' }
                    },
                    tooltip: {
                        backgroundColor: 'rgba(26, 42, 68, 0.9)',
                        titleFont: { family: 'Orbitron, sans-serif' },
                        bodyFont: { family: 'Roboto, sans-serif' },
                        borderColor: '#00e5ff',
                        borderWidth: 1,
                        cornerRadius: 8,
                        callbacks: {
                            label: (context) => {
                                const rawValue = context.raw;
                                const dsLabel = context.dataset.label;
                                let formattedValue = '';
                                
                                // --- NEW: Dynamic unit label ---
                                let unitLabel = ' Quantity'; // Default
                                if (chartType === 'inventory_services') {
                                    unitLabel = ' services';
                                }
                                
                                if (isFinancial) {
                                    formattedValue = formatCurrency(rawValue);
                                } else {
                                    // --- MODIFIED: Use dynamic label ---
                                    formattedValue = formatUnits(rawValue) + unitLabel;
                                }
                                return `${dsLabel}: ${formattedValue}`;
                            }
                        }
                    }
                },
                scales: {
                    x: {
                        // --- MODIFIED: X-axis type is now dynamic ---
                        type: isTimeSeries ? 'time' : 'category', 
                        time: {
                            unit: 'day',
                            tooltipFormat: 'MMM d, yyyy',
                            displayFormats: {
                                day: 'MMM d'
                            }
                        },
                        ticks: { color: '#8899a8' },
                        grid: { display: false }
                    },
                    y: {
                        beginAtZero: true,
                        ticks: {
                            color: '#8899a8',
                            // --- MODIFIED: Use dynamic label ---
                            callback: (value) => {
                                if (isFinancial) return formatCurrency(value);
                                let unitLabel = ' units'; 
                                if (chartType === 'inventory_services') {
                                    unitLabel = ' services';
                                }
                                return formatUnits(value) + unitLabel;
                            }
                        },
                        grid: { color: 'rgba(0, 229, 255, 0.1)' }
                    }
                }
            }
        });
    }


    /**
     * Main function to update all dynamic data
     */
    async function updateDashboardData() {
        showAllLoaders();
        
        const reportType = elements.filters.reportType.value;
        const dateRange = elements.filters.dateRange.value;
        const baseUrl = `reports.php?report_type=${reportType}&date_range=${dateRange}&chart_view=${currentChartView}`;

        // --- Show/Hide Toggle based on report type ---
        if (reportType === 'financial') {
            elements.chart.toggleContainer.classList.add('hidden');
            // Force chart view back to trend for financial report
            currentChartView = 'trend'; 
            elements.filters.hiddenChartView.value = 'trend';
        } else {
            elements.chart.toggleContainer.classList.remove('hidden');
        }

        try {
            const [statsRes, chartRes, tableRes] = await Promise.all([
                fetch(`${baseUrl}&action=get_stats`),
                fetch(`${baseUrl}&action=get_charts`),
                fetch(`${baseUrl}&action=get_table_data`)
            ]);

            if (!statsRes.ok) throw new Error(`Failed to fetch stats: ${statsRes.statusText}`);
            if (!chartRes.ok) throw new Error(`Failed to fetch chart: ${chartRes.statusText}`);
            if (!tableRes.ok) throw new Error(`Failed to fetch table: ${tableRes.statusText}`);

            // --- Process Stats ---
            const statsData = await statsRes.json();
            if (statsData.status === 'success') {
                elements.stat1.title.textContent = statsData.stat_1_label;
                elements.stat1.value.textContent = formatUnits(statsData.stat_1_value); 

                elements.stat2.title.textContent = statsData.stat_2_label;
                
                // Update table title and card 2 format based on report type
                if (statsData.report_type === 'financial') {
                    elements.stat2.value.textContent = formatCurrency(statsData.stat_2_value);
                    elements.table.title.textContent = 'Total Sales Table';
                } else if (statsData.report_type === 'inventory_tyres') {
                    elements.stat2.value.textContent = formatUnits(statsData.stat_2_value); // Units for Tyres Sold
                    elements.table.title.textContent = 'Tyre Sales Table';
                } else if (statsData.report_type === 'inventory_services') {
                    elements.stat1.value.textContent = formatUnits(statsData.stat_1_value); 
                    elements.stat2.value.textContent = statsData.stat_2_value; // This is now a string (e.g., "Oil Change")
                    elements.table.title.textContent = 'Service Trend Table';
                }
            } else {
                throw new Error(statsData.message || 'Failed to process stats');
            }
            
            // --- Process Chart ---
            const chartData = await chartRes.json();
            if (chartData.status === 'success') {
                updateMainChart(chartData.labels, chartData.datasets, chartData.chart_type, chartData.chart_view);
            } else {
                throw new Error(chartData.message || 'Failed to process chart');
            }

            // --- Process Table ---
            const tableHtml = await tableRes.text();
            elements.table.content.innerHTML = tableHtml;


        } catch (error) {
            console.error('Error updating dashboard data:', error);
            elements.chart.title.textContent = "Error Loading Data";
            elements.table.content.innerHTML = `<p class="p-6 text-danger">${error.message}</p>`;
        } finally {
            hideAllLoaders();
        }
    }


    // --- COPIED: PROFILE & NOTIFICATION LOGIC FROM DASHBOARD.PHP ---

    function closeProfileDropdown() {
        const dropdown = document.getElementById('profile-dropdown');
        const arrow = document.getElementById('profile-arrow');
        if (dropdown) {
            dropdown.classList.remove('opacity-100', 'scale-100', 'pointer-events-auto');
            dropdown.classList.add('opacity-0', 'scale-95', 'pointer-events-none');
        }
        if (arrow) {
            arrow.classList.remove('rotate-180');
        }
    }
    
    function closeNotificationDropdown() {
        const dropdown = document.getElementById('notification-dropdown');
        if (dropdown && dropdown.classList.contains('opacity-100')) {
            dropdown.classList.remove('opacity-100', 'scale-100', 'pointer-events-auto');
            dropdown.classList.add('opacity-0', 'scale-95', 'pointer-events-none');
        }
    }

    function toggleProfileDropdown(event) {
        event.stopPropagation();
        const dropdown = document.getElementById('profile-dropdown');
        const arrow = document.getElementById('profile-arrow');
        const isVisible = dropdown.classList.contains('opacity-100');
        if (isVisible) {
            closeProfileDropdown();
        } else {
            closeNotificationDropdown(); // Ensure only one dropdown is open
            dropdown.classList.remove('opacity-0', 'scale-95', 'pointer-events-none');
            dropdown.classList.add('opacity-100', 'scale-100', 'pointer-events-auto');
            if (arrow) arrow.classList.add('rotate-180');
        }
    }

    function toggleNotificationDropdown(event) {
        event.stopPropagation();
        const dropdown = document.getElementById('notification-dropdown');
        const isVisible = dropdown.classList.contains('opacity-100');

        if (isVisible) {
            closeNotificationDropdown();
        } else {
            closeProfileDropdown(); 
            // Note: Dashboard relies on fetchDashboardData on load/refresh for content
            dropdown.classList.remove('opacity-0', 'scale-95', 'pointer-events-none');
            dropdown.classList.add('opacity-100', 'scale-100', 'pointer-events-auto');
        }
    }
    
    // --- Settings Modal ---
    function openSettingsModal(event) {
        if(event) event.preventDefault();
        const modal = document.getElementById('settings-modal');
        if(modal) {
            modal.classList.remove('opacity-0', 'pointer-events-none');
            modal.querySelector('.card').classList.remove('scale-95');
        }
    }
    function closeSettingsModal() {
        const modal = document.getElementById('settings-modal');
        if(modal) {
            modal.classList.add('opacity-0', 'pointer-events-none');
            modal.querySelector('.card').classList.add('scale-95');
        }
    }

    /**
     * Updates the notification icon and dropdown by fetching data from 
     * the new dedicated notification.php endpoint.
     * @param {object} notifications - Data from backend
     */
    function updateNotifications(notifications) {
        const totalCount = notifications.total || 0;

        elements.notificationList.innerHTML = ''; // Clear loading state

        // --- Badge Color Logic ---
        if (totalCount > 0) {
            elements.notificationCount.textContent = totalCount;
            elements.notificationCount.classList.remove('hidden');
            elements.notificationCount.classList.add('flex');
            elements.notificationHeader.textContent = `Notifications (${totalCount} Actionable)`;
            
            // Set badge color: Danger (red) for high counts (>= 10), Primary (blue) otherwise.
            if (totalCount >= 10) {
                elements.notificationCount.classList.remove('bg-primary', 'text-gray-900');
                elements.notificationCount.classList.add('bg-danger');
            } else {
                elements.notificationCount.classList.remove('bg-danger');
                // Use primary color for low/normal counts
                elements.notificationCount.classList.add('bg-primary', 'text-gray-900'); 
            }
            
            // --- Notifications Breakdown ---
            
            if (notifications.new_pending_orders > 0) {
                const item = document.createElement('a');
                item.href = 'orders.php';
                item.className = 'flex items-center px-4 py-2 text-sm text-text-main hover:bg-bg-light hover:text-primary border-b border-border-color/50';
                item.innerHTML = `
                    <span class="material-icons mr-2 text-danger">schedule</span>
                    <div>
                        <p class="font-bold text-danger">${notifications.new_pending_orders} New Order(s) Awaiting</p>
                        <p class="text-xs text-secondary">Needs assignment or confirmation.</p>
                    </div>
                `;
                elements.notificationList.appendChild(item);
            }
            
            if (notifications.payment_followup > 0) {
                const item = document.createElement('a');
                item.href = 'payments.php';
                item.className = 'flex items-center px-4 py-2 text-sm text-text-main hover:bg-bg-light hover:text-primary border-b border-border-color/50';
                item.innerHTML = `
                    <span class="material-icons mr-2 text-warning">payments</span>
                    <div>
                        <p class="font-bold text-warning">${notifications.payment_followup} Payment(s) Need Follow-Up</p>
                        <p class="text-xs text-secondary">Partial payments or failed transactions.</p>
                    </div>
                `;
                elements.notificationList.appendChild(item);
            }

            if (notifications.low_stock_items > 0) {
                const item = document.createElement('a');
                item.href = 'inventory.php';
                item.className = 'flex items-center px-4 py-2 text-sm text-text-main hover:bg-bg-light hover:text-primary border-b border-border-color/50';
                item.innerHTML = `
                    <span class="material-icons mr-2 text-danger">inventory_2</span>
                    <div>
                        <p class="font-bold text-danger">${notifications.low_stock_items} Inventory Alert!</p>
                        <p class="text-xs text-secondary">Stock is below 5 units. Re-order immediately.</p>
                    </div>
                `;
                elements.notificationList.appendChild(item);
            }
            
            if (notifications.new_inquiries > 0) {
                const item = document.createElement('a');
                item.href = 'contact_messages.php'; 
                item.className = 'flex items-center px-4 py-2 text-sm text-text-main hover:bg-bg-light hover:text-primary border-b border-border-color/50';
                item.innerHTML = `
                    <span class="material-icons mr-2 text-info">email</span>
                    <div>
                        <p class="font-bold text-info">${notifications.new_inquiries} New Customer Inquiry(s)</p>
                        <p class="text-xs text-secondary">New contact form submissions (last 7 days).</p>
                    </div>
                `;
                elements.notificationList.appendChild(item);
            }
            
            // Clean up list if last item has bottom border
            if (elements.notificationList.lastElementChild) {
                elements.notificationList.lastElementChild.classList.remove('border-b', 'border-border-color/50');
            }

        } else {
            elements.notificationCount.classList.add('hidden');
            elements.notificationCount.classList.remove('flex');
            elements.notificationHeader.textContent = 'No Actionable Notifications';
            elements.notificationList.innerHTML = `<p class="p-4 text-sm text-center text-secondary">You're all caught up!</p>`;
        }
    }
    
    /**
     * Fetches notifications from notification.php
     */
    async function fetchNotifications() {
        elements.notificationList.innerHTML = `<div class="px-4 py-3 text-sm text-secondary">Loading...</div>`;
        elements.notificationCount.classList.add('hidden');
        elements.notificationHeader.textContent = 'Notifications (Loading...)';
        
        const notificationUrl = NOTIFICATION_ENDPOINT_URL;

        try {
            const res = await fetch(notificationUrl);
            const resText = await res.text();
            
            if (!res.ok) {
                 let errorMessage = `HTTP Error ${res.status} (${res.statusText || 'Not Found'}).`;
                 try {
                     const errorJson = JSON.parse(resText);
                     if (errorJson.message) {
                         errorMessage = `Error: ${errorJson.message}`;
                     }
                 } catch (e) {
                     // Not JSON, stick to HTTP error
                 }
                 throw new Error(errorMessage);
            }
            
            const json = JSON.parse(resText);
            
            if (json.status !== 'success') {
                 throw new Error(json.message || 'Notification backend returned an error');
            }
            
            updateNotifications(json.data);
            return true; // Indicate success
            
        } catch (error) {
            console.error('Failed to fetch notifications:', error.message);
            
            const displayError = error.message.includes('Notification backend') ? 'Server Error' : error.message;
            
            elements.notificationList.innerHTML = `<div class="p-3 bg-danger/20 text-danger text-sm">
                                <span class="material-icons text-base align-bottom mr-1">error</span>
                                ${displayError}
                              </div>`;
            elements.notificationCount.textContent = '!';
            elements.notificationCount.classList.remove('hidden');
            elements.notificationCount.classList.add('flex');
            
            throw error; 
        }
    }

    /**
     * Loads profile data (name, avatar) into the dashboard header.
     */
    async function loadDashboardProfileData() {
        try {
            // Fetch from reports.php?action=get_profile
            const res = await fetch('reports.php?action=get_profile'); 
            if (!res.ok) {
                if (elements.nameDisplay) elements.nameDisplay.textContent = 'Welcome, Guest';
                return;
            }
            const data = await res.json().then(j => j.data ? j.data : j); 
            if (data.error) {
                if (elements.nameDisplay) elements.nameDisplay.textContent = 'Welcome (Error)';
                return;
            }
            
            if (elements.nameDisplay) {
                const displayName = data.fullname || data.email || 'Manager';
                elements.nameDisplay.innerHTML = `Welcome, <span class="font-bold">${displayName.split(' ')[0]}</span>`;
            }
            
            if (elements.avatar) {
                const defaultAvatar = 'https://placehold.co/32x32/0a192f/00e5ff?text=M';
                const profilePic = data.preferences && typeof data.preferences === 'object' ? data.preferences.profilePictureUrl : null;
                
                if (profilePic) {
                    // Path needs to be relative to the root, not the page.
                    elements.avatar.src = '../' + profilePic;
                } else {
                    const initials = (data.fullname || 'M').charAt(0).toUpperCase();
                    elements.avatar.src = `https://placehold.co/32x32/0a192f/00e5ff?text=${initials}`;
                }
                elements.avatar.onerror = () => {
                    elements.avatar.src = defaultAvatar;
                    elements.avatar.onerror = null;
                };
            }
            const isDark = data.preferences && typeof data.preferences === 'object' ? data.preferences.isDarkMode === true : true;
            document.documentElement.classList.toggle('dark', isDark);
            
            // Expose globally for settings.php sync
            window.loadDashboardProfileData = loadDashboardProfileData; 

        } catch (e) {
            console.error('Error loading profile data:', e);
            if (elements.nameDisplay) { elements.nameDisplay.textContent = 'Welcome (Error)'; }
        }
    }

    // --- END COPIED LOGIC ---

    function setActiveLink() {
        // ... (existing implementation is fine)
        const currentPath = window.location.pathname.split('/').pop();
        const links = document.querySelectorAll('.sidebar-link');
        links.forEach(link => {
            const href = link.getAttribute('href').split('/').pop();
            if (href === currentPath || (currentPath === '' && href === 'dashboard.php') || (currentPath === 'reports.php' && href === 'reports.php')) {
                link.classList.add('active');
            } else {
                link.classList.remove('active');
            }
        });
    }


    // --- Page Initialization ---
    document.addEventListener('DOMContentLoaded', () => {
        setActiveLink();
        
        // Load Profile Data and Notifications
        loadDashboardProfileData();
        fetchNotifications();

        // Fetch dynamic report data on load
        updateDashboardData();

        // Wire up filter dropdowns to refresh the dashboard
        elements.filters.reportType.addEventListener('change', updateDashboardData);
        elements.filters.dateRange.addEventListener('change', updateDashboardData);
        
        // --- Wire up chart toggle buttons ---
        elements.chart.btnTrend.addEventListener('click', () => {
            if (currentChartView === 'trend') return;
            currentChartView = 'trend';
            elements.filters.hiddenChartView.value = 'trend';
            elements.chart.btnTrend.classList.add('active');
            elements.chart.btnPerformance.classList.remove('active');
            updateDashboardData();
        });

        elements.chart.btnPerformance.addEventListener('click', () => {
            if (currentChartView === 'performance') return;
            currentChartView = 'performance';
            elements.filters.hiddenChartView.value = 'performance';
            elements.chart.btnPerformance.classList.add('active');
            elements.chart.btnTrend.classList.remove('active');
            updateDashboardData();
        });
        
        // Global listener for dropdown closing and modal click-away
        document.addEventListener('click', (event) => {
            const profileDropdown = document.getElementById('profile-dropdown');
            const profileButton = document.getElementById('profile-icon-button');
            const notificationDropdown = document.getElementById('notification-dropdown');
            const notificationButton = document.getElementById('notification-icon-button');

            // Close profile dropdown
            if (profileDropdown && profileButton && !profileDropdown.contains(event.target) && !profileButton.contains(event.target)) {
                closeProfileDropdown();
            }

            // Close notification dropdown
            if (notificationDropdown && notificationButton && !notificationDropdown.contains(event.target) && !notificationButton.contains(event.target)) {
                closeNotificationDropdown();
            }
            
            // Modal closing (assuming settings.php provides the modal element)
            const modal = document.getElementById('settings-modal');
             if (modal && !modal.classList.contains('pointer-events-none')) {
                const content = modal.querySelector('.card');
                if (content && !content.contains(event.target) && event.target === modal) {
                    closeSettingsModal();
                }
            }
        });
    });

</script>

</body>
</html>