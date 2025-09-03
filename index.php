<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Thống Kê</title>
    <script src="https://cdn.tailwindcss.com/3.4.16"></script>
    <script>tailwind.config = { theme: { extend: { colors: { primary: '#1976D2', secondary: '#607D8B' }, borderRadius: { 'none': '0px', 'sm': '4px', DEFAULT: '8px', 'md': '12px', 'lg': '16px', 'xl': '20px', '2xl': '24px', '3xl': '32px', 'full': '9999px', 'button': '8px' } } } }</script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/remixicon/4.6.0/remixicon.min.css">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/echarts/5.5.0/echarts.min.js"></script>
    <style>
        :where([class^="ri-"])::before {
            content: "\f3c2";
        }
    </style>
</head>

<body class="bg-gray-50 min-h-screen overflow-x-hidden flex">
    <?php
    $current_page = 'Trang Chính';
    include("./includes/sidebar.php");

    // Kết nối database
    $dsn = 'mysql:host=localhost;dbname=122-cn-tran-quoc-toan;charset=utf8';
    $username = 'root';
    $password = '';
    try {
        $pdo = new PDO($dsn, $username, $password);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    } catch (PDOException $e) {
        die("Kết nối database thất bại: " . $e->getMessage());
    }

    // Lấy dữ liệu cho thẻ thống kê
    // Tổng doanh thu
    $stmt = $pdo->query("SELECT SUM(amount) as total_revenue FROM transaction WHERE type = 'income' AND status = 'success'");
    $total_revenue = $stmt->fetch(PDO::FETCH_ASSOC)['total_revenue'] ?? 0;

    // Số người đã đóng
    $stmt = $pdo->query("SELECT COUNT(DISTINCT member_id) as paid_members FROM transaction WHERE status = 'success'");
    $paid_members = $stmt->fetch(PDO::FETCH_ASSOC)['paid_members'] ?? 0;

    // Số tiền còn thiếu
    $stmt = $pdo->query("SELECT SUM(amount) as overdue_amount FROM transaction WHERE status = 'overdue'");
    $overdue_amount = $stmt->fetch(PDO::FETCH_ASSOC)['overdue_amount'] ?? 0;

    // Tỷ lệ hoàn thành
    $stmt = $pdo->query("SELECT COUNT(*) as total_transactions, SUM(CASE WHEN status = 'success' THEN 1 ELSE 0 END) as success_transactions FROM transaction");
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    $completion_rate = ($result['total_transactions'] > 0) ? ($result['success_transactions'] / $result['total_transactions'] * 100) : 0;

    // Dữ liệu cho biểu đồ dòng tiền (7 tuần gần nhất)
    $stmt = $pdo->prepare("
        SELECT DATE_FORMAT(payment_time, '%Y-%m-%d') as week_start, SUM(amount) as total
        FROM transaction
        WHERE type = 'income' AND status = 'success'
        GROUP BY WEEK(payment_time)
        ORDER BY week_start DESC
        LIMIT 7
    ");
    $stmt->execute();
    $cash_flow_data = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $cash_flow_values = array_map(function($row) { return $row['total']; }, $cash_flow_data);
    $cash_flow_labels = array_map(function($row) { return $row['week_start']; }, $cash_flow_data);

    // Dữ liệu cho biểu đồ trạng thái thanh toán
    $stmt = $pdo->query("
        SELECT status, COUNT(*) as count
        FROM transaction
        GROUP BY status
    ");
    $payment_status_data = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $payment_status = [
        'success' => 0,
        'pending' => 0,
        'overdue' => 0
    ];
    foreach ($payment_status_data as $row) {
        $payment_status[$row['status']] = $row['count'];
    }

    // Lấy dữ liệu lịch sử giao dịch
    $stmt = $pdo->query("
        SELECT t.id, m.name, t.amount, t.payment_time, t.method, t.status
        FROM transaction t
        JOIN members m ON t.member_id = m.id
        ORDER BY t.payment_time DESC
        LIMIT 10
    ");
    $transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Lấy dữ liệu danh sách đã hốt
    $stmt = $pdo->query("
        SELECT h.id, m.name, h.amount, h.draw_date, h.status
        FROM hui_draw h
        JOIN members m ON h.member_id = m.id
        ORDER BY h.draw_date DESC
        LIMIT 5
    ");
    $hui_draws = $stmt->fetchAll(PDO::FETCH_ASSOC);
    ?>
    <!-- Overlay -->
    <div id="overlay" class="fixed inset-0 bg-black bg-opacity-50 z-40 hidden lg:hidden"></div>
    <!-- Main Content -->
    <div class="lg:pl-64 min-h-screen w-full">
        <?php include("./includes/header.php"); ?>
        <!-- Stats Cards -->
        <div class="p-6">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-6 mb-8">
                <div class="bg-white rounded-lg shadow-sm p-6 border-l-4 border-primary">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm font-medium text-gray-600">Tổng doanh thu</p>
                            <p class="text-2xl font-bold text-gray-900">₫<?php echo number_format($total_revenue, 0, ',', '.'); ?></p>
                            <p class="text-sm text-green-600 mt-1">+12.5% từ tháng trước</p>
                        </div>
                        <div class="w-12 h-12 bg-primary bg-opacity-10 rounded-lg flex items-center justify-center">
                            <i class="ri-money-dollar-circle-line text-primary text-xl"></i>
                        </div>
                    </div>
                </div>
                <div class="bg-white rounded-lg shadow-sm p-6 border-l-4 border-green-500">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm font-medium text-gray-600">Số người đã đóng</p>
                            <p class="text-2xl font-bold text-gray-900"><?php echo $paid_members; ?></p>
                            <p class="text-sm text-green-600 mt-1">+8.2% từ tuần trước</p>
                        </div>
                        <div class="w-12 h-12 bg-green-100 rounded-lg flex items-center justify-center">
                            <i class="ri-user-check-line text-green-600 text-xl"></i>
                        </div>
                    </div>
                </div>
                <div class="bg-white rounded-lg shadow-sm p-6 border-l-4 border-orange-500">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm font-medium text-gray-600">Số tiền còn thiếu</p>
                            <p class="text-2xl font-bold text-gray-900">₫<?php echo number_format($overdue_amount, 0, ',', '.'); ?></p>
                            <p class="text-sm text-red-600 mt-1">-5.1% từ tháng trước</p>
                        </div>
                        <div class="w-12 h-12 bg-orange-100 rounded-lg flex items-center justify-center">
                            <i class="ri-error-warning-line text-orange-600 text-xl"></i>
                        </div>
                    </div>
                </div>
                <div class="bg-white rounded-lg shadow-sm p-6 border-l-4 border-purple-500">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm font-medium text-gray-600">Tỷ lệ hoàn thành</p>
                            <p class="text-2xl font-bold text-gray-900"><?php echo number_format($completion_rate, 1); ?>%</p>
                            <p class="text-sm text-green-600 mt-1">+3.4% từ tháng trước</p>
                        </div>
                        <div class="w-12 h-12 bg-purple-100 rounded-lg flex items-center justify-center">
                            <i class="ri-pie-chart-line text-purple-600 text-xl"></i>
                        </div>
                    </div>
                </div>
            </div>
            <!-- Charts -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-8">
                <div class="bg-white rounded-lg shadow-sm p-6">
                    <h2 class="text-lg font-semibold text-gray-800 mb-4">Dòng tiền</h2>
                    <div id="cashFlowChart" class="w-full h-80"></div>
                </div>
                <div class="bg-white rounded-lg shadow-sm p-6">
                    <h2 class="text-lg font-semibold text-gray-800 mb-4">Trạng thái thanh toán</h2>
                    <div id="paymentStatusChart" class="w-full h-80"></div>
                </div>
            </div>
            <!-- Transaction Table -->
            <div class="bg-white rounded-lg shadow-sm">
                <div class="px-6 py-4 border-b border-gray-200">
                    <h2 class="text-lg font-semibold text-gray-800">Lịch sử đóng tiền</h2>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full">
                        <thead>
                            <tr class="bg-gray-50">
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Tên</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Số tiền</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Thời gian</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Phương thức</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Trạng thái</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Thao tác</th>
                            </tr>
                        </thead>
                        <tbody id="tableBody">
                            <?php foreach ($transactions as $transaction): ?>
                            <tr>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="flex items-center">
                                        <div class="w-8 h-8 bg-gray-100 rounded-full flex items-center justify-center mr-3">
                                            <i class="ri-user-line text-gray-500"></i>
                                        </div>
                                        <div class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($transaction['name']); ?></div>
                                    </div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-600">₫<?php echo number_format($transaction['amount'], 0, ',', '.'); ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-600"><?php echo date('d/m/Y H:i', strtotime($transaction['payment_time'])); ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-600">
                                    <?php
                                    $methods = [
                                        'bank_transfer' => 'Chuyển khoản',
                                        'e_wallet' => 'Ví điện tử',
                                        'credit_card' => 'Thẻ tín dụng'
                                    ];
                                    echo $methods[$transaction['method']] ?? $transaction['method'];
                                    ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <?php
                                    $status_classes = [
                                        'success' => 'bg-green-100 text-green-800',
                                        'pending' => 'bg-yellow-100 text-yellow-800',
                                        'overdue' => 'bg-red-100 text-red-800'
                                    ];
                                    $status_texts = [
                                        'success' => 'Thành công',
                                        'pending' => 'Đang xử lý',
                                        'overdue' => 'Quá hạn'
                                    ];
                                    ?>
                                    <span class="px-3 py-1 text-xs font-medium rounded-full <?php echo $status_classes[$transaction['status']] ?? ''; ?>">
                                        <?php echo $status_texts[$transaction['status']] ?? $transaction['status']; ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm">
                                    <button onclick="viewTransaction(<?php echo $transaction['id']; ?>)" class="text-primary hover:underline">Xem</button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <!-- Hui Draw Table -->
            <div class="bg-white rounded-lg shadow-sm mt-8">
                <div class="px-6 py-4 border-b border-gray-200">
                    <h2 class="text-lg font-semibold text-gray-800">Danh sách đã hốt</h2>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full">
                        <thead>
                            <tr class="bg-gray-50">
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Tên</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Số tiền</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Ngày hốt</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Trạng thái</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Thao tác</th>
                            </tr>
                        </thead>
                        <tbody id="huiDrawTableBody">
                            <?php foreach ($hui_draws as $draw): ?>
                            <tr>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="flex items-center">
                                        <div class="w-8 h-8 bg-gray-100 rounded-full flex items-center justify-center mr-3">
                                            <i class="ri-user-line text-gray-500"></i>
                                        </div>
                                        <div class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($draw['name']); ?></div>
                                    </div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-600">₫<?php echo number_format($draw['amount'], 0, ',', '.'); ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-600"><?php echo date('d/m/Y', strtotime($draw['draw_date'])); ?></td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <?php
                                    $status_classes = [
                                        'paid' => 'bg-green-100 text-green-800',
                                        'pending' => 'bg-yellow-100 text-yellow-800',
                                        'overdue' => 'bg-red-100 text-red-800'
                                    ];
                                    $status_texts = [
                                        'paid' => 'Đã thanh toán',
                                        'pending' => 'Chờ thanh toán',
                                        'overdue' => 'Quá hạn'
                                    ];
                                    ?>
                                    <span class="px-3 py-1 text-xs font-medium rounded-full <?php echo $status_classes[$draw['status']] ?? ''; ?>">
                                        <?php echo $status_texts[$draw['status']] ?? $draw['status']; ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm">
                                    <a href="./thong-ke-bao-cao/view_chain.php?id=<?php echo $draw['id']; ?>" class="text-primary hover:underline">Xem</a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
    <script id="cashFlowChart">
        document.addEventListener('DOMContentLoaded', function () {
            const chartDom = document.getElementById('cashFlowChart');
            const myChart = echarts.init(chartDom);
            const option = {
                animation: false,
                grid: {
                    top: 40,
                    left: 50,
                    right: 20,
                    bottom: 30
                },
                xAxis: {
                    type: 'category',
                    data: <?php echo json_encode($cash_flow_labels); ?>,
                    axisLine: {
                        lineStyle: {
                            color: '#d1d5db'
                        }
                    },
                    axisTick: {
                        show: false
                    },
                    axisLabel: {
                        color: '#6b7280',
                        formatter: function (value) {
                            return value.split('-').reverse().join('/');
                        }
                    }
                },
                yAxis: {
                    type: 'value',
                    axisLine: {
                        show: false
                    },
                    axisTick: {
                        show: false
                    },
                    axisLabel: {
                        color: '#6b7280',
                        formatter: function (value) {
                            return value / 1000000 + 'M';
                        }
                    },
                    splitLine: {
                        lineStyle: {
                            color: '#f3f4f6'
                        }
                    }
                },
                series: [{
                    data: <?php echo json_encode($cash_flow_values); ?>,
                    type: 'line',
                    smooth: true,
                    showSymbol: false,
                    lineStyle: {
                        color: 'rgba(87, 181, 231, 1)',
                        width: 3
                    },
                    areaStyle: {
                        color: {
                            type: 'linear',
                            x: 0,
                            y: 0,
                            x2: 0,
                            y2: 1,
                            colorStops: [{
                                offset: 0,
                                color: 'rgba(87, 181, 231, 0.1)'
                            }, {
                                offset: 1,
                                color: 'rgba(87, 181, 231, 0.01)'
                            }]
                        }
                    }
                }],
                tooltip: {
                    trigger: 'axis',
                    backgroundColor: 'rgba(255, 255, 255, 0.9)',
                    borderColor: '#e5e7eb',
                    textStyle: {
                        color: '#1f2937'
                    },
                    formatter: function (params) {
                        return params[0].name + '<br/>Doanh thu: ₫' + (params[0].value / 1000000).toFixed(1) + 'M';
                    }
                }
            };
            myChart.setOption(option);
            window.addEventListener('resize', function () {
                myChart.resize();
            });
        });
    </script>
    <script id="paymentStatusChart">
        document.addEventListener('DOMContentLoaded', function () {
            const chartDom = document.getElementById('paymentStatusChart');
            const myChart = echarts.init(chartDom);
            const option = {
                animation: false,
                grid: {
                    top: 0,
                    left: 0,
                    right: 0,
                    bottom: 0,
                    containLabel: true
                },
                series: [{
                    type: 'pie',
                    radius: ['40%', '70%'],
                    center: ['50%', '50%'],
                    data: [
                        { value: <?php echo $payment_status['success']; ?>, name: 'Đã thanh toán', itemStyle: { color: 'rgba(87, 181, 231, 1)', borderRadius: 4 } },
                        { value: <?php echo $payment_status['pending']; ?>, name: 'Chờ thanh toán', itemStyle: { color: 'rgba(251, 191, 114, 1)', borderRadius: 4 } },
                        { value: <?php echo $payment_status['overdue']; ?>, name: 'Quá hạn', itemStyle: { color: 'rgba(252, 141, 98, 1)', borderRadius: 4 } }
                    ],
                    emphasis: {
                        itemStyle: {
                            shadowBlur: 10,
                            shadowOffsetX: 0,
                            shadowColor: 'rgba(0, 0, 0, 0.5)'
                        }
                    },
                    label: {
                        show: true,
                        position: 'outside',
                        formatter: '{b}: {c} người',
                        color: '#1f2937'
                    },
                    labelLine: {
                        show: true
                    }
                }],
                tooltip: {
                    trigger: 'item',
                    backgroundColor: 'rgba(255, 255, 255, 0.9)',
                    borderColor: '#e5e7eb',
                    textStyle: {
                        color: '#1f2937'
                    },
                    formatter: '{b}: {c} người ({d}%)'
                }
            };
            myChart.setOption(option);
            window.addEventListener('resize', function () {
                myChart.resize();
            });
        });
    </script>
    <script id="transactionModal">
        document.addEventListener('DOMContentLoaded', function () {
            const modal = document.getElementById('transactionModal');
            const closeModal = document.getElementById('closeModal');
            closeModal.addEventListener('click', function () {
                modal.classList.add('hidden');
            });
            modal.addEventListener('click', function (event) {
                if (event.target === modal) {
                    modal.classList.add('hidden');
                }
            });
            window.viewTransaction = function (transactionId) {
                // Lấy chi tiết giao dịch từ database
                <?php
                $stmt = $pdo->prepare("
                    SELECT t.id, m.name, t.amount, t.payment_time, t.method, t.status
                    FROM transaction t
                    JOIN members m ON t.member_id = m.id
                    WHERE t.id = ?
                ");
                ?>
                // Đây là ví dụ, bạn cần thêm logic để hiển thị modal với dữ liệu
                alert('Xem chi tiết giao dịch ID: ' + transactionId);
                modal.classList.remove('hidden');
            };
        });
    </script>
</body>
</html>