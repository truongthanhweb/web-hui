<?php
require_once '../includes/db.php'; // Kết nối database

// Lấy filter từ GET (nếu có)
$searchName = isset($_GET['search']) ? mysqli_real_escape_string($conn, $_GET['search']) : '';
$fromDate = isset($_GET['from']) ? mysqli_real_escape_string($conn, $_GET['from']) : '2024-01-01';
$toDate = isset($_GET['to']) ? mysqli_real_escape_string($conn, $_GET['to']) : date('Y-m-d');
$statusFilter = isset($_GET['status']) ? mysqli_real_escape_string($conn, $_GET['status']) : 'all';

// Xử lý export Excel (nếu request)
if (isset($_GET['export']) && $_GET['export'] == 'excel') {
    // Tạo file Excel đơn giản (sử dụng CSV để dễ)
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=lich_su_dong_tien.csv');
    $output = fopen('php://output', 'w');
    fputcsv($output, ['Ma giao dich', 'Nguoi dong', 'Email', 'So tien', 'Thoi gian', 'Phuong thuc', 'Trang thai', 'Ghi chu']);
    
    $exportQuery = "SELECT t.id, m.name, m.email, t.amount, t.payment_time, t.method, t.status, t.description
                    FROM `transaction` t
                    LEFT JOIN members m ON t.member_id = m.id
                    WHERE t.payment_time BETWEEN '$fromDate 00:00:00' AND '$toDate 23:59:59'";
    if ($searchName) {
        $exportQuery .= " AND m.name LIKE '%$searchName%'";
    }
    if ($statusFilter != 'all') {
        $exportQuery .= " AND t.status = '$statusFilter'";
    }
    $exportResult = mysqli_query($conn, $exportQuery);
    while ($row = mysqli_fetch_assoc($exportResult)) {
        fputcsv($output, [
            'TXN-' . $row['id'],
            $row['name'],
            $row['email'],
            number_format($row['amount'], 0, ',', '.') . ' VND',
            date('d/m/Y H:i:s', strtotime($row['payment_time'])),
            $row['method'],
            $row['status'],
            $row['description']
        ]);
    }
    fclose($output);
    exit;
}

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 10;
$offset = ($page - 1) * $limit;

// Query tổng số
$totalQuery = "SELECT COUNT(*) as total FROM `transaction` t
               LEFT JOIN members m ON t.member_id = m.id
               WHERE t.payment_time BETWEEN '$fromDate 00:00:00' AND '$toDate 23:59:59'";
if ($searchName) {
    $totalQuery .= " AND m.name LIKE '%$searchName%'";
}
if ($statusFilter != 'all') {
    $totalQuery .= " AND t.status = '$statusFilter'";
}
$totalResult = mysqli_query($conn, $totalQuery);
$totalRows = mysqli_fetch_assoc($totalResult)['total'];
$totalPages = ceil($totalRows / $limit);

// Query dữ liệu
$query = "SELECT t.*, m.name, m.email, m.phone
          FROM `transaction` t
          LEFT JOIN members m ON t.member_id = m.id
          WHERE t.payment_time BETWEEN '$fromDate 00:00:00' AND '$toDate 23:59:59'";
if ($searchName) {
    $query .= " AND m.name LIKE '%$searchName%'";
}
if ($statusFilter != 'all') {
    $query .= " AND t.status = '$statusFilter'";
}
$query .= " ORDER BY t.payment_time DESC LIMIT $limit OFFSET $offset";
$result = mysqli_query($conn, $query);

