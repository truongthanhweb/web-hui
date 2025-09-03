<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quản Lý Thành Viên</title>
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
<body class="bg-gray-50 min-h-screen overflow-x-hidden flex">
    <!-- Sidebar -->
    <?php
    $current_page = 'Quản Lý Thành Viên';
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
    // Xử lý form thêm thành viên
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add') {
        $name = trim($_POST['name'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $role = $_POST['role'] ?? 'member';
        $hui_id = (int)($_POST['hui_id'] ?? 0);
        $join_date = date('Y-m-d');
        // Validate
        $errors = [];
        if (!$name) {
            $errors['name'] = 'Họ và tên là bắt buộc.';
        }
        if (!$phone || !preg_match('/^0[0-9]{9}$/', $phone)) {
            $errors['phone'] = 'Số điện thoại không hợp lệ (phải bắt đầu bằng 0 và có 10 số).';
        }
        if ($email && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Email không hợp lệ.';
        }
        if (!$role || !in_array($role, ['owner', 'member'])) {
            $errors['role'] = 'Vai trò không hợp lệ.';
        }
        if ($hui_id <= 0) {
            $errors['hui_id'] = 'Vui lòng chọn dây hụi.';
        } else {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM hui WHERE id = ?");
            $stmt->execute([$hui_id]);
            if ($stmt->fetchColumn() == 0) {
                $errors['hui_id'] = 'Dây hụi không tồn tại.';
            }
        }
        if (empty($errors)) {
            try {
                $stmt = $pdo->prepare("
                    INSERT INTO members (hui_id, name, phone, email, join_date, role, status, paid_periods, customer_type)
                    VALUES (?, ?, ?, ?, ?, ?, 'participating', 0, 'regular')
                ");
                $stmt->execute([$hui_id, $name, $phone, $email, $join_date, $role]);
                echo "<script>
                    Swal.fire({
                        icon: 'success',
                        title: 'Thêm thành viên thành công',
                        text: 'Thành viên đã được thêm vào dây hụi.',
                        confirmButtonText: 'OK'
                    }).then((result) => {
                        if (result.isConfirmed) {
                            window.location.href = './index.php';
                        }
                    });
                </script>";
                exit;
            } catch (PDOException $e) {
                $errors['database'] = 'Lỗi khi thêm thành viên: ' . $e->getMessage();
            }
        }
        if (!empty($errors)) {
            $error_message = implode('<br>', array_values($errors));
            echo "<script>
                Swal.fire({
                    icon: 'error',
                    title: 'Lỗi',
                    html: '$error_message',
                    confirmButtonText: 'OK'
                });
            </script>";
        }
    }
    // Xử lý chỉnh sửa thành viên qua AJAX
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'edit') {
        ob_start(); // Bắt đầu bộ đệm đầu ra
        header('Content-Type: application/json; charset=utf-8');
        $id = (int)($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $role = $_POST['role'] ?? 'member';
        $hui_id = (int)($_POST['hui_id'] ?? 0);
        $errors = [];
        if ($id <= 0) {
            $errors['id'] = 'ID thành viên không hợp lệ.';
        }
        if (!$name) {
            $errors['name'] = 'Họ và tên là bắt buộc.';
        }
        if (!$phone || !preg_match('/^0[0-9]{9}$/', $phone)) {
            $errors['phone'] = 'Số điện thoại không hợp lệ (phải bắt đầu bằng 0 và có 10 số).';
        }
        if ($email && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Email không hợp lệ.';
        }
        if (!$role || !in_array($role, ['owner', 'member'])) {
            $errors['role'] = 'Vai trò không hợp lệ.';
        }
        if ($hui_id <= 0) {
            $errors['hui_id'] = 'Vui lòng chọn dây hụi.';
        } else {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM hui WHERE id = ?");
            $stmt->execute([$hui_id]);
            if ($stmt->fetchColumn() == 0) {
                $errors['hui_id'] = 'Dây hụi không tồn tại.';
            }
        }
        ob_clean(); // Xóa bộ đệm trước khi trả về JSON
        if (empty($errors)) {
            try {
                $stmt = $pdo->prepare("
                    UPDATE members
                    SET name = ?, phone = ?, email = ?, role = ?, hui_id = ?
                    WHERE id = ?
                ");
                $stmt->execute([$name, $phone, $email, $role, $hui_id, $id]);
                echo json_encode(['success' => true]);
            } catch (PDOException $e) {
                echo json_encode(['success' => false, 'message' => 'Lỗi khi cập nhật thành viên: ' . $e->getMessage()]);
            }
        } else {
            echo json_encode(['success' => false, 'message' => implode('<br>', array_values($errors))]);
        }
        exit;
    }
    // Xử lý chọn người hốt hụi
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'select_draw') {
        ob_start();
        header('Content-Type: application/json; charset=utf-8');
        $member_id = (int)($_POST['member_id'] ?? 0);
        $hui_id = (int)($_POST['hui_id'] ?? 0);
        $errors = [];
        if ($member_id <= 0 || $hui_id <= 0) {
            $errors['id'] = 'ID thành viên hoặc dây hụi không hợp lệ.';
        } else {
            $stmt = $pdo->prepare("
                SELECT m.paid_periods, h.periods, COALESCE(SUM(t.amount), 0) as debt_amount
                FROM members m
                LEFT JOIN transaction t ON m.id = t.member_id AND t.hui_id = m.hui_id AND t.status = 'overdue'
                LEFT JOIN hui h ON m.hui_id = h.id
                WHERE m.id = ? AND m.hui_id = ?
            ");
            $stmt->execute([$member_id, $hui_id]);
            $data = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($data['paid_periods'] < 10) {
                $errors['eligible'] = 'Thành viên chưa tham gia đủ 10 kỳ.';
            }
            if ($data['debt_amount'] > 0) {
                $errors['eligible'] = 'Thành viên có khoản nợ quá hạn.';
            }
            if ($data['paid_periods'] >= $data['periods']) {
                $errors['eligible'] = 'Thành viên đã hoàn thành chu kỳ.';
            }
        }
        ob_clean();
        if (empty($errors)) {
            try {
                $stmt = $pdo->prepare("
                    INSERT INTO hui_draw (hui_id, member_id, amount, draw_date, status)
                    VALUES (?, ?, ?, NOW(), 'pending')
                ");
                $stmt->execute([$hui_id, $member_id, 0]);
                echo json_encode(['success' => true]);
            } catch (PDOException $e) {
                echo json_encode(['success' => false, 'message' => 'Lỗi khi chọn người hốt hụi: ' . $e->getMessage()]);
            }
        } else {
            echo json_encode(['success' => false, 'message' => implode('<br>', array_values($errors))]);
        }
        exit;
    }
    // Lấy danh sách dây hụi
    $stmt = $pdo->query("SELECT id, name FROM hui ORDER BY name");
    $hui_list = $stmt->fetchAll(PDO::FETCH_ASSOC);
    // Xử lý phân trang
    $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
    $per_page = 8;
    $offset = ($page - 1) * $per_page;
    $stmt = $pdo->query("SELECT COUNT(*) FROM members");
    $total_members = $stmt->fetchColumn();
    $total_pages = ceil($total_members / $per_page);
    $stmt = $pdo->prepare("
        SELECT m.id, m.name, m.phone, m.email, m.role, m.status, m.join_date, m.hui_id, m.paid_periods, h.name as hui_name, h.amount_per_period, h.periods
        FROM members m
        LEFT JOIN hui h ON m.hui_id = h.id
        ORDER BY m.join_date DESC
        LIMIT ? OFFSET ?
    ");
    $stmt->bindValue(1, $per_page, PDO::PARAM_INT);
    $stmt->bindValue(2, $offset, PDO::PARAM_INT);
    $stmt->execute();
    $members = $stmt->fetchAll(PDO::FETCH_ASSOC);
    // Lấy lịch sử giao dịch và các thông tin tài chính
    foreach ($members as &$member) {
        $stmt = $pdo->prepare("
            SELECT t.id, t.type, t.amount, t.payment_time, t.method, t.status
            FROM transaction t
            WHERE t.member_id = ? AND t.hui_id = ?
            ORDER BY t.payment_time DESC
        ");
        $stmt->execute([$member['id'], $member['hui_id']]);
        $member['transactions'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        // Tính tổng đóng góp
        $stmt = $pdo->prepare("
            SELECT COALESCE(SUM(amount), 0) as total_contributed
            FROM transaction
            WHERE member_id = ? AND hui_id = ? AND status = 'success' AND type = 'income'
        ");
        $stmt->execute([$member['id'], $member['hui_id']]);
        $member['total_contributed'] = $stmt->fetchColumn();
        // Tính tổng rút
        $stmt = $pdo->prepare("
            SELECT COALESCE(SUM(amount), 0) as total_withdrawn
            FROM transaction
            WHERE member_id = ? AND hui_id = ? AND status = 'success' AND type = 'withdraw'
        ");
        $stmt->execute([$member['id'], $member['hui_id']]);
        $member['total_withdrawn'] = $stmt->fetchColumn();
        // Tính dư nợ hiện tại
        $member['current_balance'] = $member['total_contributed'] - $member['total_withdrawn'];
        // Tính nợ quá hạn
        $stmt = $pdo->prepare("
            SELECT COALESCE(SUM(amount), 0) as debt_amount
            FROM transaction
            WHERE member_id = ? AND hui_id = ? AND status = 'overdue'
        ");
        $stmt->execute([$member['id'], $member['hui_id']]);
        $member['debt_amount'] = $stmt->fetchColumn();
        $member['eligible'] = ($member['paid_periods'] >= 10 && $member['debt_amount'] == 0 && $member['status'] === 'participating');
    }
    unset($member);
    ?>
    <!-- Overlay -->
    <div id="overlay" class="fixed inset-0 bg-black bg-opacity-50 z-40 hidden lg:hidden"></div>
    <!-- Main Content -->
    <div class="lg:ml-64 min-h-screen w-full">
        <header class="bg-white shadow-sm border-b">
            <div class="flex items-center justify-between px-6 py-4">
                <div class="flex items-center">
                    <button id="menuButton" class="lg:hidden w-8 h-8 flex items-center justify-center mr-4">
                        <i class="ri-menu-line text-gray-600"></i>
                    </button>
                    <div>
                        <h1 class="text-2xl font-bold text-gray-800">Quản Lý Thành Viên</h1>
                        <p class="text-sm text-gray-600">Quản lý và theo dõi thành viên dây hụi</p>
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
        <div class="p-6">
            <div class="bg-white rounded-lg shadow-sm p-6 mb-6">
                <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between space-y-4 lg:space-y-0">
                    <div class="flex flex-col sm:flex-row space-y-3 sm:space-y-0 sm:space-x-4 flex-1">
                        <div class="relative flex-1 max-w-md">
                            <input type="text" id="searchInput" placeholder="Tìm kiếm thành viên..." class="w-full pl-10 pr-4 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary focus:border-transparent">
                            <div class="absolute inset-y-0 left-0 pl-3 flex items-center">
                                <i class="ri-search-line text-gray-400"></i>
                            </div>
                        </div>
                        <div class="relative">
                            <select id="statusFilter" class="appearance-none bg-white border border-gray-300 rounded-lg px-4 py-2 pr-8 text-sm focus:ring-2 focus:ring-primary focus:border-transparent">
                                <option value="">Tất cả trạng thái</option>
                                <option value="participating">Đang tham gia</option>
                                <option value="withdrawn">Đã rời đi</option>
                            </select>
                            <div class="absolute inset-y-0 right-0 pr-3 flex items-center pointer-events-none">
                                <i class="ri-arrow-down-s-line text-gray-400"></i>
                            </div>
                        </div>
                        <div class="relative">
                            <select id="roleFilter" class="appearance-none bg-white border border-gray-300 rounded-lg px-4 py-2 pr-8 text-sm focus:ring-2 focus:ring-primary focus:border-transparent">
                                <option value="">Tất cả vai trò</option>
                                <option value="owner">Chủ hụi</option>
                                <option value="member">Thành viên</option>
                            </select>
                            <div class="absolute inset-y-0 right-0 pr-3 flex items-center pointer-events-none">
                                <i class="ri-arrow-down-s-line text-gray-400"></i>
                            </div>
                        </div>
                    </div>
                    <button id="addMemberBtn" class="px-6 py-2 bg-primary text-white rounded-button text-sm whitespace-nowrap hover:bg-blue-700 !rounded-button">
                        <i class="ri-add-line mr-2"></i>Thêm Thành Viên Mới
                    </button>
                </div>
            </div>
            <div class="bg-white rounded-lg shadow-sm">
                <div class="overflow-x-auto">
                    <table class="w-full">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Thành viên</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Số điện thoại</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Email</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Vai trò</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Trạng thái</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Ngày tham gia</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Thao tác</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200" id="tableBody">
                            <?php foreach ($members as $member): ?>
                            <tr data-member='<?php echo json_encode($member); ?>'>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="flex items-center">
                                        <div class="w-10 h-10 bg-blue-500 rounded-full flex items-center justify-center mr-3">
                                            <span class="text-white font-medium text-sm"><?php echo strtoupper(substr($member['name'], 0, 2)); ?></span>
                                        </div>
                                        <div>
                                            <div class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($member['name']); ?></div>
                                            <div class="text-sm text-gray-500"><?php echo htmlspecialchars($member['hui_name'] ?: 'Chưa tham gia dây hụi'); ?></div>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?php echo htmlspecialchars($member['phone']); ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?php echo htmlspecialchars($member['email'] ?: 'N/A'); ?></td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <span class="px-3 py-1 text-xs font-medium rounded-full <?php echo $member['role'] === 'owner' ? 'bg-purple-100 text-purple-800' : 'bg-blue-100 text-blue-800'; ?>">
                                        <?php echo $member['role'] === 'owner' ? 'Chủ hụi' : 'Thành viên'; ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <span class="px-3 py-1 text-xs font-medium rounded-full <?php echo $member['status'] === 'participating' ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-800'; ?>">
                                        <?php echo $member['status'] === 'participating' ? 'Đang tham gia' : 'Đã rời đi'; ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500"><?php echo date('d/m/Y', strtotime($member['join_date'])); ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm space-x-2">
                                    <button class="text-primary hover:text-blue-700 !rounded-button" onclick="viewMember(<?php echo $member['id']; ?>)">
                                        <i class="ri-eye-line"></i>
                                    </button>
                                    <button class="text-gray-600 hover:text-gray-800 !rounded-button" onclick="editMember(<?php echo $member['id']; ?>)">
                                        <i class="ri-edit-line"></i>
                                    </button>
                                    <button class="text-red-600 hover:text-red-800 !rounded-button" onclick="deleteMember(<?php echo $member['id']; ?>)">
                                        <i class="ri-delete-bin-line"></i>
                                    </button>
                                    <button id="printBtn_<?php echo $member['id']; ?>" class="text-secondary hover:text-blue-700 !rounded-button" onclick="openPrintModal(<?php echo $member['id']; ?>)">
                                        <i class="ri-printer-line"></i>
                                    </button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="px-6 py-3 bg-gray-50 border-t border-gray-200">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between">
                        <div class="text-sm text-gray-700 mb-4 sm:mb-0">
                            Hiển thị <span class="font-medium"><?php echo $offset + 1; ?></span> đến <span class="font-medium"><?php echo min($offset + $per_page, $total_members); ?></span> trong tổng số <span class="font-medium"><?php echo $total_members; ?></span> thành viên
                        </div>
                        <div class="flex space-x-2">
                            <a href="?page=<?php echo max(1, $page - 1); ?>" class="px-3 py-1 text-sm bg-gray-100 text-gray-600 rounded-button whitespace-nowrap hover:bg-gray-200 !rounded-button <?php echo $page <= 1 ? 'opacity-50 pointer-events-none' : ''; ?>">Trước</a>
                            <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                            <a href="?page=<?php echo $i; ?>" class="px-3 py-1 text-sm <?php echo $i == $page ? 'bg-primary text-white' : 'bg-gray-100 text-gray-600'; ?> rounded-button whitespace-nowrap hover:bg-gray-200 !rounded-button"><?php echo $i; ?></a>
                            <?php endfor; ?>
                            <a href="?page=<?php echo min($total_pages, $page + 1); ?>" class="px-3 py-1 text-sm bg-gray-100 text-gray-600 rounded-button whitespace-nowrap hover:bg-gray-200 !rounded-button <?php echo $page >= $total_pages ? 'opacity-50 pointer-events-none' : ''; ?>">Sau</a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <!-- Modal thêm thành viên -->
        <div id="addMemberModal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden">
            <div class="flex items-center justify-center min-h-screen p-4">
                <div class="bg-white rounded-lg shadow-xl max-w-md w-full">
                    <div class="flex items-center justify-between p-6 border-b">
                        <h3 class="text-lg font-semibold text-gray-900">Thêm Thành Viên Mới</h3>
                        <button id="closeAddModal" class="w-6 h-6 flex items-center justify-center text-gray-400 hover:text-gray-600">
                            <i class="ri-close-line"></i>
                        </button>
                    </div>
                    <form id="addMemberForm" method="POST" class="p-6 space-y-4">
                        <input type="hidden" name="action" value="add">
                        <div>
                            <label for="add_name" class="block text-sm font-medium text-gray-700 mb-2">Họ và tên</label>
                            <input type="text" id="add_name" name="name" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary focus:border-transparent" placeholder="Nhập họ và tên" required>
                            <p class="error-message text-xs text-red-600 mt-1 hidden"></p>
                        </div>
                        <div>
                            <label for="add_phone" class="block text-sm font-medium text-gray-700 mb-2">Số điện thoại</label>
                            <input type="tel" id="add_phone" name="phone" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary focus:border-transparent" placeholder="Nhập số điện thoại" required>
                            <p class="error-message text-xs text-red-600 mt-1 hidden"></p>
                        </div>
                        <div>
                            <label for="add_email" class="block text-sm font-medium text-gray-700 mb-2">Email</label>
                            <input type="email" id="add_email" name="email" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary focus:border-transparent" placeholder="Nhập địa chỉ email">
                            <p class="error-message text-xs text-red-600 mt-1 hidden"></p>
                        </div>
                        <div>
                            <label for="add_role" class="block text-sm font-medium text-gray-700 mb-2">Vai trò</label>
                            <div class="relative">
                                <select id="add_role" name="role" class="appearance-none w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary focus:border-transparent pr-8" required>
                                    <option value="member">Thành viên</option>
                                    <option value="owner">Chủ hụi</option>
                                </select>
                                <div class="absolute inset-y-0 right-0 pr-3 flex items-center pointer-events-none">
                                    <i class="ri-arrow-down-s-line text-gray-400"></i>
                                </div>
                            </div>
                            <p class="error-message text-xs text-red-600 mt-1 hidden"></p>
                        </div>
                        <div>
                            <label for="add_hui_id" class="block text-sm font-medium text-gray-700 mb-2">Dây hụi</label>
                            <div class="relative">
                                <select id="add_hui_id" name="hui_id" class="appearance-none w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary focus:border-transparent pr-8" required>
                                    <option value="">Chọn dây hụi</option>
                                    <?php foreach ($hui_list as $hui): ?>
                                    <option value="<?php echo $hui['id']; ?>"><?php echo htmlspecialchars($hui['name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="absolute inset-y-0 right-0 pr-3 flex items-center pointer-events-none">
                                    <i class="ri-arrow-down-s-line text-gray-400"></i>
                                </div>
                            </div>
                            <p class="error-message text-xs text-red-600 mt-1 hidden"></p>
                        </div>
                        <div class="flex space-x-3 pt-4">
                            <button type="button" id="cancelAddBtn" class="flex-1 px-4 py-2 border border-gray-300 text-gray-700 rounded-button text-sm hover:bg-gray-50 !rounded-button whitespace-nowrap">Hủy</button>
                            <button type="submit" class="flex-1 px-4 py-2 bg-primary text-white rounded-button text-sm hover:bg-blue-700 !rounded-button whitespace-nowrap">Thêm Thành Viên</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        <!-- Modal chỉnh sửa thành viên -->
        <div id="editMemberModal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden">
            <div class="flex items-center justify-center min-h-screen p-4">
                <div class="bg-white rounded-lg shadow-xl max-w-md w-full">
                    <div class="flex items-center justify-between p-6 border-b">
                        <h3 class="text-lg font-semibold text-gray-900">Chỉnh Sửa Thành Viên</h3>
                        <button id="closeEditModal" class="w-6 h-6 flex items-center justify-center text-gray-400 hover:text-gray-600">
                            <i class="ri-close-line"></i>
                        </button>
                    </div>
                    <form id="editMemberForm" class="p-6 space-y-4">
                        <input type="hidden" name="action" value="edit">
                        <input type="hidden" id="edit_id" name="id">
                        <div>
                            <label for="edit_name" class="block text-sm font-medium text-gray-700 mb-2">Họ và tên</label>
                            <input type="text" id="edit_name" name="name" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary focus:border-transparent" placeholder="Nhập họ và tên" required>
                            <p class="error-message text-xs text-red-600 mt-1 hidden"></p>
                        </div>
                        <div>
                            <label for="edit_phone" class="block text-sm font-medium text-gray-700 mb-2">Số điện thoại</label>
                            <input type="tel" id="edit_phone" name="phone" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary focus:border-transparent" placeholder="Nhập số điện thoại" required>
                            <p class="error-message text-xs text-red-600 mt-1 hidden"></p>
                        </div>
                        <div>
                            <label for="edit_email" class="block text-sm font-medium text-gray-700 mb-2">Email</label>
                            <input type="email" id="edit_email" name="email" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary focus:border-transparent" placeholder="Nhập địa chỉ email">
                            <p class="error-message text-xs text-red-600 mt-1 hidden"></p>
                        </div>
                        <div>
                            <label for="edit_role" class="block text-sm font-medium text-gray-700 mb-2">Vai trò</label>
                            <div class="relative">
                                <select id="edit_role" name="role" class="appearance-none w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary focus:border-transparent pr-8" required>
                                    <option value="member">Thành viên</option>
                                    <option value="owner">Chủ hụi</option>
                                </select>
                                <div class="absolute inset-y-0 right-0 pr-3 flex items-center pointer-events-none">
                                    <i class="ri-arrow-down-s-line text-gray-400"></i>
                                </div>
                            </div>
                            <p class="error-message text-xs text-red-600 mt-1 hidden"></p>
                        </div>
                        <div>
                            <label for="edit_hui_id" class="block text-sm font-medium text-gray-700 mb-2">Dây hụi</label>
                            <div class="relative">
                                <select id="edit_hui_id" name="hui_id" class="appearance-none w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary focus:border-transparent pr-8" required>
                                    <option value="">Chọn dây hụi</option>
                                    <?php foreach ($hui_list as $hui): ?>
                                    <option value="<?php echo $hui['id']; ?>"><?php echo htmlspecialchars($hui['name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="absolute inset-y-0 right-0 pr-3 flex items-center pointer-events-none">
                                    <i class="ri-arrow-down-s-line text-gray-400"></i>
                                </div>
                            </div>
                            <p class="error-message text-xs text-red-600 mt-1 hidden"></p>
                        </div>
                        <div class="flex space-x-3 pt-4">
                            <button type="button" id="cancelEditBtn" class="flex-1 px-4 py-2 border border-gray-300 text-gray-700 rounded-button text-sm hover:bg-gray-50 !rounded-button whitespace-nowrap">Hủy</button>
                            <button type="submit" class="flex-1 px-4 py-2 bg-primary text-white rounded-button text-sm hover:bg-blue-700 !rounded-button whitespace-nowrap">Lưu</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        <!-- Modal xem chi tiết thành viên -->
        <div id="viewMemberModal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden">
            <div class="flex items-center justify-center min-h-screen p-4">
                <div class="bg-white rounded-lg shadow-xl max-w-2xlw-full">
                    <div class="flex items-center justify-between p-6 border-b">
                        <h3 class="text-lg font-semibold text-gray-900">Chi Tiết Thành Viên</h3>
                        <button id="closeViewModal" class="w-6 h-6 flex items-center justify-center text-gray-400 hover:text-gray-600">
                            <i class="ri-close-line"></i>
                        </button>
                    </div>
                    <div class="p-6 space-y-6">
                        <div>
                            <h4 class="text-md font-medium text-gray-800 mb-2">Thông tin cơ bản</h4>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <p class="text-sm font-medium text-gray-700">Họ và tên:</p>
                                    <p id="view_name" class="text-sm text-gray-900"></p>
                                </div>
                                <div>
                                    <p class="text-sm font-medium text-gray-700">Số điện thoại:</p>
                                    <p id="view_phone" class="text-sm text-gray-900"></p>
                                </div>
                                <div>
                                    <p class="text-sm font-medium text-gray-700">Email:</p>
                                    <p id="view_email" class="text-sm text-gray-900"></p>
                                </div>
                                <div>
                                    <p class="text-sm font-medium text-gray-700">Vai trò:</p>
                                    <p id="view_role" class="text-sm text-gray-900"></p>
                                </div>
                                <div>
                                    <p class="text-sm font-medium text-gray-700">Trạng thái:</p>
                                    <p id="view_status" class="text-sm text-gray-900"></p>
                                </div>
                                <div>
                                    <p class="text-sm font-medium text-gray-700">Ngày tham gia:</p>
                                    <p id="view_join_date" class="text-sm text-gray-900"></p>
                                </div>
                            </div>
                        </div>
                        <div>
                            <h4 class="text-md font-medium text-gray-800 mb-2">Dây hụi tham gia</h4>
                            <p id="view_hui_name" class="text-sm text-gray-900"></p>
                        </div>
                        <div>
                            <h4 class="text-md font-medium text-gray-800 mb-2">Tổng số tiền đã đóng</h4>
                            <p id="view_total_contributed" class="text-sm text-gray-900"></p>
                        </div>
                        <div>
                            <h4 class="text-md font-medium text-gray-800 mb-2">Tổng số tiền đã rút</h4>
                            <p id="view_total_withdrawn" class="text-sm text-gray-900"></p>
                        </div>
                        <div>
                            <h4 class="text-md font-medium text-gray-800 mb-2">Dư nợ hiện tại</h4>
                            <p id="view_current_balance" class="text-sm text-gray-900"></p>
                        </div>
                        <div>
                            <h4 class="text-md font-medium text-gray-800 mb-2">Lịch sử đóng góp</h4>
                            <div class="overflow-x-auto">
                                <table class="w-full">
                                    <thead class="bg-gray-50">
                                        <tr>
                                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Loại</th>
                                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Số tiền</th>
                                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Thời gian</th>
                                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Phương thức</th>
                                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Trạng thái</th>
                                        </tr>
                                    </thead>
                                    <tbody id="view_transactions" class="divide-y divide-gray-200"></tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <!-- Modal Print -->
        <div id="printModal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden">
            <div class="flex items-center justify-center min-h-screen p-4">
                <div class="bg-white rounded-lg shadow-xl max-w-md w-full">
                    <div class="flex items-center justify-between p-6 border-b">
                        <h3 class="text-lg font-semibold text-gray-900">Thông tin thanh toán</h3>
                        <button id="closePrintModal" class="w-6 h-6 flex items-center justify-center text-gray-400 hover:text-gray-600">
                            <i class="ri-close-line"></i>
                        </button>
                    </div>
                    <div class="p-6">
                        <div class="overflow-x-auto">
                            <table class="w-full">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Thông tin</th>
                                        <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Giá trị</th>
                                    </tr>
                                </thead>
                                <tbody id="print_table_body" class="divide-y divide-gray-200">
                                    <tr>
                                        <td class="px-4 py-2 text-sm font-medium text-gray-700">Số tiền phải đóng kỳ tới</td>
                                        <td id="print_next_period_amount" class="px-4 py-2 text-sm text-gray-900"></td>
                                    </tr>
                                    <tr id="print_debt_row" style="display: none;">
                                        <td class="px-4 py-2 text-sm font-medium text-gray-700">Số tiền đang nợ</td>
                                        <td id="print_debt_amount_value" class="px-4 py-2 text-sm text-gray-900"></td>
                                    </tr>
                                    <tr>
                                        <td class="px-4 py-2 text-sm font-medium text-gray-700">Trạng thái đủ điều kiện hốt hụi</td>
                                        <td id="print_eligible" class="px-4 py-2 text-sm text-gray-900"></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <div class="flex justify-end space-x-4 mt-4">
                            <button id="selectDrawBtn" class="px-4 py-2 bg-green-600 text-white rounded-button text-sm hover:bg-green-700 !rounded-button">Chọn người hốt hụi</button>
                            <button id="printBtnReal" class="px-4 py-2 bg-primary text-white rounded-button text-sm hover:bg-blue-700 !rounded-button">In</button>
                            <button id="closePrintBtn" class="px-4 py-2 border border-gray-300 text-gray-700 rounded-button text-sm hover:bg-gray-50 !rounded-button">Đóng</button>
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
            const roleFilter = document.getElementById('roleFilter');
            const tableBody = document.getElementById('tableBody');
            const rows = Array.from(tableBody.querySelectorAll('tr'));
            function filterTable() {
                const searchTerm = searchInput.value.toLowerCase();
                const statusValue = statusFilter.value;
                const roleValue = roleFilter.value;
                rows.forEach(row => {
                    const name = row.querySelector('.text-sm.font-medium.text-gray-900').textContent.toLowerCase();
                    const statusElement = row.querySelectorAll('.px-3.py-1.text-xs.font-medium')[0];
                    const status = statusElement.textContent.includes('Đang tham gia') ? 'participating' : 'withdrawn';
                    const roleElement = row.querySelectorAll('.px-3.py-1.text-xs.font-medium')[1];
                    const role = roleElement.textContent.includes('Chủ hụi') ? 'owner' : 'member';
                    const matchesSearch = name.includes(searchTerm);
                    const matchesStatus = !statusValue || status === statusValue;
                    const matchesRole = !roleValue || role === roleValue;
                    if (matchesSearch && matchesStatus && matchesRole) {
                        row.style.display = '';
                    } else {
                        row.style.display = 'none';
                    }
                });
            }
            searchInput.addEventListener('input', filterTable);
            statusFilter.addEventListener('change', filterTable);
            roleFilter.addEventListener('change', filterTable);
        });
    </script>
    <script id="memberModal">
        document.addEventListener('DOMContentLoaded', function () {
            const addMemberBtn = document.getElementById('addMemberBtn');
            const addMemberModal = document.getElementById('addMemberModal');
            const closeAddModal = document.getElementById('closeAddModal');
            const cancelAddBtn = document.getElementById('cancelAddBtn');
            const addForm = document.getElementById('addMemberForm');
            const editMemberModal = document.getElementById('editMemberModal');
            const closeEditModal = document.getElementById('closeEditModal');
            const cancelEditBtn = document.getElementById('cancelEditBtn');
            const editForm = document.getElementById('editMemberForm');
            const viewMemberModal = document.getElementById('viewMemberModal');
            const closeViewModal = document.getElementById('closeViewModal');
            const printModal = document.getElementById('printModal');
            const closePrintModal = document.getElementById('closePrintModal');
            const closePrintBtn = document.getElementById('closePrintBtn');
            const printBtnReal = document.getElementById('printBtnReal');
            const selectDrawBtn = document.getElementById('selectDrawBtn');
            const addInputs = Array.from(addForm.querySelectorAll('input[id], select[id]'));
            const editInputs = Array.from(editForm.querySelectorAll('input[id], select[id]'));
            const addErrors = {};
            const editErrors = {};
            addInputs.forEach(input => {
                addErrors[input.id] = input.parentElement.querySelector('.error-message') || document.createElement('p');
                addErrors[input.id].className = 'error-message text-xs text-red-600 mt-1 hidden';
                input.parentElement.appendChild(addErrors[input.id]);
            });
            editInputs.forEach(input => {
                editErrors[input.id] = input.parentElement.querySelector('.error-message') || document.createElement('p');
                editErrors[input.id].className = 'error-message text-xs text-red-600 mt-1 hidden';
                input.parentElement.appendChild(editErrors[input.id]);
            });
            function validateField(input, errors) {
                if (!input) {
                    console.warn('Input element is null, skipping validation');
                    return true;
                }
                const value = input.value.trim();
                let isValid = true;
                errors[input.id].classList.add('hidden');
                if (input.required && !value) {
                    errors[input.id].textContent = 'Trường này là bắt buộc';
                    errors[input.id].classList.remove('hidden');
                    isValid = false;
                } else if (input.id.includes('phone')) {
                    const phoneRegex = /^0[0-9]{9}$/;
                    if (!phoneRegex.test(value)) {
                        errors[input.id].textContent = 'Số điện thoại không hợp lệ (phải bắt đầu bằng 0 và có 10 số)';
                        errors[input.id].classList.remove('hidden');
                        isValid = false;
                    }
                } else if (input.id.includes('email') && value) {
                    const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
                    if (!emailRegex.test(value)) {
                        errors[input.id].textContent = 'Email không hợp lệ';
                        errors[input.id].classList.remove('hidden');
                        isValid = false;
                    }
                } else if (input.id.includes('role')) {
                    if (!['owner', 'member'].includes(value)) {
                        errors[input.id].textContent = 'Vai trò không hợp lệ';
                        errors[input.id].classList.remove('hidden');
                        isValid = false;
                    }
                } else if (input.id.includes('hui_id')) {
                    if (!value) {
                        errors[input.id].textContent = 'Vui lòng chọn dây hụi';
                        errors[input.id].classList.remove('hidden');
                        isValid = false;
                    }
                }
                return isValid;
            }
            addInputs.forEach(input => {
                input.addEventListener('input', () => validateField(input, addErrors));
                input.addEventListener('change', () => validateField(input, addErrors));
            });
            editInputs.forEach(input => {
                input.addEventListener('input', () => validateField(input, editErrors));
                input.addEventListener('change', () => validateField(input, editErrors));
            });
            function openAddModal() {
                addMemberModal.classList.remove('hidden');
            }
            function closeAddModalFunc() {
                addMemberModal.classList.add('hidden');
                addForm.reset();
                Object.values(addErrors).forEach(error => error.classList.add('hidden'));
            }
            function openEditModal(memberData) {
                document.getElementById('edit_id').value = memberData.id;
                document.getElementById('edit_name').value = memberData.name;
                document.getElementById('edit_phone').value = memberData.phone;
                document.getElementById('edit_email').value = memberData.email || '';
                document.getElementById('edit_role').value = memberData.role;
                document.getElementById('edit_hui_id').value = memberData.hui_id || '';
                editMemberModal.classList.remove('hidden');
            }
            function closeEditModalFunc() {
                editMemberModal.classList.add('hidden');
                editForm.reset();
                Object.values(editErrors).forEach(error => error.classList.add('hidden'));
            }
            function openViewModal(memberData) {
                document.getElementById('view_name').textContent = memberData.name;
                document.getElementById('view_phone').textContent = memberData.phone;
                document.getElementById('view_email').textContent = memberData.email || 'N/A';
                document.getElementById('view_role').textContent = memberData.role === 'owner' ? 'Chủ hụi' : 'Thành viên';
                document.getElementById('view_status').textContent = memberData.status === 'participating' ? 'Đang tham gia' : 'Đã rời đi';
                document.getElementById('view_join_date').textContent = new Date(memberData.join_date).toLocaleDateString('vi-VN');
                document.getElementById('view_hui_name').textContent = memberData.hui_name || 'Chưa tham gia dây hụi';
                document.getElementById('view_total_contributed').textContent = '₫' + Number(memberData.total_contributed).toLocaleString('vi-VN');
                document.getElementById('view_total_withdrawn').textContent = '₫' + Number(memberData.total_withdrawn).toLocaleString('vi-VN');
                document.getElementById('view_current_balance').textContent = '₫' + Number(memberData.current_balance).toLocaleString('vi-VN');
                const transactionsTable = document.getElementById('view_transactions');
                transactionsTable.innerHTML = '';
                memberData.transactions.forEach(t => {
                    const row = document.createElement('tr');
                    row.innerHTML = `
                        <td class="px-4 py-2 text-sm text-gray-900">${t.type === 'income' ? 'Nộp tiền' : 'Rút tiền'}</td>
                        <td class="px-4 py-2 text-sm text-gray-900">₫${Number(t.amount).toLocaleString('vi-VN')}</td>
                        <td class="px-4 py-2 text-sm text-gray-900">${new Date(t.payment_time).toLocaleString('vi-VN')}</td>
                        <td class="px-4 py-2 text-sm text-gray-900">${t.method === 'bank_transfer' ? 'Chuyển khoản' : t.method === 'cash' ? 'Tiền mặt' : t.method}</td>
                        <td class="px-4 py-2 text-sm text-gray-900">${t.status === 'success' ? 'Thành công' : t.status === 'overdue' ? 'Quá hạn' : t.status}</td>
                    `;
                    transactionsTable.appendChild(row);
                });
                viewMemberModal.classList.remove('hidden');
            }
            function closeViewModalFunc() {
                viewMemberModal.classList.add('hidden');
            }
            
            function openPrintModal(memberId) {
    const row = Array.from(document.querySelectorAll('#tableBody tr')).find(row => {
        const memberData = JSON.parse(row.getAttribute('data-member') || '{}');
        return memberData.id == memberId;
    });

    if (row) {
        const memberData = JSON.parse(row.getAttribute('data-member') || '{}');
        const nextPeriodAmount = memberData.paid_periods < memberData.periods ? memberData.amount_per_period : 0;
        const eligible = memberData.eligible ? 'Đủ điều kiện' : 'Không đủ điều kiện';

        // Cập nhật nội dung bảng trong modal in
        document.getElementById('print_table_body').innerHTML = `
            <tr>
                <td class="px-4 py-2 text-sm font-medium text-gray-700">Số tiền phải đóng kỳ tới</td>
                <td class="px-4 py-2 text-sm text-gray-900">₫${Number(nextPeriodAmount).toLocaleString('vi-VN')}</td>
            </tr>
            <tr ${memberData.debt_amount > 0 ? '' : 'style="display: none;"'}>
                <td class="px-4 py-2 text-sm font-medium text-gray-700">Số tiền đang nợ</td>
                <td class="px-4 py-2 text-sm text-gray-900">₫${Number(memberData.debt_amount).toLocaleString('vi-VN')}</td>
            </tr>
            <tr>
                <td class="px-4 py-2 text-sm font-medium text-gray-700">Tổng số tiền đã đóng</td>
                <td class="px-4 py-2 text-sm text-gray-900">₫${Number(memberData.total_contributed).toLocaleString('vi-VN')}</td>
            </tr>
            <tr>
                <td class="px-4 py-2 text-sm font-medium text-gray-700">Tổng số tiền đã rút</td>
                <td class="px-4 py-2 text-sm text-gray-900">₫${Number(memberData.total_withdrawn).toLocaleString('vi-VN')}</td>
            </tr>
            <tr>
                <td class="px-4 py-2 text-sm font-medium text-gray-700">Dư nợ hiện tại</td>
                <td class="px-4 py-2 text-sm text-gray-900">₫${Number(memberData.current_balance).toLocaleString('vi-VN')}</td>
            </tr>
            <tr>
                <td class="px-4 py-2 text-sm font-medium text-gray-700">Trạng thái đủ điều kiện hốt hụi</td>
                <td class="px-4 py-2 text-sm text-gray-900">${eligible}</td>
            </tr>
        `;

        // Vô hiệu hóa nút chọn hốt hụi nếu thành viên không đủ điều kiện
        const selectDrawBtn = document.getElementById('selectDrawBtn');
        selectDrawBtn.disabled = !memberData.eligible;

        // Xử lý sự kiện khi nhấn nút chọn hốt hụi
        selectDrawBtn.onclick = () => {
            fetch('./index.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `action=select_draw&member_id=${memberData.id}&hui_id=${memberData.hui_id}`
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Chọn thành công',
                        text: 'Thành viên đã được chọn làm người hốt hụi trong kỳ tới.',
                        confirmButtonText: 'OK'
                    }).then(() => {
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

        // Hiển thị modal in
        document.getElementById('printModal').classList.remove('hidden');
    } else {
        console.error('No row found for member id:', memberId);
        Swal.fire({
            icon: 'error',
            title: 'Lỗi',
            text: 'Không tìm thấy thông tin thành viên.',
            confirmButtonText: 'OK'
        });
    }
}
            
            function closePrintModalFunc() {
                printModal.classList.add('hidden');
            }
            addMemberBtn.addEventListener('click', openAddModal);
            closeAddModal.addEventListener('click', closeAddModalFunc);
            cancelAddBtn.addEventListener('click', closeAddModalFunc);
            closeEditModal.addEventListener('click', closeEditModalFunc);
            cancelEditBtn.addEventListener('click', closeEditModalFunc);
            closeViewModal.addEventListener('click', closeViewModalFunc);
            closePrintModal.addEventListener('click', closePrintModalFunc);
            closePrintBtn.addEventListener('click', closePrintModalFunc);
            addMemberModal.addEventListener('click', function (e) {
                if (e.target === addMemberModal) {
                    closeAddModalFunc();
                }
            });
            editMemberModal.addEventListener('click', function (e) {
                if (e.target === editMemberModal) {
                    closeEditModalFunc();
                }
            });
            viewMemberModal.addEventListener('click', function (e) {
                if (e.target === viewMemberModal) {
                    closeViewModalFunc();
                }
            });
            printModal.addEventListener('click', function (e) {
                if (e.target === printModal) {
                    closePrintModalFunc();
                }
            });
            addForm.addEventListener('submit', function (e) {
                e.preventDefault();
                let isFormValid = true;
                const errorMessages = [];
                addInputs.forEach(input => {
                    if (!validateField(input, addErrors)) {
                        isFormValid = false;
                        errorMessages.push(addErrors[input.id].textContent);
                    }
                });
                if (!isFormValid) {
                    Swal.fire({
                        icon: 'error',
                        title: 'Lỗi',
                        html: errorMessages.join('<br>'),
                        confirmButtonText: 'OK'
                    });
                } else {
                    addForm.submit();
                }
            });
            editForm.addEventListener('submit', function (e) {
                e.preventDefault();
                let isFormValid = true;
                const errorMessages = [];
                editInputs.forEach(input => {
                    if (!validateField(input, editErrors)) {
                        isFormValid = false;
                        errorMessages.push(editErrors[input.id].textContent);
                    }
                });
                if (!isFormValid) {
                    Swal.fire({
                        icon: 'error',
                        title: 'Lỗi',
                        html: errorMessages.join('<br>'),
                        confirmButtonText: 'OK'
                    });
                } else {
                    const formData = new FormData(editForm);
                    fetch('./index.php', {
                        method: 'POST',
                        body: formData
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            Swal.fire({
                                icon: 'success',
                                title: 'Cập nhật thành công',
                                text: 'Thông tin thành viên đã được cập nhật.',
                                confirmButtonText: 'OK'
                            }).then(() => {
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
                            text: 'Không thể cập nhật thành viên: ' + error.message,
                            confirmButtonText: 'OK'
                        });
                    });
                }
            });
            printBtnReal.addEventListener('click', function () {
                window.print();
            });
            window.viewMember = function (id) {
                const row = Array.from(document.querySelectorAll('#tableBody tr')).find(row => {
                    const memberData = JSON.parse(row.getAttribute('data-member') || '{}');
                    return memberData.id == id;
                });
                if (row) {
                    const memberData = JSON.parse(row.getAttribute('data-member') || '{}');
                    openViewModal(memberData);
                } else {
                    console.error('No row found for member id:', id);
                }
            };
            window.editMember = function (id) {
                const row = Array.from(document.querySelectorAll('#tableBody tr')).find(row => {
                    const memberData = JSON.parse(row.getAttribute('data-member') || '{}');
                    return memberData.id == id;
                });
                if (row) {
                    const memberData = JSON.parse(row.getAttribute('data-member') || '{}');
                    openEditModal(memberData);
                } else {
                    console.error('No row found for member id:', id);
                }
            };
            window.deleteMember = function (id) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Xác nhận xóa',
                    text: 'Bạn có chắc chắn muốn xóa thành viên này?',
                    showCancelButton: true,
                    confirmButtonText: 'Xóa',
                    cancelButtonText: 'Hủy'
                }).then((result) => {
                    if (result.isConfirmed) {
                        fetch('delete_member.php', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                            body: `member_id=${id}`
                        })
                        .then(response => response.json())
                        .then(data => {
                            if (data.success) {
                                Swal.fire({
                                    icon: 'success',
                                    title: 'Xóa thành công',
                                    text: 'Thành viên đã được xóa.',
                                    confirmButtonText: 'OK'
                                }).then(() => {
                                    window.location.reload();
                                });
                            } else {
                                Swal.fire({
                                    icon: 'error',
                                    title: 'Lỗi',
                                    text: 'Lỗi khi xóa thành viên: ' + data.message,
                                    confirmButtonText: 'OK'
                                });
                            }
                        })
                        .catch(error => {
                            Swal.fire({
                                icon: 'error',
                                title: 'Lỗi',
                                text: 'Không thể xóa thành viên: ' + error.message,
                                confirmButtonText: 'OK'
                            });
                        });
                    }
                });
            };
            window.openPrintModal = openPrintModal;
        });
    </script>
</body>
</html>
