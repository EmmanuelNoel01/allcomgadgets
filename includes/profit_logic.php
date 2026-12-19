<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

$income_page = isset($_GET['income_page']) ? max(1, (int) $_GET['income_page']) : 1;
$expense_page = isset($_GET['expense_page']) ? max(1, (int) $_GET['expense_page']) : 1;
$per_page = 10;

$from = $_GET['from_date'] ?? '';
$to = $_GET['to_date'] ?? '';

//date for monthly profit
$first_day_of_month = date('Y-m-01'); 
$last_day_of_month  = date('Y-m-t');  


$today = date('Y-m-d');

if (!empty($from) && !empty($to)) {
    $date_filter = "DATE(s.sale_date) BETWEEN ? AND ?";
    $exp_date_filter = "DATE(created_at) BETWEEN ? AND ?";
    $params_sales = [$from, $to];
    $params_exp = [$from, $to];
} else {
    $date_filter = "DATE(s.sale_date) = ?";
    $exp_date_filter = "DATE(created_at) = ?";
    $params_sales = [$today];
    $params_exp = [$today];
}
$sql_monthly_profit = "SELECT IFNULL(SUM(s.sale_price - IFNULL(COALESCE(p.buying_price, g.buying_price), 0)), 0) as monthly_gross_profit
                      FROM sales s
                      LEFT JOIN phones p ON s.phone_id = p.id
                      LEFT JOIN gadgets g ON s.gadget_id = g.id
                      WHERE DATE(s.sale_date) BETWEEN ? AND ?";

$stmt_monthly_profit = $conn->prepare($sql_monthly_profit);
$stmt_monthly_profit->bind_param("ss", $first_day_of_month, $last_day_of_month);
$stmt_monthly_profit->execute();
$monthly_gross_profit_result = $stmt_monthly_profit->get_result()->fetch_assoc();
$monthly_gross_profit = $monthly_gross_profit_result['monthly_gross_profit'] ?? 0;

$sql_income = "SELECT IFNULL(SUM(s.sale_price), 0) as total_income FROM sales s WHERE $date_filter";
$stmt_income = $conn->prepare($sql_income);
if (!empty($params_sales)) {
    $stmt_income->bind_param(str_repeat('s', count($params_sales)), ...$params_sales);
}
$stmt_income->execute();
$total_income = $stmt_income->get_result()->fetch_assoc()['total_income'] ?? 0;

$sql_gross_profit = "SELECT IFNULL(SUM(s.sale_price - IFNULL(COALESCE(p.buying_price, g.buying_price), 0)), 0) as gross_profit
                    FROM sales s
                    LEFT JOIN phones p ON s.phone_id = p.id
                    LEFT JOIN gadgets g ON s.gadget_id = g.id
                    WHERE $date_filter";
$stmt_gross_profit = $conn->prepare($sql_gross_profit);
if (!empty($params_sales)) {
    $stmt_gross_profit->bind_param(str_repeat('s', count($params_sales)), ...$params_sales);
}
$stmt_gross_profit->execute();
$gross_profit_result = $stmt_gross_profit->get_result()->fetch_assoc();
$gross_profit = $gross_profit_result['gross_profit'] ?? 0;

$sql_expenses = "SELECT IFNULL(SUM(amount), 0) as total_expenses FROM expenditures WHERE $exp_date_filter";
$stmt_expenses = $conn->prepare($sql_expenses);
if (!empty($params_exp)) {
    $stmt_expenses->bind_param(str_repeat('s', count($params_exp)), ...$params_exp);
}
$stmt_expenses->execute();
$total_expenses = $stmt_expenses->get_result()->fetch_assoc()['total_expenses'] ?? 0;

$sql_monthly_expenses = "SELECT IFNULL(SUM(amount), 0) as monthly_expenses 
                         FROM expenditures 
                         WHERE DATE(created_at) BETWEEN ? AND ?";

$stmt_monthly_expenses = $conn->prepare($sql_monthly_expenses);
$stmt_monthly_expenses->bind_param("ss", $first_day_of_month, $last_day_of_month);
$stmt_monthly_expenses->execute();
$monthly_expenses = $stmt_monthly_expenses->get_result()->fetch_assoc()['monthly_expenses'] ?? 0;

$monthly_net_profit = $monthly_gross_profit - $monthly_expenses;
$monthly_profit_amount = $monthly_net_profit > 0 ? $monthly_net_profit : 0;
$monthly_loss_amount   = $monthly_net_profit < 0 ? abs($monthly_net_profit) : 0;

$net_profit = $gross_profit - $total_expenses;
$profit_amount = $net_profit > 0 ? $net_profit : 0;
$loss_amount = $net_profit < 0 ? abs($net_profit) : 0;
$break_even = ($net_profit == 0) ? 1 : 0;