// Map method và status
$method_icons = [
    'bank_transfer' => '<i class="ri-bank-line mr-2"></i>Chuyển khoản',
    'e_wallet' => '<i class="ri-smartphone-line mr-2"></i>Ví điện tử',
    'credit_card' => '<i class="ri-bank-card-line mr-2"></i>Thẻ tín dụng',
    'cash' => '<i class="ri-money-dollar-circle-line mr-2"></i>Tiền mặt'
];
$status_badges = [
    'success' => '<span class="px-2 py-1 text-xs font-medium bg-green-100 text-green-800 rounded-full">Thành công</span>',
    'pending' => '<span class="px-2 py-1 text-xs font-medium bg-yellow-100 text-yellow-800 rounded-full">Đang xử lý</span>',
    'overdue' => '<span class="px-2 py-1 text-xs font-medium bg-red-100 text-red-800 rounded-full">Thất bại</span>'
];
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lịch sử đóng tiền - Quản lý dây hụi</title>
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
    $current_page = 'Lịch Sử Đóng Tiền';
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
                        <h1 class="text-2xl font-bold text-gray-800">Lịch sử đóng tiền</h1>
                        <p class="text-sm text-gray-600">Quản lý và theo dõi dòng tiền</p>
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
        <!-- Filter Section -->
        <div class="p-6">
            <form method="GET" class="bg-white rounded-lg shadow-sm p-6 mb-6">
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 xl:grid-cols-6 gap-4">
                    <div class="lg:col-span-2">
                        <label class="block text-sm font-medium text-gray-700 mb-2">Tìm kiếm theo tên</label>
                        <div class="relative">
                            <input type="text" name="search" value="<?php echo htmlspecialchars($searchName); ?>" placeholder="Nhập tên người dùng..."
                                class="w-full pl-10 pr-4 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary focus:border-transparent">
                            <div class="absolute inset-y-0 left-0 pl-3 flex items-center">
                                <i class="ri-search-line text-gray-400"></i>
                            </div>
                        </div>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Từ ngày</label>
                        <input type="date" name="from" value="<?php echo $fromDate; ?>"
                            class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary focus:border-transparent">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Đến ngày</label>
                        <input type="date" name="to" value="<?php echo $toDate; ?>"
                            class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary focus:border-transparent">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Trạng thái</label>
                        <select name="status" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary focus:border-transparent">
                            <option value="all" <?php echo $statusFilter == 'all' ? 'selected' : ''; ?>>Tất cả trạng thái</option>
                            <option value="success" <?php echo $statusFilter == 'success' ? 'selected' : ''; ?>>Thành công</option>
                            <option value="pending" <?php echo $statusFilter == 'pending' ? 'selected' : ''; ?>>Đang xử lý</option>
                            <option value="overdue" <?php echo $statusFilter == 'overdue' ? 'selected' : ''; ?>>Thất bại</option>
                        </select>
                    </div>
                    <div class="flex items-end space-x-2">
                        <button type="submit" class="px-4 py-2 bg-primary text-white rounded-button text-sm hover:bg-blue-700 whitespace-nowrap">
                            Lọc
                        </button>
                        <button type="submit" name="export" value="excel" class="px-4 py-2 bg-green-600 text-white rounded-button text-sm hover:bg-green-700 whitespace-nowrap">
                            <i class="ri-file-excel-line mr-2"></i>Xuất Excel
                        </button>
                    </div>
                </div>
            </form>
            <!-- Payment History Table -->
            <div class="bg-white rounded-lg shadow-sm">
                <div class="px-6 py-4 border-b border-gray-200">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between">
                        <h3 class="text-lg font-semibold text-gray-800 mb-4 sm:mb-0">Chi tiết giao dịch</h3>
                        <div class="flex items-center space-x-4">
                            <div class="text-sm text-gray-600">
                                Tổng số: <span class="font-medium text-gray-900"><?php echo $totalRows; ?></span> giao dịch
                            </div>
                            <div class="text-sm text-gray-600">
                                Tổng tiền: <span class="font-medium text-green-600">₫<?php 
                                $totalAmountQuery = str_replace('COUNT(*) as total', 'SUM(t.amount) as total_amount', $totalQuery);
                                $totalAmountResult = mysqli_query($conn, $totalAmountQuery);
                                echo number_format(mysqli_fetch_assoc($totalAmountResult)['total_amount'] ?? 0, 0, ',', '.'); 
                                ?></span>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="overflow-x-auto">
                    <div class="min-w-[1200px]">
                        <table class="w-full table-auto">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider cursor-pointer hover:bg-gray-100" data-sort="transaction">
                                        <div class="flex items-center">
                                            Mã giao dịch
                                            <i class="ri-arrow-up-down-line ml-1 text-gray-400"></i>
                                        </div>
                                    </th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider cursor-pointer hover:bg-gray-100" data-sort="user">
                                        <div class="flex items-center">
                                            Người đóng
                                            <i class="ri-arrow-up-down-line ml-1 text-gray-400"></i>
                                        </div>
                                    </th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider cursor-pointer hover:bg-gray-100" data-sort="amount">
                                        <div class="flex items-center">
                                            Số tiền
                                            <i class="ri-arrow-up-down-line ml-1 text-gray-400"></i>
                                        </div>
                                    </th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider cursor-pointer hover:bg-gray-100" data-sort="time">
                                        <div class="flex items-center">
                                            Thời gian
                                            <i class="ri-arrow-up-down-line ml-1 text-gray-400"></i>
                                        </div>
                                    </th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                        Phương thức</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider cursor-pointer hover:bg-gray-100" data-sort="status">
                                        <div class="flex items-center">
                                            Trạng thái
                                            <i class="ri-arrow-up-down-line ml-1 text-gray-400"></i>
                                        </div>
                                    </th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                        Ghi chú</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                        Thao tác</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200" id="transactionTableBody">
                                <?php if (mysqli_num_rows($result) > 0): ?>
                                    <?php while ($row = mysqli_fetch_assoc($result)): ?>
                                        <tr>
                                            <td class="px-6 py-4 whitespace-nowrap">
                                                <div class="text-sm font-mono text-gray-900">TXN-<?php echo $row['id']; ?></div>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap">
                                                <div class="flex items-center">
                                                    <div class="w-8 h-8 bg-blue-500 rounded-full flex items-center justify-center mr-3">
                                                        <span class="text-white text-sm font-medium"><?php echo strtoupper(substr($row['name'], 0, 1)); ?></span>
                                                    </div>
                                                    <div>
                                                        <div class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($row['name']); ?></div>
                                                        <div class="text-sm text-gray-500"><?php echo htmlspecialchars($row['email']); ?></div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">₫<?php echo number_format($row['amount'], 0, ',', '.'); ?></td>
                                            <td class="px-6 py-4 whitespace-nowrap">
                                                <div class="text-sm text-gray-900"><?php echo date('d/m/Y', strtotime($row['payment_time'])); ?></div>
                                                <div class="text-sm text-gray-500"><?php echo date('H:i:s', strtotime($row['payment_time'])); ?></div>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap">
                                                <div class="flex items-center text-sm text-gray-500">
                                                    <?php echo $method_icons[$row['method']] ?? '<i class="ri-bank-line mr-2"></i>Khác'; ?>
                                                </div>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap">
                                                <?php echo $status_badges[$row['status']] ?? '<span class="px-2 py-1 text-xs font-medium bg-gray-100 text-gray-800 rounded-full">Không xác định</span>'; ?>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 max-w-xs truncate"><?php echo htmlspecialchars($row['description'] ?? 'Không có'); ?></td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm">
                                                <button class="text-primary hover:text-blue-700 mr-2 view-transaction"
                                                    data-id="<?php echo $row['id']; ?>"
                                                    data-name="<?php echo htmlspecialchars($row['name']); ?>"
                                                    data-email="<?php echo htmlspecialchars($row['email']); ?>"
                                                    data-phone="<?php echo htmlspecialchars($row['phone']); ?>"
                                                    data-amount="<?php echo number_format($row['amount'], 0, ',', '.'); ?>"
                                                    data-time="<?php echo date('d/m/Y H:i:s', strtotime($row['payment_time'])); ?>"
                                                    data-method="<?php echo $row['method']; ?>"
                                                    data-status="<?php echo $row['status']; ?>"
                                                    data-note="<?php echo htmlspecialchars($row['description'] ?? 'Không có'); ?>">
                                                    <i class="ri-eye-line"></i>
                                                </button>
                                                <a href="#" class="text-green-600 hover:text-green-700">
                                                    <i class="ri-download-line"></i>
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="8" class="px-6 py-4 text-center text-sm text-gray-500">Không có dữ liệu</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="px-6 py-4 bg-gray-50 border-t border-gray-200">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between">
                        <div class="text-sm text-gray-700 mb-4 sm:mb-0">
                            Hiển thị <?php echo ($offset + 1); ?> đến <?php echo min($offset + $limit, $totalRows); ?> trong tổng số <?php echo $totalRows; ?> kết quả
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
                                    <a href="?page=<?php echo $page - 1; ?>&limit=<?php echo $limit; ?>&search=<?php echo urlencode($searchName); ?>&from=<?php echo $fromDate; ?>&to=<?php echo $toDate; ?>&status=<?php echo $statusFilter; ?>" class="px-3 py-1 text-sm bg-gray-100 text-gray-600 rounded-button hover:bg-gray-200">Trước</a>
                                <?php endif; ?>
                                <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                                    <a href="?page=<?php echo $i; ?>&limit=<?php echo $limit; ?>&search=<?php echo urlencode($searchName); ?>&from=<?php echo $fromDate; ?>&to=<?php echo $toDate; ?>&status=<?php echo $statusFilter; ?>" class="px-3 py-1 text-sm <?php echo $i == $page ? 'bg-primary text-white' : 'bg-gray-100 text-gray-600 hover:bg-gray-200'; ?> rounded-button"><?php echo $i; ?></a>
                                <?php endfor; ?>
                                <?php if ($page < $totalPages): ?>
                                    <a href="?page=<?php echo $page + 1; ?>&limit=<?php echo $limit; ?>&search=<?php echo urlencode($searchName); ?>&from=<?php echo $fromDate; ?>&to=<?php echo $toDate; ?>&status=<?php echo $statusFilter; ?>" class="px-3 py-1 text-sm bg-gray-100 text-gray-600 rounded-button hover:bg-gray-200">Sau</a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <!-- Transaction Detail Modal -->
    <div id="transactionModal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden flex items-center justify-center p-4">
        <div class="bg-white rounded-lg shadow-xl max-w-2xl w-full max-h-[90vh] overflow-y-auto">
            <div class="flex items-center justify-between p-6 border-b">
                <h3 class="text-lg font-semibold text-gray-800">Chi tiết giao dịch</h3>
                <button id="closeModal" class="w-8 h-8 flex items-center justify-center text-gray-400 hover:text-gray-600">
                    <i class="ri-close-line"></i>
                </button>
            </div>
            <div class="p-6">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <h4 class="text-sm font-medium text-gray-700 mb-3">Thông tin giao dịch</h4>
                        <div class="space-y-3">
                            <div class="flex justify-between">
                                <span class="text-sm text-gray-600">Mã giao dịch:</span>
                                <span class="text-sm font-medium text-gray-900" id="modalTransactionId"></span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-sm text-gray-600">Số tiền:</span>
                                <span class="text-sm font-medium text-gray-900" id="modalAmount"></span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-sm text-gray-600">Thời gian:</span>
                                <span class="text-sm font-medium text-gray-900" id="modalTime"></span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-sm text-gray-600">Phương thức:</span>
                                <span class="text-sm font-medium text-gray-900" id="modalMethod"></span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-sm text-gray-600">Trạng thái:</span>
                                <span id="modalStatus"></span>
                            </div>
                        </div>
                    </div>
                    <div>
                        <h4 class="text-sm font-medium text-gray-700 mb-3">Thông tin người đóng</h4>
                        <div class="space-y-3">
                            <div class="flex justify-between">
                                <span class="text-sm text-gray-600">Họ tên:</span>
                                <span class="text-sm font-medium text-gray-900" id="modalUserName"></span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-sm text-gray-600">Email:</span>
                                <span class="text-sm font-medium text-gray-900" id="modalUserEmail"></span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-sm text-gray-600">Số điện thoại:</span>
                                <span class="text-sm font-medium text-gray-900" id="modalUserPhone"></span>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="mt-6">
                    <h4 class="text-sm font-medium text-gray-700 mb-3">Ghi chú</h4>
                    <p class="text-sm text-gray-600 bg-gray-50 p-3 rounded-lg" id="modalNote"></p>
                </div>
                <div class="mt-6 flex justify-end space-x-3">
                    <button class="px-4 py-2 text-sm bg-gray-100 text-gray-700 rounded-button hover:bg-gray-200 whitespace-nowrap">
                        <i class="ri-printer-line mr-2"></i>In hóa đơn
                    </button>
                    <button class="px-4 py-2 text-sm bg-primary text-white rounded-button hover:bg-blue-700 whitespace-nowrap">
                        <i class="ri-download-line mr-2"></i>Tải xuống
                    </button>
                </div>
            </div>
        </div>
    </div>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const modal = document.getElementById('transactionModal');
            const closeModal = document.getElementById('closeModal');
            const viewButtons = document.querySelectorAll('.view-transaction');

            closeModal.addEventListener('click', function () {
                modal.classList.add('hidden');
            });

            modal.addEventListener('click', function (event) {
                if (event.target === modal) {
                    modal.classList.add('hidden');
                }
            });

            viewButtons.forEach(button => {
                button.addEventListener('click', function () {
                    document.getElementById('modalTransactionId').textContent = 'TXN-' + this.dataset.id;
                    document.getElementById('modalUserName').textContent = this.dataset.name;
                    document.getElementById('modalUserEmail').textContent = this.dataset.email;
                    document.getElementById('modalUserPhone').textContent = this.dataset.phone;
                    document.getElementById('modalAmount').textContent = '₫' + this.dataset.amount;
                    document.getElementById('modalTime').textContent = this.dataset.time;
                    document.getElementById('modalMethod').textContent = this.dataset.method;
                    document.getElementById('modalStatus').innerHTML = '<?php echo addslashes($status_badges['success']); ?>'.replace('Thành công', this.dataset.status.charAt(0).toUpperCase() + this.dataset.status.slice(1)); // Adjust badge text
                    document.getElementById('modalNote').textContent = this.dataset.note;
                    modal.classList.remove('hidden');
                });
            });

            // Sorting (client-side, for simplicity)
            const tableBody = document.getElementById('transactionTableBody');
            const sortHeaders = document.querySelectorAll('[data-sort]');
            sortHeaders.forEach(header => {
                header.addEventListener('click', function () {
                    const column = this.dataset.sort;
                    const rows = Array.from(tableBody.querySelectorAll('tr'));
                    rows.sort((a, b) => {
                        let aVal = a.querySelector(`td:nth-child(${getColumnIndex(column)})`).textContent.trim();
                        let bVal = b.querySelector(`td:nth-child(${getColumnIndex(column)})`).textContent.trim();
                        if (column === 'amount') {
                            aVal = parseFloat(aVal.replace(/[^0-9-]/g, ''));
                            bVal = parseFloat(bVal.replace(/[^0-9-]/g, ''));
                        } else if (column === 'time') {
                            aVal = new Date(aVal.split('/').reverse().join('-'));
                            bVal = new Date(bVal.split('/').reverse().join('-'));
                        }
                        return aVal > bVal ? 1 : -1;
                    });
                    rows.forEach(row => tableBody.appendChild(row));
                });
            });

            function getColumnIndex(column) {
                switch (column) {
                    case 'transaction': return 1;
                    case 'user': return 2;
                    case 'amount': return 3;
                    case 'time': return 4;
                    case 'status': return 6;
                    default: return 1;
                }
            }
        });
    </script>
</body>
</html>