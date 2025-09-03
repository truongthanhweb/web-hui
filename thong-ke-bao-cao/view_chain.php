<?php
require_once '../includes/db.php'; // Kết nối database

// Lấy ID từ URL
$draw_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

// Kiểm tra ID hợp lệ
if ($draw_id <= 0) {
    die("ID không hợp lệ.");
}

// Lấy thông tin khoản hốt và thành viên
$query = "SELECT hd.id, hd.hui_id, hd.member_id, hd.amount, hd.draw_date, hd.status, m.name, m.email, m.phone, m.address, m.join_date, m.status as member_status, t.method
          FROM hui_draw hd
          LEFT JOIN members m ON hd.member_id = m.id
          LEFT JOIN transaction t ON hd.member_id = t.member_id AND hd.hui_id = t.hui_id
          WHERE hd.id = ?";
$stmt = mysqli_prepare($conn, $query);
mysqli_stmt_bind_param($stmt, "i", $draw_id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$draw = mysqli_fetch_assoc($result);

if (!$draw) {
    die("Không tìm thấy thông tin khoản hốt.");
}

// Lấy lịch sử giao dịch của thành viên
$transactions_query = "SELECT t.*, h.name as hui_name
                      FROM transaction t
                      LEFT JOIN hui h ON t.hui_id = h.id
                      WHERE t.member_id = ? AND t.hui_id = ?
                      ORDER BY t.payment_time DESC";
$transactions_stmt = mysqli_prepare($conn, $transactions_query);
mysqli_stmt_bind_param($transactions_stmt, "ii", $draw['member_id'], $draw['hui_id']);
mysqli_stmt_execute($transactions_stmt);
$transactions_result = mysqli_stmt_get_result($transactions_stmt);

// Lấy danh sách tài liệu
$documents_query = "SELECT * FROM document WHERE member_id = ? AND hui_id = ?";
$documents_stmt = mysqli_prepare($conn, $documents_query);
mysqli_stmt_bind_param($documents_stmt, "ii", $draw['member_id'], $draw['hui_id']);
mysqli_stmt_execute($documents_stmt);
$documents_result = mysqli_stmt_get_result($documents_stmt);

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
    'overdue' => ['label' => 'Còn thiếu', 'class' => 'bg-red-100 text-red-800']
];
$member_status_map = [
    'participating' => ['label' => 'Hoạt động', 'class' => 'bg-green-100 text-green-800'],
    'withdrawn' => ['label' => 'Rút lui', 'class' => 'bg-red-100 text-red-800'],
    'inactive' => ['label' => 'Không hoạt động', 'class' => 'bg-gray-100 text-gray-800']
];
$file_icon_map = [
    'pdf' => ['icon' => 'ri-file-pdf-line', 'color' => 'red-600'],
    'image' => ['icon' => 'ri-image-line', 'color' => 'purple-600'],
    'excel' => ['icon' => 'ri-file-excel-line', 'color' => 'green-600'],
    'other' => ['icon' => 'ri-file-text-line', 'color' => 'blue-600']
];
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Chi tiết người hốt hụi - <?php echo htmlspecialchars($draw['name']); ?></title>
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
                    <div class="flex items-center">
                        <a href="./list_chain.php" class="w-8 h-8 flex items-center justify-center text-gray-600 hover:bg-gray-100 rounded-full mr-4">
                            <i class="ri-arrow-left-line"></i>
                        </a>
                        <div>
                            <h1 class="text-2xl font-bold text-gray-800">Chi tiết người hốt hụi - <?php echo htmlspecialchars($draw['name']); ?></h1>
                            <nav class="flex items-center space-x-2 text-sm text-gray-600 mt-1">
                                <a href="../index.php" class="hover:text-primary">Dashboard</a>
                                <i class="ri-arrow-right-s-line text-gray-400"></i>
                                <a href="./list_chain.php" class="hover:text-primary">Danh sách đã hốt</a>
                                <i class="ri-arrow-right-s-line text-gray-400"></i>
                                <span class="text-gray-900">Chi tiết</span>
                            </nav>
                        </div>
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
        <!-- Content -->
        <div class="p-6 space-y-6">
            <!-- Personal Information Card -->
            <div class="bg-white rounded-lg shadow-sm p-6">
                <div class="flex items-center justify-between mb-6">
                    <h2 class="text-lg font-semibold text-gray-800">Thông tin cá nhân</h2>

                </div>
                <div class="flex items-start space-x-6">
                    <div class="w-20 h-20 bg-blue-500 rounded-full flex items-center justify-center">
                        <span class="text-white text-2xl font-medium"><?php echo strtoupper(substr($draw['name'], 0, 1)); ?></span>
                    </div>
                    <div class="flex-1 grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Họ và tên</label>
                            <p class="text-gray-900 font-medium"><?php echo htmlspecialchars($draw['name']); ?></p>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Email</label>
                            <p class="text-gray-900"><?php echo htmlspecialchars($draw['email'] ?? 'N/A'); ?></p>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Số điện thoại</label>
                            <p class="text-gray-900"><?php echo htmlspecialchars($draw['phone'] ?? 'N/A'); ?></p>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Địa chỉ</label>
                            <p class="text-gray-900"><?php echo htmlspecialchars($draw['address'] ?? 'N/A'); ?></p>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Ngày tham gia</label>
                            <p class="text-gray-900"><?php echo date('d/m/Y', strtotime($draw['join_date'])); ?></p>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Trạng thái thành viên</label>
                            <span class="px-2 py-1 text-xs font-medium rounded-full <?php echo $member_status_map[$draw['member_status']]['class'] ?? 'bg-gray-100 text-gray-800'; ?>">
                                <?php echo $member_status_map[$draw['member_status']]['label'] ?? 'Không xác định'; ?>
                            </span>
                        </div>
                    </div>
                </div>
            </div>
            <!-- Loan Details Card -->
            <div class="bg-white rounded-lg shadow-sm p-6">
                <h2 class="text-lg font-semibold text-gray-800 mb-6">Chi tiết khoản hốt</h2>
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
                    <div class="bg-blue-50 p-4 rounded-lg">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm font-medium text-blue-600">Số tiền hốt</p>
                                <p class="text-2xl font-bold text-blue-900">₫<?php echo number_format($draw['amount'], 0, ',', '.'); ?></p>
                            </div>
                            <div class="w-10 h-10 flex items-center justify-center bg-blue-100 rounded-full">
                                <i class="ri-money-dollar-circle-line text-blue-600"></i>
                            </div>
                        </div>
                    </div>
                    <div class="bg-green-50 p-4 rounded-lg">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm font-medium text-green-600">Ngày hốt</p>
                                <p class="text-lg font-bold text-green-900"><?php echo date('d/m/Y', strtotime($draw['draw_date'])); ?></p>
                            </div>
                            <div class="w-10 h-10 flex items-center justify-center bg-green-100 rounded-full">
                                <i class="ri-calendar-line text-green-600"></i>
                            </div>
                        </div>
                    </div>
                    <div class="bg-purple-50 p-4 rounded-lg">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm font-medium text-purple-600">Phương thức</p>
                                <p class="text-lg font-bold text-purple-900"><?php echo $method_map[$draw['method']] ?? 'N/A'; ?></p>
                            </div>
                            <div class="w-10 h-10 flex items-center justify-center bg-purple-100 rounded-full">
                                <i class="ri-bank-card-line text-purple-600"></i>
                            </div>
                        </div>
                    </div>
                    <div class="bg-orange-50 p-4 rounded-lg">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm font-medium text-orange-600">Trạng thái</p>
                                <span class="px-2 py-1 text-xs font-medium rounded-full <?php echo $status_map[$draw['status']]['class'] ?? 'bg-gray-100 text-gray-800'; ?>">
                                    <?php echo $status_map[$draw['status']]['label'] ?? 'Không xác định'; ?>
                                </span>
                            </div>
                            <div class="w-10 h-10 flex items-center justify-center bg-orange-100 rounded-full">
                                <i class="ri-check-double-line text-orange-600"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <!-- Transaction History Card -->
            <div class="bg-white rounded-lg shadow-sm p-6">
                <h2 class="text-lg font-semibold text-gray-800 mb-6">Lịch sử giao dịch</h2>
                <div class="overflow-x-auto">
                    <table class="w-full table-auto">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Ngày giao dịch</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Loại giao dịch</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Số tiền</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Phương thức</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Trạng thái</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Ghi chú</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200">
                            <?php if (mysqli_num_rows($transactions_result) > 0): ?>
                                <?php while ($transaction = mysqli_fetch_assoc($transactions_result)): ?>
                                    <tr>
                                        <td class="px-4 py-4 whitespace-nowrap text-sm text-gray-900"><?php echo date('d/m/Y', strtotime($transaction['payment_time'])); ?></td>
                                        <td class="px-4 py-4 whitespace-nowrap text-sm text-gray-900"><?php echo $transaction['type'] == 'income' ? 'Nạp tiền' : 'Rút tiền'; ?></td>
                                        <td class="px-4 py-4 whitespace-nowrap text-sm font-medium <?php echo $transaction['type'] == 'income' ? 'text-green-600' : 'text-red-600'; ?>">
                                            <?php echo ($transaction['type'] == 'income' ? '+' : '-') . '₫' . number_format($transaction['amount'], 0, ',', '.'); ?>
                                        </td>
                                        <td class="px-4 py-4 whitespace-nowrap text-sm text-gray-500"><?php echo $method_map[$transaction['method']] ?? 'N/A'; ?></td>
                                        <td class="px-4 py-4 whitespace-nowrap">
                                            <span class="px-2 py-1 text-xs font-medium rounded-full <?php echo $status_map[$transaction['status']]['class'] ?? 'bg-gray-100 text-gray-800'; ?>">
                                                <?php echo $status_map[$transaction['status']]['label'] ?? 'Không xác định'; ?>
                                            </span>
                                        </td>
                                        <td class="px-4 py-4 whitespace-nowrap text-sm text-gray-500"><?php echo htmlspecialchars($transaction['description'] ?? 'Không có'); ?></td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="6" class="px-4 py-4 text-center text-sm text-gray-500">Không có giao dịch</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <!-- Documents Card -->
            <div class="bg-white rounded-lg shadow-sm p-6">
                <div class="flex items-center justify-between mb-6">
                    <h2 class="text-lg font-semibold text-gray-800">Tài liệu đính kèm</h2>
                    <button class="px-4 py-2 bg-gray-100 text-gray-700 rounded-button text-sm hover:bg-gray-200 whitespace-nowrap">
                        <i class="ri-add-line mr-2"></i>Thêm tài liệu
                    </button>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                    <?php if (mysqli_num_rows($documents_result) > 0): ?>
                        <?php while ($document = mysqli_fetch_assoc($documents_result)): ?>
                            <div class="border border-gray-200 rounded-lg p-4 hover:bg-gray-50">
                                <div class="flex items-center space-x-3">
                                    <div class="w-10 h-10 flex items-center justify-center bg-<?php echo $file_icon_map[$document['file_type']]['color']; ?>-100 rounded-lg">
                                        <i class="<?php echo $file_icon_map[$document['file_type']]['icon']; ?> text-<?php echo $file_icon_map[$document['file_type']]['color']; ?>"></i>
                                    </div>
                                    <div class="flex-1">
                                        <p class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($document['file_name']); ?></p>
                                        <p class="text-xs text-gray-500"><?php echo $document['file_size'] . ' • ' . date('d/m/Y', strtotime($document['upload_date'])); ?></p>
                                    </div>
                                    <button class="w-8 h-8 flex items-center justify-center text-gray-400 hover:text-gray-600">
                                        <i class="ri-download-line"></i>
                                    </button>
                                </div>
                            </div>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <p class="text-sm text-gray-500">Không có tài liệu đính kèm</p>
                    <?php endif; ?>
                </div>
            </div>
            <!-- Action Buttons -->
            <div class="flex flex-col sm:flex-row gap-4 justify-end">
                <button class="px-6 py-2 bg-primary text-white rounded-button hover:bg-blue-700 whitespace-nowrap">
                    <i class="ri-printer-line mr-2"></i>In hóa đơn
                </button>
            </div>
        </div>
    </div>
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
