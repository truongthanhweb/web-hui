<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Danh Sách Dây Hụi</title>
    <script src="https://cdn.tailwindcss.com/3.4.16"></script>
    <script>tailwind.config = { theme: { extend: { colors: { primary: '#1976D2', secondary: '#607D8B' }, borderRadius: { 'none': '0px', 'sm': '4px', DEFAULT: '8px', 'md': '12px', 'lg': '16px', 'xl': '20px', '2xl': '24px', '3xl': '32px', 'full': '9999px', 'button': '8px' } } } }</script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/remixicon/4.6.0/remixicon.min.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <style>
        :where([class^="ri-"])::before {
            content: "\f3c2";
        }
    </style>
</head>

<body class="bg-gray-50">
    <!-- Sidebar -->
    <?php
    $current_page = 'Danh Sách Dây Hụi';
    include("../includes/sidebar_child.php");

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

    // Lấy danh sách dây hụi
    $stmt = $pdo->query("
        SELECT id, name, member_count, total_value, status, created_at
        FROM hui
        ORDER BY created_at DESC
    ");
    $hui_list = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Hàm tính ngày kỳ tiếp theo
    function getNextPeriodDate($start_date, $cycle, $periods_completed) {
        $date = new DateTime($start_date);
        switch ($cycle) {
            case 'weekly':
                $date->modify("+".(7 * ($periods_completed + 1))." days");
                break;
            case 'biweekly':
                $date->modify("+".(14 * ($periods_completed + 1))." days");
                break;
            case 'monthly':
                $date->modify("+".($periods_completed + 1)." months");
                break;
            case 'bimonthly':
                $date->modify("+".(2 * ($periods_completed + 1))." months");
                break;
            case 'quarterly':
                $date->modify("+".(3 * ($periods_completed + 1))." months");
                break;
        }
        return $date->format('Y-m-d');
    }
    ?>
    <!-- Overlay -->
    <div id="overlay" class="fixed inset-0 bg-black bg-opacity-50 z-40 hidden lg:hidden"></div>
    <!-- Main Content -->
    <div class="lg:ml-64">
        <!-- Header -->
        <header class="bg-white shadow-sm border-b">
            <div class="flex items-center justify-between px-6 py-4">
                <div class="flex items-center">
                    <button id="menuButton" class="lg:hidden w-8 h-8 flex items-center justify-center mr-4">
                        <i class="ri-menu-line text-gray-600"></i>
                    </button>
                    <div>
                        <h1 class="text-2xl font-bold text-gray-800">Danh Sách Dây Hụi</h1>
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
                                <i class="ri-user-settings-line mr-2"></i>
                                Thông tin cá nhân
                            </a>
                            <a href="#" class="flex items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                                <i class="ri-lock-password-line mr-2"></i>
                                Đổi mật khẩu
                            </a>
                            <div class="border-t border-gray-100 my-1"></div>
                            <a href="#" class="flex items-center px-4 py-2 text-sm text-red-600 hover:bg-gray-50">
                                <i class="ri-logout-box-line mr-2"></i>
                                Đăng xuất
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </header>
        <!-- Search and Filter Section -->
        <div class="p-6">
            <div class="bg-white rounded-lg shadow-sm p-6 mb-6">
                <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between space-y-4 lg:space-y-0">
                    <div class="flex flex-col sm:flex-row space-y-3 sm:space-y-0 sm:space-x-4 flex-1">
                        <div class="relative flex-1 max-w-md">
                            <input type="text" id="searchInput" placeholder="Tìm kiếm dây hụi..." class="w-full pl-10 pr-4 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary focus:border-transparent">
                            <div class="absolute inset-y-0 left-0 pl-3 flex items-center">
                                <i class="ri-search-line text-gray-400"></i>
                            </div>
                        </div>
                        <div class="relative">
                            <select id="statusFilter" class="w-full sm:w-48 pl-4 pr-8 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary focus:border-transparent">
                                <option value="">Tất cả trạng thái</option>
                                <option value="active">Đang hoạt động</option>
                                <option value="completed">Đã kết thúc</option>
                            </select>
                        </div>
                    </div>
                    <a href="./add_chain.php" class="px-4 py-2 bg-primary text-white rounded-button hover:bg-blue-700 whitespace-nowrap !rounded-button">
                        <i class="ri-add-line mr-2"></i>Thêm dây hụi
                    </a>
                </div>
            </div>
            <!-- Table -->
            <div class="bg-white rounded-lg shadow-sm">
                <div class="overflow-x-auto">
                    <table class="w-full">
                        <thead>
                            <tr class="bg-gray-50">
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Tên dây hụi</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Số thành viên</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Tổng giá trị</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Trạng thái</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Ngày tạo</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Thao tác</th>
                            </tr>
                        </thead>
                        <tbody id="tableBody">
                            <?php foreach ($hui_list as $hui): ?>
                            <tr>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="flex items-center">
                                        <div class="w-8 h-8 bg-gray-100 rounded-full flex items-center justify-center mr-3">
                                            <i class="ri-group-line text-gray-500"></i>
                                        </div>
                                        <div class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($hui['name']); ?></div>
                                    </div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-600"><?php echo $hui['member_count']; ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-600">₫<?php echo number_format($hui['total_value'], 0, ',', '.'); ?></td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <?php
                                    $status_classes = [
                                        'active' => 'bg-green-100 text-green-800',
                                        'completed' => 'bg-gray-100 text-gray-800',
                                        'paused' => 'bg-yellow-100 text-yellow-800',
                                        'canceled' => 'bg-red-100 text-red-800'
                                    ];
                                    $status_texts = [
                                        'active' => 'Đang hoạt động',
                                        'completed' => 'Đã kết thúc',
                                        'paused' => 'Tạm dừng',
                                        'canceled' => 'Đã hủy'
                                    ];
                                    ?>
                                    <span class="px-3 py-1 text-xs font-medium rounded-full <?php echo $status_classes[$hui['status']] ?? ''; ?>">
                                        <?php echo $status_texts[$hui['status']] ?? $hui['status']; ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-600"><?php echo date('d/m/Y', strtotime($hui['created_at'])); ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm flex space-x-2">
                                    <button onclick="viewHuiDetails(<?php echo $hui['id']; ?>)" class="text-primary hover:text-blue-700" title="Chi tiết">
                                        <i class="ri-eye-line text-lg"></i>
                                    </button>
                                    <a href="./edit_chain.php?id=<?php echo $hui['id']; ?>" class="text-primary hover:text-blue-700" title="Sửa">
                                        <i class="ri-edit-line text-lg"></i>
                                    </a>
                                    <button onclick="deleteHui(<?php echo $hui['id']; ?>)" class="text-red-600 hover:text-red-700" title="Xóa">
                                        <i class="ri-delete-bin-line text-lg"></i>
                                    </button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <!-- Modal Chi tiết dây hụi -->
            <div id="huiDetailsModal" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center hidden z-50">
                <div class="bg-white rounded-lg shadow-lg max-w-4xl w-full max-h-[90vh] overflow-y-auto">
                    <div class="px-6 py-4 border-b border-gray-200 flex items-center justify-between">
                        <h2 class="text-lg font-semibold text-gray-800">Chi tiết dây hụi</h2>
                        <button id="closeHuiDetails" class="text-gray-600 hover:text-gray-800">
                            <i class="ri-close-line text-xl"></i>
                        </button>
                    </div>
                    <div class="p-6">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-6 mb-6">
                            <div>
                                <p class="text-sm text-gray-600">Tên dây hụi</p>
                                <p id="modalHuiName" class="text-lg font-medium text-gray-900"></p>
                            </div>
                            <div>
                                <p class="text-sm text-gray-600">Số tiền mỗi kỳ</p>
                                <p id="modalHuiAmount" class="text-lg font-medium text-gray-900"></p>
                            </div>
                            <div>
                                <p class="text-sm text-gray-600">Ngày bắt đầu</p>
                                <p id="modalHuiStartDate" class="text-lg font-medium text-gray-900"></p>
                            </div>
                            <div>
                                <p class="text-sm text-gray-600">Chu kỳ</p>
                                <p id="modalHuiCycle" class="text-lg font-medium text-gray-900"></p>
                            </div>
                            <div>
                                <p class="text-sm text-gray-600">Kỳ tiếp theo</p>
                                <p id="modalHuiNextPeriod" class="text-lg font-medium text-gray-900"></p>
                            </div>
                        </div>
                        <h3 class="text-md font-medium text-gray-800 mb-4">Danh sách thành viên</h3>
                        <div class="overflow-x-auto">
                            <table class="w-full">
                                <thead>
                                    <tr class="bg-gray-50">
                                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Tên</th>
                                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Số điện thoại</th>
                                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Ngày tham gia</th>
                                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Kỳ đã đóng</th>
                                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Trạng thái</th>
                                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Thao tác</th>
                                    </tr>
                                </thead>
                                <tbody id="memberTableBody"></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <script id="sidebarToggle">
        document.addEventListener('DOMContentLoaded', function () {
            const menuButton = document.getElementById('menuButton');
            const closeSidebar = document.getElementById('closeSidebar');
            const sidebar = document.getElementById('sidebar');
            const overlay = document.getElementById('overlay');
            const adminDropdown = document.getElementById('adminDropdown');
            const adminMenu = document.getElementById('adminMenu');
            document.addEventListener('click', function (event) {
                if (!adminDropdown.contains(event.target)) {
                    adminMenu.classList.add('hidden');
                }
            });
            adminDropdown.addEventListener('click', function (event) {
                adminMenu.classList.toggle('hidden');
                event.stopPropagation();
            });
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
    <script id="searchAndFilter">
        document.addEventListener('DOMContentLoaded', function () {
            const searchInput = document.getElementById('searchInput');
            const statusFilter = document.getElementById('statusFilter');
            const tableBody = document.getElementById('tableBody');
            const rows = Array.from(tableBody.querySelectorAll('tr'));
            function filterTable() {
                const searchTerm = searchInput.value.toLowerCase();
                const statusValue = statusFilter.value;
                rows.forEach(row => {
                    const name = row.querySelector('.text-sm.font-medium.text-gray-900').textContent.toLowerCase();
                    const statusElement = row.querySelector('.px-3.py-1.text-xs.font-medium');
                    const status = statusElement.textContent.includes('Đang hoạt động') ? 'active' : 
                                  statusElement.textContent.includes('Đã kết thúc') ? 'completed' : 
                                  statusElement.textContent.includes('Tạm dừng') ? 'paused' : 'canceled';
                    const matchesSearch = name.includes(searchTerm);
                    const matchesStatus = !statusValue || status === statusValue;
                    if (matchesSearch && matchesStatus) {
                        row.style.display = '';
                    } else {
                        row.style.display = 'none';
                    }
                });
            }
            searchInput.addEventListener('input', filterTable);
            statusFilter.addEventListener('change', filterTable);
        });
    </script>
    <script id="huiDetails">
        document.addEventListener('DOMContentLoaded', function () {
            const modal = document.getElementById('huiDetailsModal');
            const closeHuiDetails = document.getElementById('closeHuiDetails');
            window.viewHuiDetails = function (huiId) {
                fetch(`get_hui_details.php?hui_id=${huiId}`)
                    .then(response => {
                        if (!response.ok) {
                            throw new Error('Phản hồi từ server không thành công: ' + response.statusText);
                        }
                        return response.json();
                    })
                    .then(data => {
                        if (data.error) {
                            Swal.fire({
                                icon: 'error',
                                title: 'Lỗi',
                                text: data.error,
                                confirmButtonText: 'OK'
                            });
                            return;
                        }
                        document.getElementById('modalHuiName').textContent = data.hui.name;
                        document.getElementById('modalHuiAmount').textContent = '₫' + new Intl.NumberFormat('vi-VN').format(data.hui.amount_per_period);
                        document.getElementById('modalHuiStartDate').textContent = new Date(data.hui.start_date).toLocaleDateString('vi-VN');
                        const cycleMap = {
                            'weekly': 'Hàng tuần',
                            'biweekly': 'Hai tuần',
                            'monthly': 'Hàng tháng',
                            'bimonthly': 'Hai tháng',
                            'quarterly': 'Hàng quý'
                        };
                        document.getElementById('modalHuiCycle').textContent = cycleMap[data.hui.cycle] || data.hui.cycle;
                        document.getElementById('modalHuiNextPeriod').textContent = new Date(data.hui.next_period).toLocaleDateString('vi-VN');
                        const memberTableBody = document.getElementById('memberTableBody');
                        memberTableBody.innerHTML = '';
                        data.members.forEach(member => {
                            const row = document.createElement('tr');
                            row.innerHTML = `
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <div class="flex items-center">
                                        <div class="w-8 h-8 bg-gray-100 rounded-full flex items-center justify-center mr-3">
                                            <i class="ri-user-line text-gray-500"></i>
                                        </div>
                                        <div class="text-sm font-medium text-gray-900">${member.name}</div>
                                    </div>
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-600">${member.phone}</td>
                                <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-600">${new Date(member.join_date).toLocaleDateString('vi-VN')}</td>
                                <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-600">${member.paid_periods}/${data.hui.periods}</td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <span class="px-2 py-1 text-xs font-medium rounded-full ${member.payment_status === 'đã đóng tiền' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'}">
                                        ${member.payment_status}
                                    </span>
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-500 flex space-x-2">
                                    <button class="text-primary hover:text-blue-700 set-tham-keu" data-member-id="${member.id}" data-hui-id="${huiId}" data-tham-keu="${member.tham_keu || 0}" title="Thiết lập thăm kêu">
                                        <i class="ri-settings-line"></i>
                                    </button>
                                    <button class="text-primary hover:text-blue-700 view-payment-status" data-member-id="${member.id}" data-debt="${member.debt}" data-tham-keu="${member.tham_keu || 0}" data-amount-per-period="${data.hui.amount_per_period}">
                                        <i class="ri-eye-line"></i>
                                    </button>
                                </td>
                            `;
                            memberTableBody.appendChild(row);
                        });
                        // Add event listener for view buttons
                        document.querySelectorAll('.view-payment-status').forEach(button => {
                            button.addEventListener('click', function () {
                                const debt = parseFloat(this.dataset.debt);
                                const thamKeu = parseFloat(this.dataset.thamKeu);
                                const amountPerPeriod = parseFloat(this.dataset.amountPerPeriod);
                                const soTienPhaiDong = amountPerPeriod - thamKeu; // Tính toán số tiền phải đóng dựa trên thăm kêu (ví dụ: trừ thăm kêu khỏi số tiền mỗi kỳ, bạn có thể điều chỉnh công thức nếu cần)
                                let message = '';
                                if (debt > 0) {
                                    message = `Người dùng này đang nợ ${new Intl.NumberFormat('vi-VN').format(debt)} VND.`;
                                } else {
                                    message = 'Người dùng này không còn khoản nợ nào.';
                                }
                                message += `<br>Số tiền phải đóng (dựa trên thăm kêu): ${new Intl.NumberFormat('vi-VN').format(soTienPhaiDong)} VND.`;
                                Swal.fire({
                                    icon: debt > 0 ? 'warning' : 'info',
                                    title: debt > 0 ? 'Khoản nợ' : 'Không có nợ',
                                    html: message,
                                    confirmButtonText: 'OK'
                                });
                            });
                        });
                        // Add event listener for set tham keu buttons
                        document.querySelectorAll('.set-tham-keu').forEach(button => {
                            button.addEventListener('click', function () {
                                const memberId = this.dataset.memberId;
                                const huiId = this.dataset.huiId;
                                const currentThamKeu = parseFloat(this.dataset.thamKeu);
                                Swal.fire({
                                    title: 'Thiết lập số tiền thăm kêu',
                                    input: 'number',
                                    inputLabel: 'Số tiền thăm kêu (VND)',
                                    inputValue: currentThamKeu,
                                    showCancelButton: true,
                                    confirmButtonText: 'Lưu',
                                    cancelButtonText: 'Hủy',
                                    inputValidator: (value) => {
                                        if (!value || value < 0) {
                                            return 'Vui lòng nhập số tiền hợp lệ!';
                                        }
                                    }
                                }).then((result) => {
                                    if (result.isConfirmed) {
                                        const newThamKeu = parseFloat(result.value);
                                        fetch('set_tham_keu.php', {
                                            method: 'POST',
                                            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                                            body: `member_id=${memberId}&tham_keu=${newThamKeu}`
                                        })
                                        .then(response => {
                                            if (!response.ok) {
                                                throw new Error('Phản hồi từ server không thành công: ' + response.statusText);
                                            }
                                            return response.json();
                                        })
                                        .then(data => {
                                            if (data.success) {
                                                Swal.fire({
                                                    icon: 'success',
                                                    title: 'Thành công',
                                                    text: 'Thiết lập thăm kêu thành công!',
                                                    confirmButtonText: 'OK'
                                                }).then(() => {
                                                    // Reload chi tiết để cập nhật data
                                                    viewHuiDetails(huiId);
                                                });
                                            } else {
                                                Swal.fire({
                                                    icon: 'error',
                                                    title: 'Lỗi',
                                                    text: 'Lỗi khi thiết lập thăm kêu: ' + data.message,
                                                    confirmButtonText: 'OK'
                                                });
                                            }
                                        })
                                        .catch(error => {
                                            console.error('Lỗi khi thiết lập thăm kêu:', error);
                                            Swal.fire({
                                                icon: 'error',
                                                title: 'Lỗi',
                                                text: 'Không thể thiết lập thăm kêu. Vui lòng kiểm tra kết nối hoặc liên hệ quản trị viên.',
                                                confirmButtonText: 'OK'
                                            });
                                        });
                                    }
                                });
                            });
                        });
                        modal.classList.remove('hidden');
                    })
                    .catch(error => {
                        console.error('Lỗi khi lấy chi tiết dây hụi:', error);
                        Swal.fire({
                            icon: 'error',
                            title: 'Lỗi',
                            text: 'Không thể lấy chi tiết dây hụi. Vui lòng kiểm tra kết nối hoặc liên hệ quản trị viên.',
                            confirmButtonText: 'OK'
                        });
                    });
            };
            window.deleteHui = function (huiId) {
                Swal.fire({
                    title: 'Bạn có chắc chắn muốn xóa dây hụi này?',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonText: 'Xóa',
                    cancelButtonText: 'Hủy'
                }).then((result) => {
                    if (result.isConfirmed) {
                        fetch('delete_hui.php', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                            body: `hui_id=${huiId}`
                        })
                        .then(response => {
                            if (!response.ok) {
                                throw new Error('Phản hồi từ server không thành công: ' + response.statusText);
                            }
                            return response.json();
                        })
                        .then(data => {
                            if (data.success) {
                                Swal.fire({
                                    icon: 'success',
                                    title: 'Thành công',
                                    text: 'Xóa dây hụi thành công!',
                                    confirmButtonText: 'OK'
                                }).then(() => {
                                    location.reload();
                                });
                            } else {
                                Swal.fire({
                                    icon: 'error',
                                    title: 'Lỗi',
                                    text: 'Lỗi khi xóa dây hụi: ' + data.message,
                                    confirmButtonText: 'OK'
                                });
                            }
                        })
                        .catch(error => {
                            console.error('Lỗi khi xóa dây hụi:', error);
                            Swal.fire({
                                icon: 'error',
                                title: 'Lỗi',
                                text: 'Không thể xóa dây hụi. Vui lòng kiểm tra kết nối hoặc liên hệ quản trị viên.',
                                confirmButtonText: 'OK'
                            });
                        });
                    }
                });
            };
            closeHuiDetails.addEventListener('click', function () {
                modal.classList.add('hidden');
            });
            modal.addEventListener('click', function (e) {
                if (e.target === modal) {
                    modal.classList.add('hidden');
                }
            });
        });
    </script>
</body>
</html>