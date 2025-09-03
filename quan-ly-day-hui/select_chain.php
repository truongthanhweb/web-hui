<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Chọn người hốt hụi</title>
    <script src="https://cdn.tailwindcss.com/3.4.16"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: { primary: '#1976D2', secondary: '#607D8B' },
                    borderRadius: { 'none': '0px', 'sm': '4px', DEFAULT: '8px', 'md': '12px', 'lg': '16px', 'xl': '20px', '2xl': '24px', '3xl': '32px', 'full': '9999px', 'button': '8px' }
                }
            }
        }
    </script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/remixicon/4.6.0/remixicon.min.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <style>
        :where([class^="ri-"])::before {
            content: "\f3c2";
        }
    </style>
</head>
<body class="bg-gray-50 min-h-screen overflow-x-hidden flex flex-col md:flex-row">
    <!-- Sidebar -->
    <?php
    $current_page = 'Chọn Người Hốt Hụi';
    include("../includes/sidebar_child.php");

    // Kết nối database
    $dsn = 'mysql:host=localhost;dbname=122-cn-tran-quoc-toan;charset=utf8';
    $username = 'root';
    $password = '';
    try {
        $pdo = new PDO($dsn, $username, $password);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    } catch (PDOException $e) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => 'Kết nối database thất bại: ' . $e->getMessage()]);
        exit;
    }

    // Xử lý chọn người hốt hụi qua AJAX
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'select_draw') {
        header('Content-Type: application/json; charset=utf-8');
        $member_id = (int)($_POST['member_id'] ?? 0);
        $hui_id = (int)($_POST['hui_id'] ?? 0);
        $errors = [];
        if ($member_id <= 0 || $hui_id <= 0) {
            $errors['id'] = 'ID thành viên hoặc dây hụi không hợp lệ.';
        } else {
            $stmt = $pdo->prepare("
                SELECT m.paid_periods, h.periods, COALESCE(SUM(t.amount), 0) as debt_amount, h.total_value, m.status
                FROM members m
                LEFT JOIN transaction t ON m.id = t.member_id AND t.hui_id = m.hui_id AND t.status = 'overdue'
                LEFT JOIN hui h ON m.hui_id = h.id
                WHERE m.id = ? AND m.hui_id = ?
                GROUP BY m.id, m.paid_periods, h.periods, h.total_value, m.status
            ");
            $stmt->execute([$member_id, $hui_id]);
            $data = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$data) {
                $errors['data'] = 'Không tìm thấy thông tin thành viên.';
            } else {
                if ($data['paid_periods'] < 10) {
                    $errors['eligible'] = 'Thành viên chưa tham gia đủ 10 kỳ.';
                }
                if ($data['debt_amount'] > 0) {
                    $errors['eligible'] = 'Thành viên có khoản nợ quá hạn.';
                }
                if ($data['paid_periods'] >= $data['periods']) {
                    $errors['eligible'] = 'Thành viên đã hoàn thành chu kỳ.';
                }
                if ($data['status'] !== 'participating') {
                    $errors['eligible'] = 'Thành viên không ở trạng thái đang tham gia.';
                }
            }
        }

        if (empty($errors)) {
            try {
                $amount = $data['total_value'] ?? 0;
                $stmt = $pdo->prepare("
                    INSERT INTO hui_draw (hui_id, member_id, amount, draw_date, status)
                    VALUES (?, ?, ?, NOW(), 'pending')
                ");
                $stmt->execute([$hui_id, $member_id, $amount]);
                echo json_encode(['success' => true]);
                exit;
            } catch (PDOException $e) {
                echo json_encode(['success' => false, 'message' => 'Lỗi khi chọn người hốt hụi: ' . $e->getMessage()]);
                exit;
            }
        } else {
            echo json_encode(['success' => false, 'message' => implode('<br>', array_values($errors))]);
            exit;
        }
    }

    // Lấy danh sách thành viên và tính toán
    $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
    $per_page = 8;
    $offset = ($page - 1) * $per_page;

    $stmt = $pdo->query("SELECT COUNT(*) FROM members");
    $total_members = $stmt->fetchColumn();
    $total_pages = ceil($total_members / $per_page);

    $stmt = $pdo->prepare("
        SELECT m.id, m.name, m.email, m.paid_periods, m.hui_id, m.status, h.name as hui_name, h.total_value, h.periods,
               COALESCE(SUM(t.amount), 0) as total_contributed,
               COALESCE(SUM(CASE WHEN t.status = 'overdue' THEN t.amount ELSE 0 END), 0) as debt_amount
        FROM members m
        LEFT JOIN hui h ON m.hui_id = h.id
        LEFT JOIN transaction t ON m.id = t.member_id AND t.hui_id = m.hui_id
        GROUP BY m.id, m.name, m.email, m.paid_periods, m.hui_id, m.status, h.name, h.total_value, h.periods
        ORDER BY m.paid_periods DESC
        LIMIT ? OFFSET ?
    ");
    $stmt->bindValue(1, $per_page, PDO::PARAM_INT);
    $stmt->bindValue(2, $offset, PDO::PARAM_INT);
    $stmt->execute();
    $members = $stmt->fetchAll(PDO::FETCH_ASSOC);
    ?>
    <!-- Overlay -->
    <div id="overlay" class="fixed inset-0 bg-black bg-opacity-50 z-40 hidden md:hidden"></div>
    <!-- Main Content -->
    <div class="flex-1 md:ml-64 min-h-screen">
        <header class="bg-white shadow-sm border-b">
            <div class="flex items-center justify-between px-4 py-4 sm:px-6">
                <div class="flex items-center">
                    <button id="menuButton" class="md:hidden w-8 h-8 flex items-center justify-center mr-3">
                        <i class="ri-menu-line text-gray-600"></i>
                    </button>
                    <div>
                        <h1 class="text-xl sm:text-2xl font-bold text-gray-800">Chọn Người Hốt Hụi</h1>
                        <p class="text-xs sm:text-sm text-gray-600">Chọn thành viên đủ điều kiện hốt hụi</p>
                    </div>
                </div>
                <div class="flex items-center space-x-3">
                    <button class="w-8 h-8 sm:w-10 sm:h-10 flex items-center justify-center bg-gray-100 rounded-full hover:bg-gray-200">
                        <i class="ri-notification-line text-gray-600"></i>
                    </button>
                    <div class="relative" id="adminDropdown">
                        <button class="flex items-center space-x-2 focus:outline-none">
                            <div class="w-8 h-8 bg-primary rounded-full flex items-center justify-center">
                                <i class="ri-user-line text-white text-sm"></i>
                            </div>
                            <span class="text-sm font-medium text-gray-700 hidden sm:inline">Admin</span>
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
        <div class="p-4 sm:p-6">
            <div class="bg-white rounded-lg shadow-sm mb-6">
                <div class="p-4 sm:p-6 border-b border-gray-200">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between space-y-4 sm:space-y-0">
                        <div class="flex flex-col sm:flex-row space-y-3 sm:space-y-0 sm:space-x-4">
                            <div class="relative w-full sm:w-80">
                                <input type="text" id="searchInput" placeholder="Tìm kiếm theo tên, email..."
                                    class="w-full pl-10 pr-4 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary focus:border-transparent">
                                <div class="absolute inset-y-0 left-0 pl-3 flex items-center">
                                    <i class="ri-search-line text-gray-400"></i>
                                </div>
                            </div>
                            <div class="relative">
                                <button id="statusFilter"
                                    class="flex items-center px-4 py-2 border border-gray-300 rounded-lg text-sm bg-white hover:bg-gray-50 w-full sm:w-auto">
                                    <span>Tất cả trạng thái</span>
                                    <div class="w-4 h-4 flex items-center justify-center ml-2">
                                        <i class="ri-arrow-down-s-line text-gray-500"></i>
                                    </div>
                                </button>
                                <div id="statusDropdown"
                                    class="absolute top-full left-0 mt-1 w-full sm:w-48 bg-white border border-gray-200 rounded-lg shadow-lg z-10 hidden">
                                    <div class="py-1">
                                        <button class="w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-100"
                                            data-status="all">Tất cả trạng thái</button>
                                        <button class="w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-100"
                                            data-status="eligible">Đủ điều kiện</button>
                                        <button class="w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-100"
                                            data-status="not-eligible">Chưa đủ điều kiện</button>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="flex space-x-3">
                            <button id="refreshBtn"
                                class="px-4 py-2 bg-gray-100 text-gray-700 rounded-button text-sm hover:bg-gray-200 flex items-center">
                                <i class="ri-refresh-line mr-2"></i>Làm mới
                            </button>
                        </div>
                    </div>
                </div>
            </div>
            <div class="bg-white rounded-lg shadow-sm">
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[640px]">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-4 sm:px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Thành viên</th>
                                <th class="px-4 sm:px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Số tiền đã góp</th>
                                <th class="px-4 sm:px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Số kỳ tham gia</th>
                                <th class="px-4 sm:px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Trạng thái</th>
                                <th class="px-4 sm:px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Thao tác</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200" id="memberTable">
                            <?php foreach ($members as $member): ?>
                            <?php
                            $eligible = ($member['paid_periods'] >= 10 && $member['debt_amount'] == 0 && $member['status'] === 'participating');
                            $receive_amount = $eligible ? $member['total_value'] : 0;
                            ?>
                            <tr data-status="<?php echo $eligible ? 'eligible' : 'not-eligible'; ?>">
                                <td class="px-4 sm:px-6 py-4 whitespace-nowrap">
                                    <div class="flex items-center">
                                        <div class="w-10 h-10 bg-blue-500 rounded-full flex items-center justify-center mr-3">
                                            <span class="text-white font-medium"><?php echo strtoupper(substr($member['name'], 0, 1)); ?></span>
                                        </div>
                                        <div>
                                            <div class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($member['name']); ?></div>
                                            <div class="text-sm text-gray-500"><?php echo htmlspecialchars($member['email'] ?: 'N/A'); ?></div>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-4 sm:px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">₫<?php echo number_format($member['total_contributed'], 0, ',', '.'); ?></td>
                                <td class="px-4 sm:px-6 py-4 whitespace-nowrap text-sm text-gray-500"><?php echo $member['paid_periods']; ?> kỳ</td>
                                <td class="px-4 sm:px-6 py-4 whitespace-nowrap">
                                    <span class="px-2 py-1 text-xs font-medium rounded-full <?php echo $eligible ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'; ?>">
                                        <?php echo $eligible ? 'Đủ điều kiện' : 'Chưa đủ điều kiện'; ?>
                                    </span>
                                </td>
                                <td class="px-4 sm:px-6 py-4 whitespace-nowrap">
                                    <button class="select-member-btn px-4 py-2 bg-primary text-white rounded-button text-sm hover:bg-blue-700 whitespace-nowrap disabled:bg-gray-400 disabled:cursor-not-allowed"
                                        data-member-id="<?php echo $member['id']; ?>"
                                        data-hui-id="<?php echo $member['hui_id']; ?>"
                                        data-name="<?php echo htmlspecialchars($member['name']); ?>"
                                        data-email="<?php echo htmlspecialchars($member['email'] ?: 'N/A'); ?>"
                                        data-contributed="<?php echo number_format($member['total_contributed'], 0, ',', '.'); ?>"
                                        data-periods="<?php echo $member['paid_periods']; ?>"
                                        data-receive="<?php echo number_format($receive_amount, 0, ',', '.'); ?>"
                                        data-status="<?php echo $eligible ? 'eligible' : 'not-eligible'; ?>">
                                        Chọn làm người hốt
                                    </button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="px-4 sm:px-6 py-3 bg-gray-50 border-t border-gray-200">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between space-y-2 sm:space-y-0">
                        <div class="text-sm text-gray-700">
                            Hiển thị <span class="font-medium"><?php echo $offset + 1; ?></span> đến <span class="font-medium"><?php echo min($offset + $per_page, $total_members); ?></span> trong tổng số <span class="font-medium"><?php echo $total_members; ?></span> thành viên
                        </div>
                        <div class="flex space-x-2">
                            <a href="?page=<?php echo max(1, $page - 1); ?>" class="px-3 py-1 text-sm bg-gray-100 text-gray-600 rounded-button whitespace-nowrap hover:bg-gray-200 <?php echo $page <= 1 ? 'opacity-50 pointer-events-none' : ''; ?>">Trước</a>
                            <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                            <a href="?page=<?php echo $i; ?>" class="px-3 py-1 text-sm <?php echo $i == $page ? 'bg-primary text-white' : 'bg-gray-100 text-gray-600'; ?> rounded-button whitespace-nowrap hover:bg-gray-200"><?php echo $i; ?></a>
                            <?php endfor; ?>
                            <a href="?page=<?php echo min($total_pages, $page + 1); ?>" class="px-3 py-1 text-sm bg-gray-100 text-gray-600 rounded-button whitespace-nowrap hover:bg-gray-200 <?php echo $page >= $total_pages ? 'opacity-50 pointer-events-none' : ''; ?>">Sau</a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <!-- Modal xác nhận -->
        <div id="confirmModal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden flex items-center justify-center p-4">
            <div class="bg-white rounded-lg w-full max-w-full sm:max-w-md">
                <div class="p-4 sm:p-6 border-b border-gray-200">
                    <div class="flex items-center justify-between">
                        <h3 class="text-lg font-semibold text-gray-900">Xác nhận chọn người hốt</h3>
                        <button id="closeModal" class="w-6 h-6 flex items-center justify-center text-gray-400 hover:text-gray-600">
                            <i class="ri-close-line"></i>
                        </button>
                    </div>
                </div>
                <div class="p-4 sm:p-6">
                    <div class="flex items-center mb-4">
                        <div class="w-12 h-12 bg-primary rounded-full flex items-center justify-center mr-3 sm:mr-4">
                            <span class="text-white font-medium" id="modalAvatar"></span>
                        </div>
                        <div>
                            <h4 class="font-medium text-gray-900" id="modalName"></h4>
                            <p class="text-sm text-gray-500" id="modalEmail"></p>
                        </div>
                    </div>
                    <div class="space-y-3 mb-4 sm:mb-6">
                        <div class="flex justify-between py-2 border-b border-gray-100">
                            <span class="text-gray-600">Số tiền đã góp:</span>
                            <span class="font-medium" id="modalContributed"></span>
                        </div>
                        <div class="flex justify-between py-2 border-b border-gray-100">
                            <span class="text-gray-600">Số kỳ tham gia:</span>
                            <span class="font-medium" id="modalPeriods"></span>
                        </div>
                        <div class="flex justify-between py-2 border-b border-gray-100">
                            <span class="text-gray-600">Số tiền sẽ nhận:</span>
                            <span class="font-medium text-green-600" id="modalReceive"></span>
                        </div>
                    </div>
                    <div class="bg-yellow-50 border border-yellow-200 rounded-lg p-4 mb-4 sm:mb-6">
                        <div class="flex">
                            <div class="w-5 h-5 flex items-center justify-center mr-3">
                                <i class="ri-information-line text-yellow-600"></i>
                            </div>
                            <div class="text-sm text-yellow-800">
                                <p class="font-medium mb-1">Điều kiện cần đáp ứng:</p>
                                <ul class="list-disc list-inside space-y-1">
                                    <li>Đã tham gia tối thiểu 10 kỳ</li>
                                    <li>Không có khoản nợ quá hạn</li>
                                    <li>Cam kết tiếp tục tham gia đến hết chu kỳ</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="px-4 sm:px-6 py-4 bg-gray-50 flex justify-end space-x-3">
                    <button id="cancelBtn" class="px-4 py-2 bg-gray-100 text-gray-700 rounded-button hover:bg-gray-200 whitespace-nowrap">Hủy</button>
                    <button id="confirmBtn" class="px-4 py-2 bg-primary text-white rounded-button hover:bg-blue-700 whitespace-nowrap">Xác nhận chọn</button>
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
    <script id="filterAndSearch">
        document.addEventListener('DOMContentLoaded', function () {
            const searchInput = document.getElementById('searchInput');
            const statusFilter = document.getElementById('statusFilter');
            const statusDropdown = document.getElementById('statusDropdown');
            const memberTable = document.getElementById('memberTable');
            const refreshBtn = document.getElementById('refreshBtn');
            let currentStatus = 'all';

            statusFilter.addEventListener('click', function (e) {
                e.stopPropagation();
                statusDropdown.classList.toggle('hidden');
            });

            document.addEventListener('click', function (e) {
                if (!statusFilter.contains(e.target) && !statusDropdown.contains(e.target)) {
                    statusDropdown.classList.add('hidden');
                }
            });

            statusDropdown.addEventListener('click', function (e) {
                if (e.target.hasAttribute('data-status')) {
                    currentStatus = e.target.getAttribute('data-status');
                    statusFilter.querySelector('span').textContent = e.target.textContent;
                    statusDropdown.classList.add('hidden');
                    filterTable();
                }
            });

            searchInput.addEventListener('input', filterTable);
            refreshBtn.addEventListener('click', function () {
                searchInput.value = '';
                currentStatus = 'all';
                statusFilter.querySelector('span').textContent = 'Tất cả trạng thái';
                filterTable();
            });

            function filterTable() {
                const searchTerm = searchInput.value.toLowerCase();
                const rows = memberTable.querySelectorAll('tr');

                rows.forEach(row => {
                    const name = row.querySelector('.text-gray-900')?.textContent.toLowerCase() || '';
                    const email = row.querySelector('.text-gray-500')?.textContent.toLowerCase() || '';
                    const status = row.getAttribute('data-status');

                    const matchesSearch = name.includes(searchTerm) || email.includes(searchTerm);
                    const matchesStatus = currentStatus === 'all' || status === currentStatus;

                    row.style.display = matchesSearch && matchesStatus ? '' : 'none';
                });
            }
        });
    </script>
    <script id="modalHandler">
        document.addEventListener('DOMContentLoaded', function () {
            const modal = document.getElementById('confirmModal');
            const closeModal = document.getElementById('closeModal');
            const cancelBtn = document.getElementById('cancelBtn');
            const confirmBtn = document.getElementById('confirmBtn');
            const selectBtns = document.querySelectorAll('.select-member-btn');

            selectBtns.forEach(btn => {
                btn.addEventListener('click', function () {
                    const status = this.getAttribute('data-status');
                    if (status === 'not-eligible') {
                        Swal.fire({
                            icon: 'warning',
                            title: 'Không thể chọn',
                            text: 'Người dùng chưa đủ điều kiện. Vui lòng chọn người khác.',
                            confirmButtonText: 'OK'
                        });
                        return;
                    }

                    const memberId = this.getAttribute('data-member-id');
                    const huiId = this.getAttribute('data-hui-id');
                    const name = this.getAttribute('data-name');
                    const email = this.getAttribute('data-email');
                    const contributed = this.getAttribute('data-contributed');
                    const periods = this.getAttribute('data-periods');
                    const receive = this.getAttribute('data-receive');

                    document.getElementById('modalAvatar').textContent = name.charAt(0).toUpperCase();
                    document.getElementById('modalName').textContent = name;
                    document.getElementById('modalEmail').textContent = email;
                    document.getElementById('modalContributed').textContent = '₫' + contributed;
                    document.getElementById('modalPeriods').textContent = periods + ' kỳ';
                    document.getElementById('modalReceive').textContent = '₫' + receive;

                    confirmBtn.onclick = () => {
                        fetch('', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                            body: `action=select_draw&member_id=${memberId}&hui_id=${huiId}`
                        })
                        .then(response => {
                            if (!response.ok) {
                                return response.text().then(text => { throw new Error(text); });
                            }
                            return response.json();
                        })
                        .then(data => {
                            if (data.success) {
                                Swal.fire({
                                    icon: 'success',
                                    title: 'Chọn thành công',
                                    text: `${name} đã được chọn làm người hốt hụi cho kỳ tiếp theo.`,
                                    confirmButtonText: 'OK'
                                }).then(() => {
                                    closeModalFunc();
                                    window.location.reload();
                                });
                            } else {
                                Swal.fire({
                                    icon: 'error',
                                    title: 'Lỗi',
                                    html: data.message,
                                    confirmButtonText: 'OK'
                                });
                            }
                        })
                        .catch(error => {
                            Swal.fire({
                                icon: 'error',
                                title: 'Lỗi',
                                text: 'Không thể chọn người hốt hụi: ' + error.message,
                                confirmButtonText: 'OK'
                            });
                        });
                    };

                    modal.classList.remove('hidden');
                });
            });

            function closeModalFunc() {
                modal.classList.add('hidden');
            }

            closeModal.addEventListener('click', closeModalFunc);
            cancelBtn.addEventListener('click', closeModalFunc);
            modal.addEventListener('click', function (e) {
                if (e.target === modal) {
                    closeModalFunc();
                }
            });
        });
    </script>
</body>
</html>