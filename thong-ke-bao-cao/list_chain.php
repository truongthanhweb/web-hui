<?php
require_once '../includes/db.php'; // Kết nối database

// Lấy filter từ GET (nếu có)
$searchName = isset($_GET['search']) ? mysqli_real_escape_string($conn, $_GET['search']) : '';
$fromDate = isset($_GET['from']) ? mysqli_real_escape_string($conn, $_GET['from']) : '2024-01-01';
$toDate = isset($_GET['to']) ? mysqli_real_escape_string($conn, $_GET['to']) : date('Y-m-d');
$statusFilter = isset($_GET['status']) ? mysqli_real_escape_string($conn, $_GET['status']) : 'all';

// Xử lý export Excel (nếu request)
if (isset($_GET['export']) && $_GET['export'] == 'excel') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=dan_sach_da_hot.csv');
    $output = fopen('php://output', 'w');
    fputcsv($output, ['Mã giao dịch', 'Tên người hốt', 'Email', 'Số tiền hốt', 'Ngày hốt', 'Phương thức', 'Trạng thái']);

    $exportQuery = "SELECT hd.id, m.name, m.email, SUM(hd.amount) as total_amount, MAX(hd.draw_date) as latest_draw_date, t.method, hd.status
                    FROM hui_draw hd
                    LEFT JOIN members m ON hd.member_id = m.id
                    LEFT JOIN transaction t ON hd.member_id = t.member_id AND hd.hui_id = t.hui_id AND t.type = 'income'
                    WHERE hd.draw_date BETWEEN '$fromDate 00:00:00' AND '$toDate 23:59:59'";
    if ($searchName) {
        $exportQuery .= " AND m.name LIKE '%$searchName%'";
    }
    if ($statusFilter != 'all') {
        $exportQuery .= " AND hd.status = '$statusFilter'";
    }
    $exportQuery .= " GROUP BY m.id, m.name, m.email, t.method, hd.status";
    $exportResult = mysqli_query($conn, $exportQuery);
    while ($row = mysqli_fetch_assoc($exportResult)) {
        fputcsv($output, [
            'TXN-' . $row['id'],
            $row['name'],
            $row['email'] ?? 'N/A',
            number_format($row['total_amount'], 0, ',', '.') . ' VND',
            date('d/m/Y', strtotime($row['latest_draw_date'])),
            $row['method'] ?? 'N/A',
            $row['status']
        ]);
    }
    fclose($output);
    exit;
}

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 10;
$offset = ($page - 1) * $limit;

// Query tổng số (đếm số thành viên duy nhất)
$totalQuery = "SELECT COUNT(DISTINCT m.id) as total 
               FROM hui_draw hd
               LEFT JOIN members m ON hd.member_id = m.id
               WHERE hd.draw_date BETWEEN '$fromDate 00:00:00' AND '$toDate 23:59:59'";
if ($searchName) {
    $totalQuery .= " AND m.name LIKE '%$searchName%'";
}
if ($statusFilter != 'all') {
    $totalQuery .= " AND hd.status = '$statusFilter'";
}
$totalResult = mysqli_query($conn, $totalQuery);
$totalRows = mysqli_fetch_assoc($totalResult)['total'];
$totalPages = ceil($totalRows / $limit);

// Query dữ liệu (mỗi thành viên chỉ xuất hiện một lần)
$query = "SELECT hd.id, m.name, m.email, SUM(hd.amount) as total_amount, MAX(hd.draw_date) as latest_draw_date, t.method, hd.status
          FROM hui_draw hd
          LEFT JOIN members m ON hd.member_id = m.id
          LEFT JOIN transaction t ON hd.member_id = t.member_id AND hd.hui_id = t.hui_id AND t.type = 'income'
          WHERE hd.draw_date BETWEEN '$fromDate 00:00:00' AND '$toDate 23:59:59'";
if ($searchName) {
    $query .= " AND m.name LIKE '%$searchName%'";
}
if ($statusFilter != 'all') {
    $query .= " AND hd.status = '$statusFilter'";
}
$query .= " GROUP BY m.id, m.name, m.email, t.method, hd.status
           ORDER BY latest_draw_date DESC LIMIT $limit OFFSET $offset";
$result = mysqli_query($conn, $query);

// Map method và status
$method_map = [
    'bank_transfer' => 'Chuyển khoản',
    'e_wallet' => 'Ví điện tử',
    'credit_card' => 'Thẻ tín dụng',
    'cash' => 'Tiền mặt'
];
$status_map = [
    'paid' => ['label' => 'Đã thanh toán', 'class' => 'bg-green-100 text-green-800'],
    'pending' => ['label' => 'Chưa thanh toán', 'class' => 'bg-yellow-100 text-yellow-800'],
    'overdue' => ['label' => 'Quá hạn', 'class' => 'bg-red-100 text-red-800']
];
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Danh sách đã hốt</title>
    <script src="https://cdn.tailwindcss.com/3.4.16"></script>
    <script>tailwind.config = { theme: { extend: { colors: { primary: '#1976D2', secondary: '#607D8B' }, borderRadius: { 'none': '0px', 'sm': '4px', DEFAULT: '8px', 'md': '12px', 'lg': '16px', 'xl': '20px', '2xl': '24px', '3xl': '32px', 'full': '9999px', 'button': '8px' } } } }</script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/remixicon/4.6.0/remixicon.min.css">
    <style>
        :where([class^="ri-"])::before {
            content: "\f3c2";
        }
    </style>