$count_income_sql = "SELECT COUNT(*) as total FROM sales s WHERE $date_filter";
$stmt_count_income = $conn->prepare($count_income_sql);
if (!empty($params_sales)) {
    $stmt_count_income->bind_param(str_repeat('s', count($params_sales)), ...$params_sales);
}
$stmt_count_income->execute();
$total_income_rows = $stmt_count_income->get_result()->fetch_assoc()['total'] ?? 0;
$income_offset = ($income_page - 1) * $per_page;

$count_expense_sql = "SELECT COUNT(*) as total FROM expenditures WHERE $exp_date_filter";
$stmt_count_expense = $conn->prepare($count_expense_sql);
if (!empty($params_exp)) {
    $stmt_count_expense->bind_param(str_repeat('s', count($params_exp)), ...$params_exp);
}
$stmt_count_expense->execute();
$total_expense_rows = $stmt_count_expense->get_result()->fetch_assoc()['total'] ?? 0;
$expense_offset = ($expense_page - 1) * $per_page;

$income_detail_sql = "SELECT 
                    s.id as sale_id,
                    s.sale_date, 
                    s.customer_name, 
                    s.sale_price, 
                    s.amount_paid, 
                    s.balance_due,
                    s.phone_id,
                    s.gadget_id,
                    CASE 
                        WHEN s.phone_id IS NOT NULL THEN CONCAT(p.brand, ' ', p.model)
                        WHEN s.gadget_id IS NOT NULL THEN g.name
                        ELSE 'Unknown'
                    END AS product_name,
                    IFNULL(COALESCE(p.buying_price, g.buying_price), 0) as buying_price,
                    (s.sale_price - IFNULL(COALESCE(p.buying_price, g.buying_price), 0)) as profit
                    FROM sales s
                    LEFT JOIN phones p ON s.phone_id = p.id
                    LEFT JOIN gadgets g ON s.gadget_id = g.id
                    WHERE $date_filter
                    ORDER BY s.sale_date DESC
                    LIMIT $per_page OFFSET $income_offset";

$stmt_detail = $conn->prepare($income_detail_sql);
if (!empty($params_sales)) {
    $stmt_detail->bind_param(str_repeat('s', count($params_sales)), ...$params_sales);
}
$stmt_detail->execute();
$result_detail = $stmt_detail->get_result();

$expense_detail_sql = "SELECT created_at, title, description, amount FROM expenditures WHERE $exp_date_filter ORDER BY created_at DESC LIMIT $per_page OFFSET $expense_offset";
$stmt_exp_detail = $conn->prepare($expense_detail_sql);
if (!empty($params_exp)) {
    $stmt_exp_detail->bind_param(str_repeat('s', count($params_exp)), ...$params_exp);
}
$stmt_exp_detail->execute();
$result_exp_detail = $stmt_exp_detail->get_result();

function renderPagination($currentPage, $totalRows, $perPage, $pageParam, $extraParams = []) {
    $totalPages = ceil($totalRows / $perPage);
    if ($totalPages <= 1) return '';

    $html = '<nav aria-label="Page navigation"><ul class="pagination justify-content-center">';

    $baseUrl = strtok($_SERVER["REQUEST_URI"], '?');
    parse_str($_SERVER['QUERY_STRING'] ?? '', $queryParams);

    unset($queryParams[$pageParam]);

    foreach ($extraParams as $key => $value) {
        $queryParams[$key] = $value;
    }

    $prevClass = $currentPage <= 1 ? 'disabled' : '';
    $prevPage = max(1, $currentPage - 1);
    $queryParams[$pageParam] = $prevPage;
    $html .= '<li class="page-item ' . $prevClass . '"><a class="page-link" href="' . $baseUrl . '?' . http_build_query($queryParams) . '">&laquo;</a></li>';

    $start = max(1, $currentPage - 2);
    $end = min($totalPages, $currentPage + 2);
    for ($i = $start; $i <= $end; $i++) {
        $active = $i == $currentPage ? 'active' : '';
        $queryParams[$pageParam] = $i;
        $html .= '<li class="page-item ' . $active . '"><a class="page-link" href="' . $baseUrl . '?' . http_build_query($queryParams) . '">' . $i . '</a></li>';
    }

    $nextClass = $currentPage >= $totalPages ? 'disabled' : '';
    $nextPage = min($totalPages, $currentPage + 1);
    $queryParams[$pageParam] = $nextPage;
    $html .= '<li class="page-item ' . $nextClass . '"><a class="page-link" href="' . $baseUrl . '?' . http_build_query($queryParams) . '">&raquo;</a></li>';

    $html .= '</ul></nav>';
    return $html;
}
?>