<?php
require_once '../includes/db.php'; // Assume this file contains $conn = mysqli_connect(...);

// Get filter parameters
$startDate = isset($_GET['startDate']) ? mysqli_real_escape_string($conn, $_GET['startDate']) : date('Y-m-d', strtotime('-30 days'));
$endDate = isset($_GET['endDate']) ? mysqli_real_escape_string($conn, $_GET['endDate']) : date('Y-m-d');
$timeFilter = isset($_GET['timeFilter']) ? mysqli_real_escape_string($conn, $_GET['timeFilter']) : 'month';

// Validate dates
if (!strtotime($startDate) || !strtotime($endDate)) {
    $startDate = date('Y-m-d', strtotime('-30 days'));
    $endDate = date('Y-m-d');
}

// Calculate previous period for comparison
$previousStartDate = $startDate;
$previousEndDate = $endDate;
switch ($timeFilter) {
    case 'day':
        $previousStartDate = date('Y-m-d', strtotime($startDate . ' -1 day'));
        $previousEndDate = $previousStartDate;
        $groupBy = "DATE(payment_time)";
        $xAxisFormat = 'd/m';
        break;
    case 'week':
        $previousStartDate = date('Y-m-d', strtotime($startDate . ' -7 days'));
        $previousEndDate = date('Y-m-d', strtotime($previousStartDate . ' +6 days'));
        $groupBy = "DATE(payment_time)";
        $xAxisFormat = 'd/m';
        break;
    case 'month':
        $previousStartDate = date('Y-m-d', strtotime($startDate . ' -1 month'));
        $previousEndDate = date('Y-m-d', strtotime($endDate . ' -1 month'));
        $groupBy = "DATE(payment_time)";
        $xAxisFormat = 'd/m';
        break;
    case 'year':
        $previousStartDate = date('Y-m-d', strtotime($startDate . ' -1 year'));
        $previousEndDate = date('Y-m-d', strtotime($endDate . ' -1 year'));
        $groupBy = "DATE_FORMAT(payment_time, '%Y-%m')";
        $xAxisFormat = 'm/Y';
        break;
    default:
        $groupBy = "DATE(payment_time)";
        $xAxisFormat = 'd/m';
}

// Fetch key metrics
$currentIncomeQuery = "SELECT SUM(amount) as total FROM `transaction` WHERE type = 'income' AND payment_time BETWEEN '$startDate 00:00:00' AND '$endDate 23:59:59'";
$currentExpenseQuery = "SELECT SUM(amount) as total FROM `transaction` WHERE type = 'expense' AND payment_time BETWEEN '$startDate 00:00:00' AND '$endDate 23:59:59'";
$previousIncomeQuery = "SELECT SUM(amount) as total FROM `transaction` WHERE type = 'income' AND payment_time BETWEEN '$previousStartDate 00:00:00' AND '$previousEndDate 23:59:59'";
$previousExpenseQuery = "SELECT SUM(amount) as total FROM `transaction` WHERE type = 'expense' AND payment_time BETWEEN '$previousStartDate 00:00:00' AND '$previousEndDate 23:59:59'";

$currentIncomeResult = mysqli_query($conn, $currentIncomeQuery);
$currentExpenseResult = mysqli_query($conn, $currentExpenseQuery);
$previousIncomeResult = mysqli_query($conn, $previousIncomeQuery);
$previousExpenseResult = mysqli_query($conn, $previousExpenseQuery);

$totalIncome = mysqli_fetch_assoc($currentIncomeResult)['total'] ?? 0;
$totalExpense = mysqli_fetch_assoc($currentExpenseResult)['total'] ?? 0;
$previousIncome = mysqli_fetch_assoc($previousIncomeResult)['total'] ?? 0;
$previousExpense = mysqli_fetch_assoc($previousExpenseResult)['total'] ?? 0;

$netCashFlow = $totalIncome - $totalExpense;
$previousNetCashFlow = $previousIncome - $previousExpense;

// Calculate percentage changes
$incomeChange = $previousIncome > 0 ? (($totalIncome - $previousIncome) / $previousIncome * 100) : 0;
$expenseChange = $previousExpense > 0 ? (($totalExpense - $previousExpense) / $previousExpense * 100) : 0;
$netCashFlowChange = $previousNetCashFlow > 0 ? (($netCashFlow - $previousNetCashFlow) / $previousNetCashFlow * 100) : 0;

// Calculate volatility (standard deviation of net cash flow)
$volatilityQuery = "SELECT amount, type FROM `transaction` WHERE payment_time BETWEEN '$startDate 00:00:00' AND '$endDate 23:59:59'";
$volatilityResult = mysqli_query($conn, $volatilityQuery);
$netFlows = [];
while ($row = mysqli_fetch_assoc($volatilityResult)) {
    $amount = floatval($row['amount']);
    $netFlows[] = $row['type'] == 'income' ? $amount : -$amount;
}
$mean = array_sum($netFlows) / (count($netFlows) ?: 1);
$variance = 0;
foreach ($netFlows as $flow) {
    $variance += pow($flow - $mean, 2);
}
$variance = count($netFlows) > 1 ? $variance / (count($netFlows) - 1) : 0;
$volatility = sqrt($variance);
$previousVolatility = $volatility; // Simplified, assumes similar volatility for comparison
$volatilityChange = $previousVolatility > 0 ? (($volatility - $previousVolatility) / $previousVolatility * 100) : 0;

// Fetch data for Cash Flow Comparison Chart
$comparisonQuery = "SELECT $groupBy as period, 
                    SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END) as income,
                    SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END) as expense
                    FROM `transaction` 
                    WHERE payment_time BETWEEN '$startDate 00:00:00' AND '$endDate 23:59:59'
                    GROUP BY $groupBy
                    ORDER BY period ASC";