</head>
<body class="bg-gray-50 min-h-screen overflow-x-hidden flex">
    <!-- Sidebar -->
    <?php
    $current_page = 'Danh Sách Đã Hốt';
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
                        <h1 class="text-2xl font-bold text-gray-800">Danh sách đã hốt</h1>
                        <nav class="flex items-center space-x-2 text-sm text-gray-600 mt-1">
                            <a href="../index.php" class="hover:text-primary">Dashboard</a>
                            <i class="ri-arrow-right-s-line text-gray-400"></i>
                            <span class="text-gray-900">Danh sách đã hốt</span>
                        </nav>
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
        <!-- Filter & Search Section -->
        <div class="p-6">
            <form method="GET" class="bg-white rounded-lg shadow-sm p-6 mb-6">
                <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                    <div class="flex flex-col sm:flex-row gap-4 flex-1">
                        <div class="relative flex-1 max-w-md">
                            <input type="text" name="search" value="<?php echo htmlspecialchars($searchName); ?>" placeholder="Tìm kiếm theo tên..."
                                class="w-full pl-10 pr-4 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary focus:border-transparent">
                            <div class="absolute inset-y-0 left-0 pl-3 flex items-center">
                                <i class="ri-search-line text-gray-400"></i>
                            </div>
                        </div>
                        <div class="relative">
                            <select name="status" class="w-full sm:w-48 px-4 py-2 text-sm border border-gray-300 rounded-lg bg-white focus:ring-2 focus:ring-primary focus:border-transparent">
                                <option value="all" <?php echo $statusFilter == 'all' ? 'selected' : ''; ?>>Tất cả trạng thái</option>
                                <option value="paid" <?php echo $statusFilter == 'paid' ? 'selected' : ''; ?>>Đã thanh toán</option>
                                <option value="pending" <?php echo $statusFilter == 'pending' ? 'selected' : ''; ?>>Chưa thanh toán</option>
                                <option value="overdue" <?php echo $statusFilter == 'overdue' ? 'selected' : ''; ?>>Quá hạn</option>
                            </select>
                        </div>
                        <div class="flex gap-2">
                            <input type="date" name="from" value="<?php echo $fromDate; ?>"
                                class="px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary focus:border-transparent">
                            <span class="flex items-center text-gray-500">đến</span>
                            <input type="date" name="to" value="<?php echo $toDate; ?>"
                                class="px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary focus:border-transparent">
                        </div>
                    </div>
                    <div class="flex gap-3">
                        <button type="submit" class="px-4 py-2 bg-gray-100 text-gray-700 rounded-button text-sm hover:bg-gray-200 whitespace-nowrap">
                            <i class="ri-refresh-line mr-2"></i>Làm mới
                        </button>
                        <button type="submit" name="export" value="excel" class="px-4 py-2 bg-primary text-white rounded-button text-sm hover:bg-blue-700 whitespace-nowrap">
                            <i class="ri-download-line mr-2"></i>Xuất Excel
                        </button>
                    </div>
                </div>
            </form>
            <!-- Data Table -->
            <div class="bg-white rounded-lg shadow-sm">
                <div class="px-6 py-4 border-b border-gray-200">
                    <div class="flex items-center justify-between">
                        <h3 class="text-lg font-semibold text-gray-800">Danh sách người đã hốt hụi</h3>
                        <div class="text-sm text-gray-600">
                            Tổng: <span class="font-medium text-gray-900"><?php echo $totalRows; ?> người</span>
                        </div>
                    </div>
                </div>
                <div class="overflow-x-auto">
                    <div class="min-w-[1000px]">
                        <table class="w-full table-auto">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Tên người hốt</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Số tiền hốt</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Ngày hốt</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Phương thức</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Trạng thái</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Thao tác</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200" id="tableBody">
                                <?php if (mysqli_num_rows($result) > 0): ?>
                                    <?php while ($row = mysqli_fetch_assoc($result)): ?>
                                        <tr>
                                            <td class="px-6 py-4 whitespace-nowrap">
                                                <div class="flex items-center">
                                                    <div class="w-10 h-10 bg-blue-500 rounded-full flex items-center justify-center mr-3">
                                                        <span class="text-white text-sm font-medium"><?php echo strtoupper(substr($row['name'], 0, 1)); ?></span>
                                                    </div>
                                                    <div>
                                                        <div class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($row['name']); ?></div>
                                                        <div class="text-sm text-gray-500"><?php echo htmlspecialchars($row['email'] ?? 'N/A'); ?></div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">₫<?php echo number_format($row['total_amount'], 0, ',', '.'); ?></td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500"><?php echo date('d/m/Y', strtotime($row['latest_draw_date'])); ?></td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500"><?php echo $method_map[$row['method']] ?? 'N/A'; ?></td>
                                            <td class="px-6 py-4 whitespace-nowrap">
                                                <span class="px-2 py-1 text-xs font-medium rounded-full <?php echo $status_map[$row['status']]['class'] ?? 'bg-gray-100 text-gray-800'; ?>">
                                                    <?php echo $status_map[$row['status']]['label'] ?? 'Không xác định'; ?>
                                                </span>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                                <div class="flex space-x-2">
                                                    <a href="./view_chain.php?id=<?php echo $row['id']; ?>" class="w-8 h-8 flex items-center justify-center text-primary hover:bg-blue-50 rounded" title="Xem chi tiết">
                                                        <i class="ri-eye-line"></i>
                                                    </a>
                                                    <button class="w-8 h-8 flex items-center justify-center text-gray-600 hover:bg-gray-50 rounded" title="Chỉnh sửa">
                                                        <i class="ri-edit-line"></i>
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="6" class="px-6 py-4 text-center text-sm text-gray-500">Không có dữ liệu</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <!-- Pagination -->
                <div class="px-6 py-4 bg-gray-50 border-t border-gray-200">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                        <div class="text-sm text-gray-700">
                            Hiển thị <span class="font-medium"><?php echo $offset + 1; ?></span> đến <span class="font-medium"><?php echo min($offset + $limit, $totalRows); ?></span> trong tổng số <span class="font-medium"><?php echo $totalRows; ?></span> kết quả
                        </div>
                        <div class="flex items-center space-x-2">
                            <select name="limit" onchange="this.form.submit()" class="px-3 py-1 text-sm border border-gray-300 rounded-button bg-white">
                                <option value="10" <?php echo $limit == 10 ? 'selected' : ''; ?>>10 / trang</option>
                                <option value="25" <?php echo $limit == 25 ? 'selected' : ''; ?>>25 / trang</option>
                                <option value="50" <?php echo $limit == 50 ? 'selected' : ''; ?>>50 / trang</option>
                                <option value="100" <?php echo $limit == 100 ? 'selected' : ''; ?>>100 / trang</option>
                            </select>
                            <div class="flex space-x-1">
                                <?php if ($page > 1): ?>
                                    <a href="?page=<?php echo $page - 1; ?>&limit=<?php echo $limit; ?>&search=<?php echo urlencode($searchName); ?>&from=<?php echo $fromDate; ?>&to=<?php echo $toDate; ?>&status=<?php echo $statusFilter; ?>" class="px-3 py-1 text-sm bg-gray-100 text-gray-600 rounded-button hover:bg-gray-200">
                                        <i class="ri-arrow-left-s-line mr-1"></i>Trước
                                    </a>
                                <?php endif; ?>
                                <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                                    <a href="?page=<?php echo $i; ?>&limit=<?php echo $limit; ?>&search=<?php echo urlencode($searchName); ?>&from=<?php echo $fromDate; ?>&to=<?php echo $toDate; ?>&status=<?php echo $statusFilter; ?>" class="px-3 py-1 text-sm <?php echo $i == $page ? 'bg-primary text-white' : 'bg-gray-100 text-gray-600 hover:bg-gray-200'; ?> rounded-button"><?php echo $i; ?></a>
                                <?php endfor; ?>
                                <?php if ($page < $totalPages): ?>
                                    <a href="?page=<?php echo $page + 1; ?>&limit=<?php echo $limit; ?>&search=<?php echo urlencode($searchName); ?>&from=<?php echo $fromDate; ?>&to=<?php echo $toDate; ?>&status=<?php echo $statusFilter; ?>" class="px-3 py-1 text-sm bg-gray-100 text-gray-600 rounded-button hover:bg-gray-200">
                                        Sau<i class="ri-arrow-right-s-line ml-1"></i>
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <script id="filterAndSearch">
        document.addEventListener('DOMContentLoaded', function () {
            const searchInput = document.getElementById('searchInput');
            const dateFrom = document.getElementById('dateFrom');
            const dateTo = document.getElementById('dateTo');

            // Client-side filtering (for responsiveness, server-side filtering is handled by form submission)
            searchInput.addEventListener('input', function () {
                const searchTerm = this.value.toLowerCase();
                const rows = document.querySelectorAll('#tableBody tr');
                rows.forEach(row => {
                    const name = row.querySelector('.text-sm.font-medium.text-gray-900').textContent.toLowerCase();
                    const email = row.querySelector('.text-sm.text-gray-500').textContent.toLowerCase();
                    row.style.display = (name.includes(searchTerm) || email.includes(searchTerm)) ? '' : 'none';
                });
            });

            // Submit form on date change
            dateFrom.addEventListener('change', function () {
                this.form.submit();
            });
            dateTo.addEventListener('change', function () {
                this.form.submit();
            });
        });
    </script>
</body>
</html>