$comparisonResult = mysqli_query($conn, $comparisonQuery);
$comparisonLabels = [];
$incomeData = [];
$expenseData = [];
if (mysqli_num_rows($comparisonResult) > 0) {
    while ($row = mysqli_fetch_assoc($comparisonResult)) {
        $comparisonLabels[] = date($xAxisFormat, strtotime($row['period']));
        $incomeData[] = floatval($row['income']);
        $expenseData[] = floatval($row['expense']);
    }
} else {
    // Fallback data if no results
    $comparisonLabels = [date($xAxisFormat, strtotime($startDate))];
    $incomeData = [0];
    $expenseData = [0];
}

// Fetch data for Cash Flow Distribution Chart
$distributionQuery = "SELECT description, SUM(amount) as total 
                     FROM `transaction` 
                     WHERE payment_time BETWEEN '$startDate 00:00:00' AND '$endDate 23:59:59'
                     GROUP BY description";
$distributionResult = mysqli_query($conn, $distributionQuery);
$distributionData = [];
$distributionLabels = [];
$distributionColors = ['#57b5e7', '#8dd3c7', '#fbbb72', '#fc8d62'];
$totalDistribution = 0;
if (mysqli_num_rows($distributionResult) > 0) {
    while ($row = mysqli_fetch_assoc($distributionResult)) {
        $distributionLabels[] = $row['description'] ?: 'Không có mô tả';
        $distributionData[] = floatval($row['total']);
        $totalDistribution += floatval($row['total']);
    }
} else {
    // Fallback data if no results
    $distributionLabels = ['Không có dữ liệu'];
    $distributionData = [1];
    $totalDistribution = 1;
}

// Fetch data for Trend Analysis Chart
$trendQuery = "SELECT DATE_FORMAT(payment_time, '%Y-%m') as month,
               SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END) as income,
               SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END) as expense
               FROM `transaction`
               WHERE payment_time BETWEEN '$startDate 00:00:00' AND '$endDate 23:59:59'
               GROUP BY month
               ORDER BY month ASC";
$trendResult = mysqli_query($conn, $trendQuery);
$trendLabels = [];
$trendIncome = [];
$trendExpense = [];
$trendNet = [];
if (mysqli_num_rows($trendResult) > 0) {
    while ($row = mysqli_fetch_assoc($trendResult)) {
        $trendLabels[] = $row['month'];
        $income = floatval($row['income']);
        $expense = floatval($row['expense']);
        $trendIncome[] = $income;
        $trendExpense[] = $expense;
        $trendNet[] = $income - $expense;
    }
} else {
    // Fallback data if no results
    $trendLabels = [date('Y-m', strtotime($startDate))];
    $trendIncome = [0];
    $trendExpense = [0];
    $trendNet = [0];
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Biểu đồ dòng tiền</title>
    <script src="https://cdn.tailwindcss.com/3.4.16"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>tailwind.config = { theme: { extend: { colors: { primary: '#1976D2', secondary: '#607D8B' }, borderRadius: { 'none': '0px', 'sm': '4px', DEFAULT: '8px', 'md': '12px', 'lg': '16px', 'xl': '20px', '2xl': '24px', '3xl': '32px', 'full': '9999px', 'button': '8px' } } } }</script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/remixicon/4.6.0/remixicon.min.css">
    <style>
        :where([class^="ri-"])::before {
            content: "\f3c2";
        }
        canvas {
            display: block;
            width: 100%;
            max-height: 400px;
        }
    </style>
</head>
<body class="bg-gray-50 min-h-screen overflow-x-hidden flex">
    <!-- Sidebar -->
    <?php
    $current_page = 'Biểu Đồ Dòng Tiền';
    include("../includes/sidebar_child.php");
    ?>
    <!-- Overlay -->
    <div id="overlay" class="fixed inset-0 bg-black bg-opacity-50 z-40 hidden lg:hidden"></div>
    <!-- Main Content -->
    <div class="lg:pl-64 min-h-screen w-full">
        <!-- Header -->
        <header class="bg-white shadow-sm border-b">
            <div class="flex items-center justify-between px-6 py-4">
                <div class="flex items-center">
                    <button id="menuButton" class="lg:hidden w-8 h-8 flex items-center justify-center mr-4">
                        <i class="ri-menu-line text-gray-600"></i>
                    </button>
                    <div>
                        <nav class="flex items-center space-x-2 text-sm text-gray-500 mb-1">
                            <a href="../index.php" class="hover:text-primary">Dashboard</a>
                            <i class="ri-arrow-right-s-line"></i>
                            <span class="text-gray-800">Biểu đồ dòng tiền</span>
                        </nav>
                        <h1 class="text-2xl font-bold text-gray-800">Biểu đồ dòng tiền</h1>
                        <p class="text-sm text-gray-600">Phân tích chi tiết dòng tiền và xu hướng tài chính</p>
                    </div>
                </div>
                <div class="flex items-center space-x-4">
                    <button class="w-10 h-10 flex items-center justify-center bg-gray-100 rounded-full hover:bg-gray-200">
                        <i class="ri-notification-line text-gray-600"></i>
                    </button>
                    <div class="relative" id="adminDropdown">
                        <button class="flex items-center space-x-2 focus:outline-none">
                            <div class="w-8 h-8 bg-primary rounded-full flex items-center justify-center">
                                <i class="ri-user-line text-white text-sm"></i>
                            </div>
                            <span class="text-sm font-medium text-gray-700">Admin</span>
                            <i class="ri-arrow-down-s-line text-gray-400"></i>
                        </button>
                        <div class="hidden absolute right-0 mt-2 w-48 bg-white rounded-lg shadow-lg py-1 z-50" id="adminMenu">
                            <a href="#" class="flex items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                                <i class="ri-user-settings-line mr-2"></i>Thông tin cá nhân
                            </a>
                            <a href="#" class="flex items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                                <i class="ri-lock-password-line mr-2"></i>Đổi mật khẩu
                            </a>
                            <div class="border-t border-gray-100 my-1"></div>
                            <a href="#" class="flex items-center px-4 py-2 text-sm text-red-600 hover:bg-gray-50">
                                <i class="ri-logout-box-line mr-2"></i>Đăng xuất
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </header>
        <!-- Filter Controls -->
        <div class="p-6 bg-white border-b">
            <form id="filterForm" class="flex flex-col lg:flex-row lg:items-center lg:justify-between space-y-4 lg:space-y-0">
                <div class="flex flex-wrap items-center gap-4">
                    <div class="flex items-center space-x-2">
                        <label class="text-sm font-medium text-gray-700">Khoảng thời gian:</label>
                        <div class="flex bg-gray-100 rounded-lg p-1">
                            <button type="button" id="timeFilter-day" class="px-3 py-1 text-sm <?php echo $timeFilter == 'day' ? 'bg-white text-primary shadow-sm' : 'text-gray-600'; ?> rounded-button whitespace-nowrap">Ngày</button>
                            <button type="button" id="timeFilter-week" class="px-3 py-1 text-sm <?php echo $timeFilter == 'week' ? 'bg-white text-primary shadow-sm' : 'text-gray-600'; ?> rounded-button whitespace-nowrap">Tuần</button>
                            <button type="button" id="timeFilter-month" class="px-3 py-1 text-sm <?php echo $timeFilter == 'month' ? 'bg-white text-primary shadow-sm' : 'text-gray-600'; ?> rounded-button whitespace-nowrap">Tháng</button>
                            <button type="button" id="timeFilter-year" class="px-3 py-1 text-sm <?php echo $timeFilter == 'year' ? 'bg-white text-primary shadow-sm' : 'text-gray-600'; ?> rounded-button whitespace-nowrap">Năm</button>
                            <input type="hidden" id="timeFilter" name="timeFilter" value="<?php echo $timeFilter; ?>">
                        </div>
                    </div>
                    <div class="flex items-center space-x-2">
                        <label class="text-sm font-medium text-gray-700">Từ:</label>
                        <input type="date" id="startDate" name="startDate" value="<?php echo $startDate; ?>" class="px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary focus:border-transparent">
                    </div>
                    <div class="flex items-center space-x-2">
                        <label class="text-sm font-medium text-gray-700">Đến:</label>
                        <input type="date" id="endDate" name="endDate" value="<?php echo $endDate; ?>" class="px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary focus:border-transparent">
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-3">
                    <button type="submit" id="refreshData" class="px-4 py-2 bg-gray-100 text-gray-700 rounded-button text-sm hover:bg-gray-200 whitespace-nowrap">
                        <i class="ri-refresh-line mr-2"></i>Làm mới
                    </button>
                    <button type="button" id="exportPDF" class="px-4 py-2 bg-red-600 text-white rounded-button text-sm hover:bg-red-700 whitespace-nowrap">
                        <i class="ri-file-pdf-line mr-2"></i>Xuất PDF
                    </button>
                    <button type="button" id="exportExcel" class="px-4 py-2 bg-green-600 text-white rounded-button text-sm hover:bg-green-700 whitespace-nowrap">
                        <i class="ri-file-excel-line mr-2"></i>Xuất Excel
                    </button>
                </div>
            </form>
        </div>
        <!-- Key Metrics Cards -->
        <div class="p-6">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
                <div class="bg-white rounded-lg shadow-sm p-6 border-l-4 border-green-500">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm font-medium text-gray-600">Tổng thu nhập</p>
                            <p class="text-2xl font-bold text-gray-900">₫<?php echo number_format($totalIncome, 0, ',', '.'); ?></p>
                            <div class="flex items-center mt-2">
                                <i class="ri-arrow-<?php echo $incomeChange >= 0 ? 'up' : 'down'; ?>-line text-<?php echo $incomeChange >= 0 ? 'green' : 'red'; ?>-600 text-sm mr-1"></i>
                                <span class="text-sm text-<?php echo $incomeChange >= 0 ? 'green' : 'red'; ?>-600"><?php echo number_format(abs($incomeChange), 1); ?>% so với kỳ trước</span>
                            </div>
                        </div>
                        <div class="w-12 h-12 bg-green-100 rounded-lg flex items-center justify-center">
                            <i class="ri-arrow-up-circle-line text-green-600 text-xl"></i>
                        </div>
                    </div>
                </div>
                <div class="bg-white rounded-lg shadow-sm p-6 border-l-4 border-red-500">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm font-medium text-gray-600">Tổng chi phí</p>
                            <p class="text-2xl font-bold text-gray-900">₫<?php echo number_format($totalExpense, 0, ',', '.'); ?></p>
                            <div class="flex items-center mt-2">
                                <i class="ri-arrow-<?php echo $expenseChange >= 0 ? 'up' : 'down'; ?>-line text-<?php echo $expenseChange >= 0 ? 'red' : 'green'; ?>-600 text-sm mr-1"></i>
                                <span class="text-sm text-<?php echo $expenseChange >= 0 ? 'red' : 'green'; ?>-600"><?php echo number_format(abs($expenseChange), 1); ?>% so với kỳ trước</span>
                            </div>
                        </div>
                        <div class="w-12 h-12 bg-red-100 rounded-lg flex items-center justify-center">
                            <i class="ri-arrow-down-circle-line text-red-600 text-xl"></i>
                        </div>
                    </div>
                </div>
                <div class="bg-white rounded-lg shadow-sm p-6 border-l-4 border-primary">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm font-medium text-gray-600">Dòng tiền ròng</p>
                            <p class="text-2xl font-bold text-gray-900">₫<?php echo number_format($netCashFlow, 0, ',', '.'); ?></p>
                            <div class="flex items-center mt-2">
                                <i class="ri-arrow-<?php echo $netCashFlowChange >= 0 ? 'up' : 'down'; ?>-line text-<?php echo $netCashFlowChange >= 0 ? 'green' : 'red'; ?>-600 text-sm mr-1"></i>
                                <span class="text-sm text-<?php echo $netCashFlowChange >= 0 ? 'green' : 'red'; ?>-600"><?php echo number_format(abs($netCashFlowChange), 1); ?>% so với kỳ trước</span>
                            </div>
                        </div>
                        <div class="w-12 h-12 bg-blue-100 rounded-lg flex items-center justify-center">
                            <i class="ri-funds-line text-primary text-xl"></i>
                        </div>
                    </div>
                </div>
                <div class="bg-white rounded-lg shadow-sm p-6 border-l-4 border-purple-500">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm font-medium text-gray-600">Biến động</p>
                            <p class="text-2xl font-bold text-gray-900"><?php echo number_format($volatility / 1000000, 1); ?>M</p>
                            <div class="flex items-center mt-2">
                                <i class="ri-arrow-<?php echo $volatilityChange >= 0 ? 'up' : 'down'; ?>-line text-<?php echo $volatilityChange >= 0 ? 'red' : 'green'; ?>-600 text-sm mr-1"></i>
                                <span class="text-sm text-<?php echo $volatilityChange >= 0 ? 'red' : 'green'; ?>-600"><?php echo number_format(abs($volatilityChange), 1); ?>% so với kỳ trước</span>
                            </div>
                        </div>
                        <div class="w-12 h-12 bg-purple-100 rounded-lg flex items-center justify-center">
                            <i class="ri-pulse-line text-purple-600 text-xl"></i>
                        </div>
                    </div>
                </div>
            </div>
            <!-- Main Charts Section -->
            <div class="grid grid-cols-1 xl:grid-cols-3 gap-6 mb-8">
                <!-- Cash Flow Comparison Chart -->
                <div class="xl:col-span-2 bg-white rounded-lg shadow-sm p-6">
                    <div class="flex items-center justify-between mb-6">
                        <h3 class="text-lg font-semibold text-gray-800">So sánh thu chi theo thời gian</h3>
                        <div class="flex bg-gray-100 rounded-lg p-1">
                            <button id="chartType-column" class="px-3 py-1 text-xs bg-white text-primary rounded-button shadow-sm whitespace-nowrap">Cột</button>
                            <button id="chartType-line" class="px-3 py-1 text-xs text-gray-600 rounded-button whitespace-nowrap">Đường</button>
                        </div>
                    </div>
                    <canvas id="cashFlowComparisonChart" style="height: 400px;"></canvas>
                </div>
                <!-- Cash Flow Distribution -->
                <div class="bg-white rounded-lg shadow-sm p-6">
                    <div class="flex items-center justify-between mb-6">
                        <h3 class="text-lg font-semibold text-gray-800">Phân bổ dòng tiền</h3>
                        <button class="w-6 h-6 flex items-center justify-center text-gray-400 hover:text-gray-600">
                            <i class="ri-more-line"></i>
                        </button>
                    </div>
                    <canvas id="cashFlowDistributionChart" style="height: 300px;"></canvas>
                    <div class="mt-4 space-y-3">
                        <?php foreach ($distributionLabels as $i => $label): ?>
                            <div class="flex items-center justify-between">
                                <div class="flex items-center">
                                    <div class="w-3 h-3 rounded-full mr-2" style="background-color: <?php echo $distributionColors[$i % count($distributionColors)]; ?>"></div>
                                    <span class="text-sm text-gray-600"><?php echo htmlspecialchars($label); ?></span>
                                </div>
                                <span class="text-sm font-medium"><?php echo $totalDistribution > 0 ? number_format($distributionData[$i] / $totalDistribution * 100, 1) : 0; ?>%</span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <!-- Trend Analysis Chart -->
            <div class="bg-white rounded-lg shadow-sm p-6 mb-8">
                <div class="flex items-center justify-between mb-6">
                    <h3 class="text-lg font-semibold text-gray-800">Xu hướng dòng tiền</h3>
                    <div class="flex items-center space-x-4">
                        <div class="flex items-center space-x-2">
                            <div class="w-3 h-3 bg-blue-500 rounded-full"></div>
                            <span class="text-sm text-gray-600">Thu nhập</span>
                        </div>
                        <div class="flex items-center space-x-2">
                            <div class="w-3 h-3 bg-red-500 rounded-full"></div>
                            <span class="text-sm text-gray-600">Chi phí</span>
                        </div>
                        <div class="flex items-center space-x-2">
                            <div class="w-3 h-3 bg-green-500 rounded-full"></div>
                            <span class="text-sm text-gray-600">Dòng tiền ròng</span>
                        </div>
                    </div>
                </div>
                <canvas id="trendAnalysisChart" style="height: 350px;"></canvas>
            </div>
            <!-- Detailed Data Table -->
            <div class="bg-white rounded-lg shadow-sm mb-8">
                <div class="px-6 py-4 border-b border-gray-200">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between">
                        <h3 class="text-lg font-semibold text-gray-800 mb-4 sm:mb-0">Chi tiết dòng tiền</h3>
                        <div class="flex flex-col sm:flex-row space-y-2 sm:space-y-0 sm:space-x-3">
                            <div class="relative">
                                <input type="text" id="searchInput" placeholder="Tìm kiếm giao dịch..." class="pl-10 pr-4 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary focus:border-transparent">
                                <div class="absolute inset-y-0 left-0 pl-3 flex items-center">
                                    <i class="ri-search-line text-gray-400"></i>
                                </div>
                            </div>
                            <div class="relative">
                                <select id="typeFilter" class="appearance-none pl-4 pr-8 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary focus:border-transparent bg-white">
                                    <option value="">Tất cả loại</option>
                                    <option value="income">Thu nhập</option>
                                    <option value="expense">Chi phí</option>
                                </select>
                                <div class="absolute inset-y-0 right-0 pr-3 flex items-center pointer-events-none">
                                    <i class="ri-arrow-down-s-line text-gray-400"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="overflow-x-auto">
                    <div class="min-w-[1000px]">
                        <table class="w-full table-auto">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider cursor-pointer hover:bg-gray-100" data-sort="date">
                                        Ngày giao dịch <i class="ri-arrow-up-down-line ml-1"></i>
                                    </th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider cursor-pointer hover:bg-gray-100" data-sort="type">
                                        Loại <i class="ri-arrow-up-down-line ml-1"></i>
                                    </th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Mô tả</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider cursor-pointer hover:bg-gray-100" data-sort="amount">
                                        Số tiền <i class="ri-arrow-up-down-line ml-1"></i>
                                    </th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Người thực hiện</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Trạng thái</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Thao tác</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200" id="transactionTableBody">
                                <?php
                                $transactionsQuery = "SELECT t.*, m.name AS member_name, m.email AS member_email 
                                                     FROM `transaction` t 
                                                     LEFT JOIN members m ON t.member_id = m.id 
                                                     WHERE t.payment_time BETWEEN '$startDate 00:00:00' AND '$endDate 23:59:59'
                                                     ORDER BY t.payment_time DESC LIMIT 10";
                                $transactionsResult = mysqli_query($conn, $transactionsQuery);
                                $status_badges = [
                                    'success' => '<span class="px-2 py-1 text-xs font-medium bg-green-100 text-green-800 rounded-full">Hoàn thành</span>',
                                    'pending' => '<span class="px-2 py-1 text-xs font-medium bg-yellow-100 text-yellow-800 rounded-full">Đang xử lý</span>',
                                    'overdue' => '<span class="px-2 py-1 text-xs font-medium bg-red-100 text-red-800 rounded-full">Quá hạn</span>'
                                ];
                                $method_icons = [
                                    'bank_transfer' => '<i class="ri-bank-card-line text-primary"></i>',
                                    'cash' => '<i class="ri-money-dollar-circle-line text-green-600"></i>',
                                    'e_wallet' => '<i class="ri-smartphone-line text-orange-600"></i>',
                                    'credit_card' => '<i class="ri-bank-card-line text-primary"></i>'
                                ];
                                $method_names = [
                                    'bank_transfer' => 'Chuyển khoản',
                                    'cash' => 'Tiền mặt',
                                    'e_wallet' => 'Ví điện tử',
                                    'credit_card' => 'Thẻ tín dụng'
                                ];
                                while ($trans = mysqli_fetch_assoc($transactionsResult)):
                                    $amount_formatted = ($trans['type'] == 'income' ? '+' : '-') . '₫' . number_format($trans['amount'], 0, ',', '.');
                                    $type_badge = $trans['type'] == 'income' ? 
                                        '<span class="px-2 py-1 text-xs font-medium bg-green-100 text-green-800 rounded-full">Thu nhập</span>' :
                                        '<span class="px-2 py-1 text-xs font-medium bg-red-100 text-red-800 rounded-full">Chi phí</span>';
                                    $status_badge = $status_badges[$trans['status']] ?? '<span class="px-2 py-1 text-xs font-medium bg-gray-100 text-gray-800 rounded-full">Không xác định</span>';
                                    $performer = $trans['member_name'] ?? 'Hệ thống';
                                    $description = htmlspecialchars($trans['description'] ?? 'Không có mô tả');
                                    $method_icon = $method_icons[$trans['method']] ?? '<i class="ri-bank-card-line text-primary"></i>';
                                    $method_name = $method_names[$trans['method']] ?? 'Chuyển khoản';
                                ?>
                                    <tr>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?php echo date('d/m/Y H:i', strtotime($trans['payment_time'])); ?></td>
                                        <td class="px-6 py-4 whitespace-nowrap"><?php echo $type_badge; ?></td>
                                        <td class="px-6 py-4 text-sm text-gray-900"><?php echo $description; ?></td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-<?php echo $trans['type'] == 'income' ? 'green' : 'red'; ?>-600"><?php echo $amount_formatted; ?></td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500"><?php echo htmlspecialchars($performer); ?></td>
                                        <td class="px-6 py-4 whitespace-nowrap"><?php echo $status_badge; ?></td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                            <button class="text-primary hover:text-blue-700 mr-2 view-details"
                                                    data-id="<?php echo $trans['id']; ?>"
                                                    data-member-name="<?php echo htmlspecialchars($performer); ?>"
                                                    data-member-email="<?php echo htmlspecialchars($trans['member_email'] ?? ''); ?>"
                                                    data-amount="<?php echo $trans['amount']; ?>"
                                                    data-date="<?php echo date('d/m/Y H:i', strtotime($trans['payment_time'])); ?>"
                                                    data-method="<?php echo $method_name; ?>"
                                                    data-method-icon="<?php echo htmlspecialchars($method_icon); ?>"
                                                    data-status="<?php echo $trans['status']; ?>"
                                                    data-notes="<?php echo $description; ?>"
                                                    data-transaction-id="TXN<?php echo $trans['id']; ?>">
                                                <i class="ri-eye-line"></i>
                                            </button>

                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="px-6 py-3 bg-gray-50 border-t border-gray-200">
                    <div class="flex items-center justify-between">
                        <div class="text-sm text-gray-700">
                            Hiển thị <span class="font-medium">1</span> đến <span class="font-medium"><?php echo mysqli_num_rows($transactionsResult); ?></span> trong tổng số <span class="font-medium"><?php echo mysqli_num_rows(mysqli_query($conn, "SELECT id FROM `transaction` WHERE payment_time BETWEEN '$startDate 00:00:00' AND '$endDate 23:59:59'")); ?></span> giao dịch
                        </div>
                        <div class="flex space-x-2">
                            <button class="px-3 py-1 text-sm bg-gray-100 text-gray-600 rounded-button whitespace-nowrap">Trước</button>
                            <button class="px-3 py-1 text-sm bg-primary text-white rounded-button whitespace-nowrap">1</button>
                            <button class="px-3 py-1 text-sm bg-gray-100 text-gray-600 rounded-button whitespace-nowrap">2</button>
                            <button class="px-3 py-1 text-sm bg-gray-100 text-gray-600 rounded-button whitespace-nowrap">3</button>
                            <button class="px-3 py-1 text-sm bg-gray-100 text-gray-600 rounded-button whitespace-nowrap">Sau</button>
                        </div>
                    </div>
                </div>
            </div>
            <!-- View Modal -->
            <div id="transactionModal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden flex items-center justify-center">
                <div class="bg-white rounded-lg w-full max-w-2xl mx-4">
                    <div class="flex items-center justify-between px-6 py-4 border-b">
                        <h3 class="text-lg font-semibold text-gray-800">Chi tiết giao dịch</h3>
                        <button id="closeModal" class="text-gray-400 hover:text-gray-600">
                            <i class="ri-close-line text-xl"></i>
                        </button>
                    </div>
                    <div class="p-6">
                        <div class="space-y-6">
                            <div class="flex items-center">
                                <div class="w-10 h-10 bg-blue-500 rounded-full flex items-center justify-center mr-4">
                                    <span class="text-white text-sm font-medium member-initial"></span>
                                </div>
                                <div>
                                    <div class="text-sm font-medium text-gray-900 member-name"></div>
                                    <div class="text-sm text-gray-500 member-email"></div>
                                </div>
                            </div>
                            <div class="grid grid-cols-2 gap-6">
                                <div>
                                    <div class="text-sm text-gray-500 mb-1">Số tiền</div>
                                    <div class="text-base font-medium text-gray-900 transaction-amount"></div>
                                </div>
                                <div>
                                    <div class="text-sm text-gray-500 mb-1">Ngày giao dịch</div>
                                    <div class="text-base text-gray-900 transaction-date"></div>
                                </div>
                                <div>
                                    <div class="text-sm text-gray-500 mb-1">Phương thức thanh toán</div>
                                    <div class="flex items-center text-base text-gray-900">
                                        <span class="payment-method-icon mr-2"></span>
                                        <span class="payment-method"></span>
                                    </div>
                                </div>
                                <div>
                                    <div class="text-sm text-gray-500 mb-1">Mã giao dịch</div>
                                    <div class="text-base text-gray-900 transaction-id"></div>
                                </div>
                            </div>
                            <div>
                                <div class="text-sm text-gray-500 mb-1">Mô tả</div>
                                <div class="text-base text-gray-900 transaction-notes"></div>
                            </div>
                            <div>
                                <div class="text-sm text-gray-500 mb-1">Trạng thái</div>
                                <span class="px-2 py-1 text-xs font-medium transaction-status"></span>
                            </div>
                            <div class="flex justify-end">
                                <button id="closeModalButton" class="px-4 py-2 text-sm bg-primary text-white rounded-button hover:bg-blue-700">
                                    Đóng
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <script id="filterControls">
        document.addEventListener('DOMContentLoaded', function () {
            const timeFilterButtons = document.querySelectorAll('[id^="timeFilter-"]');
            const filterForm = document.getElementById('filterForm');
            const refreshButton = document.getElementById('refreshData');
            const timeFilterInput = document.getElementById('timeFilter');

            timeFilterButtons.forEach(button => {
                button.addEventListener('click', function () {
                    timeFilterButtons.forEach(btn => {
                        btn.classList.remove('bg-white', 'text-primary', 'shadow-sm');
                        btn.classList.add('text-gray-600');
                    });
                    this.classList.add('bg-white', 'text-primary', 'shadow-sm');
                    this.classList.remove('text-gray-600');
                    timeFilterInput.value = this.id.replace('timeFilter-', '');
                    filterForm.submit();
                });
            });

            refreshButton.addEventListener('click', function () {
                this.innerHTML = '<i class="ri-loader-4-line mr-2 animate-spin"></i>Đang tải...';
                filterForm.submit();
            });

            document.getElementById('exportPDF').addEventListener('click', function () {
                alert('Đang xuất báo cáo PDF...');
            });

            document.getElementById('exportExcel').addEventListener('click', function () {
                alert('Đang xuất báo cáo Excel...');
            });
        });
    </script>
    <script>
    document.addEventListener('DOMContentLoaded', function () {
        // Cash Flow Comparison Chart
        const cashFlowComparisonCtx = document.getElementById('cashFlowComparisonChart').getContext('2d');
        const cashFlowChart = new Chart(cashFlowComparisonCtx, {
            type: 'bar',
            data: {
                labels: <?php echo json_encode($comparisonLabels); ?>,
                datasets: [
                    {
                        label: 'Thu nhập',
                        data: <?php echo json_encode($incomeData); ?>,
                        backgroundColor: '#57b5e7',
                        borderColor: '#57b5e7',
                        borderWidth: 1,
                        borderRadius: 4
                    },
                    {
                        label: 'Chi phí',
                        data: <?php echo json_encode($expenseData); ?>,
                        backgroundColor: '#fc8d62',
                        borderColor: '#fc8d62',
                        borderWidth: 1,
                        borderRadius: 4
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    x: {
                        grid: { display: false },
                        title: { display: true, text: 'Ngày', color: '#6b7280' }
                    },
                    y: {
                        grid: { color: '#f3f4f6' },
                        title: { display: true, text: 'Số tiền (VND)', color: '#6b7280' },
                        ticks: {
                            callback: function(value) {
                                return (value / 1000000) + 'M';
                            }
                        }
                    }
                },
                plugins: {
                    legend: { position: 'top' },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                return context.dataset.label + ': ₫' + (context.parsed.y / 1000000).toFixed(1) + 'M';
                            }
                        }
                    }
                }
            }
        });

        // Cash Flow Distribution Chart
        const cashFlowDistributionCtx = document.getElementById('cashFlowDistributionChart').getContext('2d');
        const distributionChart = new Chart(cashFlowDistributionCtx, {
            type: 'pie',
            data: {
                labels: <?php echo json_encode($distributionLabels); ?>,
                datasets: [{
                    data: <?php echo json_encode($distributionData); ?>,
                    backgroundColor: <?php echo json_encode($distributionColors); ?>,
                    borderColor: '#ffffff',
                    borderWidth: 2
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                let total = <?php echo $totalDistribution; ?>;
                                let percentage = total > 0 ? (context.parsed / total * 100).toFixed(1) : 0;
                                return context.label + ': ₫' + (context.parsed / 1000000).toFixed(1) + 'M (' + percentage + '%)';
                            }
                        }
                    }
                }
            }
        });

        // Trend Analysis Chart
        const trendAnalysisCtx = document.getElementById('trendAnalysisChart').getContext('2d');
        const trendChart = new Chart(trendAnalysisCtx, {
            type: 'line',
            data: {
                labels: <?php echo json_encode($trendLabels); ?>,
                datasets: [
                    {
                        label: 'Thu nhập',
                        data: <?php echo json_encode($trendIncome); ?>,
                        borderColor: '#57b5e7',
                        backgroundColor: 'rgba(87, 181, 231, 0.1)',
                        fill: true,
                        tension: 0.4,
                        pointRadius: 0
                    },
                    {
                        label: 'Chi phí',
                        data: <?php echo json_encode($trendExpense); ?>,
                        borderColor: '#fc8d62',
                        backgroundColor: 'rgba(252, 141, 98, 0.1)',
                        fill: true,
                        tension: 0.4,
                        pointRadius: 0
                    },
                    {
                        label: 'Dòng tiền ròng',
                        data: <?php echo json_encode($trendNet); ?>,
                        borderColor: '#8dd3c7',
                        backgroundColor: 'rgba(141, 211, 199, 0.1)',
                        fill: false,
                        tension: 0.4,
                        pointRadius: 0
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    x: {
                        grid: { display: false },
                        title: { display: true, text: 'Tháng', color: '#6b7280' }
                    },
                    y: {
                        grid: { color: '#f3f4f6' },
                        title: { display: true, text: 'Số tiền (VND)', color: '#6b7280' },
                        ticks: {
                            callback: function(value) {
                                return (value / 1000000) + 'M';
                            }
                        }
                    }
                },
                plugins: {
                    legend: { position: 'top' },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                return context.dataset.label + ': ₫' + (context.parsed.y / 1000000).toFixed(1) + 'M';
                            }
                        }
                    }
                }
            }
        });

        // Update chart type toggle for Cash Flow Comparison Chart
        const chartTypeButtons = document.querySelectorAll('[id^="chartType-"]');
        chartTypeButtons.forEach(button => {
            button.addEventListener('click', function () {
                chartTypeButtons.forEach(btn => {
                    btn.classList.remove('bg-white', 'text-primary', 'shadow-sm');
                    btn.classList.add('text-gray-600');
                });
                this.classList.add('bg-white', 'text-primary', 'shadow-sm');
                this.classList.remove('text-gray-600');
                const type = this.id.includes('column') ? 'bar' : 'line';
                cashFlowChart.config.type = type;
                cashFlowChart.update();
            });
        });
    });
    </script>
    <script id="tableInteractions">
        document.addEventListener('DOMContentLoaded', function () {
            const searchInput = document.getElementById('searchInput');
            const typeFilter = document.getElementById('typeFilter');
            const sortHeaders = document.querySelectorAll('[data-sort]');
            const viewButtons = document.querySelectorAll('.view-details');
            const modal = document.getElementById('transactionModal');
            const closeModal = document.getElementById('closeModal');
            const closeModalButton = document.getElementById('closeModalButton');
            let sortDirection = 'asc';
            let currentSort = '';

            const statusClasses = {
                'success': 'bg-green-100 text-green-800',
                'pending': 'bg-yellow-100 text-yellow-800',
                'overdue': 'bg-red-100 text-red-800'
            };

            const statusText = {
                'success': 'Hoàn thành',
                'pending': 'Đang xử lý',
                'overdue': 'Quá hạn'
            };

            searchInput.addEventListener('input', function () {
                const searchTerm = this.value.toLowerCase();
                const rows = document.querySelectorAll('#transactionTableBody tr');
                rows.forEach(row => {
                    const text = row.textContent.toLowerCase();
                    row.style.display = text.includes(searchTerm) ? '' : 'none';
                });
            });

            typeFilter.addEventListener('change', function () {
                const filterValue = this.value;
                const rows = document.querySelectorAll('#transactionTableBody tr');
                rows.forEach(row => {
                    const typeCell = row.querySelector('td:nth-child(2) span');
                    const typeText = typeCell.textContent.toLowerCase();
                    if (filterValue === '' ||
                        (filterValue === 'income' && typeText.includes('thu nhập')) ||
                        (filterValue === 'expense' && typeText.includes('chi phí'))) {
                        row.style.display = '';
                    } else {
                        row.style.display = 'none';
                    }
                });
            });

            sortHeaders.forEach(header => {
                header.addEventListener('click', function () {
                    const sortBy = this.getAttribute('data-sort');
                    if (currentSort === sortBy) {
                        sortDirection = sortDirection === 'asc' ? 'desc' : 'asc';
                    } else {
                        sortDirection = 'asc';
                        currentSort = sortBy;
                    }
                    sortTable(sortBy, sortDirection);
                });
            });

            function sortTable(column, direction) {
                const tbody = document.getElementById('transactionTableBody');
                const rows = Array.from(tbody.querySelectorAll('tr'));
                rows.sort((a, b) => {
                    let aVal, bVal;
                    switch (column) {
                        case 'date':
                            aVal = new Date(a.cells[0].textContent.split(' ')[0].split('/').reverse().join('-'));
                            bVal = new Date(b.cells[0].textContent.split(' ')[0].split('/').reverse().join('-'));
                            break;
                        case 'type':
                            aVal = a.cells[1].textContent;
                            bVal = b.cells[1].textContent;
                            break;
                        case 'amount':
                            aVal = parseFloat(a.cells[3].textContent.replace(/[^\d.-]/g, ''));
                            bVal = parseFloat(b.cells[3].textContent.replace(/[^\d.-]/g, ''));
                            break;
                        default:
                            aVal = a.cells[0].textContent;
                            bVal = b.cells[0].textContent;
                    }
                    return direction === 'asc' ? (aVal > bVal ? 1 : -1) : (aVal < bVal ? 1 : -1);
                });
                rows.forEach(row => tbody.appendChild(row));
            }

            function showViewModal(data) {
                modal.querySelector('.member-initial').textContent = data.memberName.charAt(0).toUpperCase();
                modal.querySelector('.member-name').textContent = data.memberName;
                modal.querySelector('.member-email').textContent = data.memberEmail || 'Hệ thống';
                modal.querySelector('.transaction-amount').textContent = (data.amount >= 0 ? '+' : '-') + '₫' + parseInt(data.amount).toLocaleString('vi-VN');
                modal.querySelector('.transaction-date').textContent = data.date;
                modal.querySelector('.payment-method-icon').innerHTML = data.methodIcon;
                modal.querySelector('.payment-method').textContent = data.method;
                modal.querySelector('.transaction-id').textContent = data.transactionId;
                modal.querySelector('.transaction-notes').textContent = data.notes || 'Không có mô tả';
                const statusSpan = modal.querySelector('.transaction-status');
                statusSpan.textContent = statusText[data.status] || 'Không xác định';
                statusSpan.className = `px-2 py-1 text-xs font-medium ${statusClasses[data.status] || 'bg-gray-100 text-gray-800'} rounded-full`;
                modal.classList.remove('hidden');
                document.body.style.overflow = 'hidden';
            }

            function hideViewModal() {
                modal.classList.add('hidden');
                document.body.style.overflow = '';
            }

            viewButtons.forEach(button => {
                button.addEventListener('click', function () {
                    const data = {
                        id: this.dataset.id,
                        memberName: this.dataset.memberName,
                        memberEmail: this.dataset.memberEmail,
                        amount: this.dataset.amount,
                        date: this.dataset.date,
                        method: this.dataset.method,
                        methodIcon: this.dataset.methodIcon,
                        status: this.dataset.status,
                        notes: this.dataset.notes,
                        transactionId: this.dataset.transactionId
                    };
                    showViewModal(data);
                });
            });

            closeModal.addEventListener('click', hideViewModal);
            closeModalButton.addEventListener('click', hideViewModal);
            modal.addEventListener('click', function (e) {
                if (e.target === modal) {
                    hideViewModal();
                }
            });

            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape') {
                    hideViewModal();
                }
            });
        });
    </script>
    <script id="sidebarToggle">
        document.addEventListener('DOMContentLoaded', function () {
            const menuButton = document.getElementById('menuButton');
            const closeSidebar = document.getElementById('closeSidebar');
            const sidebar = document.getElementById('sidebar');
            const overlay = document.getElementById('overlay');
            function openSidebar() {
                sidebar.classList.remove('-translate-x-full');
                overlay.classList.remove('hidden');
            }
            function closeSidebarFunc() {
                sidebar.classList.add('-translate-x-full');
                overlay.classList.add('hidden');
            }
            menuButton.addEventListener('click', openSidebar);
            closeSidebar.addEventListener('click', closeSidebarFunc);
            overlay.addEventListener('click', closeSidebarFunc);
        });
    </script>
</body>
</html>