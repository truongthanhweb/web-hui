<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Chỉnh sửa dây hụi</title>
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

    // Lấy ID dây hụi từ URL
    $hui_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
    $hui = null;
    $error = '';

    if ($hui_id > 0) {
        // Lấy thông tin dây hụi
        $stmt = $pdo->prepare("
            SELECT name, member_count, total_value, amount_per_period, cycle, start_date, end_date, periods, status, 
                   management_fee, late_fee, terms, notes, allow_invite, auto_notify
            FROM hui
            WHERE id = ?
        ");
        $stmt->execute([$hui_id]);
        $hui = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$hui) {
            $error = 'Dây hụi không tồn tại.';
        }
    } else {
        $error = 'ID dây hụi không hợp lệ.';
    }

    // Xử lý form submit
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $groupName = trim($_POST['groupName'] ?? '');
        $memberCount = (int)($_POST['memberCount'] ?? 0);
        $totalValue = (float)($_POST['totalValueRaw'] ?? 0);
        $amountPerPeriod = (float)($_POST['amountPerPeriodRaw'] ?? 0);
        $cycle = $_POST['cycle'] ?? '';
        $startDate = $_POST['startDate'] ?? '';
        $periods = (int)($_POST['periods'] ?? 0);
        $status = $_POST['status'] ?? 'active';
        $managementFee = (float)($_POST['managementFeeRaw'] ?? 0);
        $lateFee = (float)($_POST['lateFeeRaw'] ?? 0);
        $notes = trim($_POST['notes'] ?? '');
        $autoReminder = isset($_POST['autoReminder']) ? 1 : 0;

        // Validate
        $errors = [];
        if (!$groupName) {
            $errors['groupName'] = 'Tên dây hụi là bắt buộc.';
        }
        if ($memberCount < 3 || $memberCount > 50) {
            $errors['memberCount'] = 'Số thành viên phải từ 3 đến 50.';
        }
        if ($amountPerPeriod < 100000) {
            $errors['amountPerPeriod'] = 'Số tiền mỗi kỳ phải ít nhất 100,000 VNĐ.';
        }
        if ($totalValue <= 0) {
            $errors['totalValue'] = 'Tổng giá trị phải lớn hơn 0.';
        }
        if ($periods < 1) {
            $errors['periods'] = 'Số kỳ phải lớn hơn 0.';
        }
        if (!$startDate || !strtotime($startDate)) {
            $errors['startDate'] = 'Ngày bắt đầu không hợp lệ.';
        }
        if (!$cycle || !in_array($cycle, ['weekly', 'biweekly', 'monthly', 'bimonthly', 'quarterly'])) {
            $errors['cycle'] = 'Chu kỳ không hợp lệ.';
        }
        if ($managementFee < 0) {
            $errors['managementFee'] = 'Phí quản lý phải không âm.';
        }
        if ($lateFee < 0) {
            $errors['lateFee'] = 'Phí phạt chậm phải không âm.';
        }

        // Tính end_date
        $endDate = '';
        if ($startDate && $periods > 0 && $cycle) {
            $date = new DateTime($startDate);
            switch ($cycle) {
                case 'weekly':
                    $date->modify("+$periods weeks");
                    break;
                case 'biweekly':
                    $date->modify("+".($periods * 2)." weeks");
                    break;
                case 'monthly':
                    $date->modify("+$periods months");
                    break;
                case 'bimonthly':
                    $date->modify("+".($periods * 2)." months");
                    break;
                case 'quarterly':
                    $date->modify("+".($periods * 3)." months");
                    break;
            }
            $endDate = $date->format('Y-m-d');
        } else {
            $errors['endDate'] = 'Không thể tính ngày kết thúc do thông tin không đầy đủ.';
        }

        if (empty($errors)) {
            try {
                $stmt = $pdo->prepare("
                    UPDATE hui
                    SET name = ?, member_count = ?, total_value = ?, amount_per_period = ?, cycle = ?, 
                        start_date = ?, end_date = ?, periods = ?, status = ?, management_fee = ?, 
                        late_fee = ?, notes = ?, auto_notify = ?
                    WHERE id = ?
                ");
                $stmt->execute([
                    $groupName, $memberCount, $totalValue, $amountPerPeriod, $cycle, 
                    $startDate, $endDate, $periods, $status, $managementFee, 
                    $lateFee, $notes, $autoReminder, $hui_id
                ]);
                // Hiển thị SweetAlert2 thành công
                echo "<script>
                    Swal.fire({
                        icon: 'success',
                        title: 'Cập nhật thành công',
                        text: 'Thông tin dây hụi đã được cập nhật.',
                        confirmButtonText: 'OK'
                    }).then((result) => {
                        if (result.isConfirmed) {
                            window.location.href = './index.php';
                        }
                    });
                </script>";
                exit;
            } catch (PDOException $e) {
                $errors['database'] = 'Lỗi khi cập nhật dây hụi: ' . $e->getMessage();
            }
        }

        // Hiển thị lỗi bằng SweetAlert2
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
                        <h1 class="text-2xl font-bold text-gray-800">Chỉnh Sửa Dây Hụi</h1>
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
        <!-- Form Content -->
        <div class="p-6">
            <div class="max-w-4xl mx-auto">
                <?php if ($hui): ?>
                <form id="editForm" class="bg-white rounded-lg shadow-sm" method="POST">
                    <!-- Form Header -->
                    <div class="px-6 py-4 border-b border-gray-200">
                        <div class="flex items-center">
                            <div class="w-12 h-12 bg-purple-500 rounded-full flex items-center justify-center mr-4">
                                <i class="ri-group-line text-white text-lg"></i>
                            </div>
                            <div>
                                <h2 class="text-lg font-semibold text-gray-800">Chỉnh sửa dây hụi - <?php echo htmlspecialchars($hui['name']); ?></h2>
                                <p class="text-sm text-gray-600 mt-1">Cập nhật thông tin chi tiết dây hụi</p>
                            </div>
                        </div>
                    </div>
                    <!-- Form Body -->
                    <div class="p-6 space-y-8">
                        <!-- Basic Information -->
                        <div class="space-y-6">
                            <h3 class="text-md font-medium text-gray-800 border-b border-gray-200 pb-2">Thông tin cơ bản</h3>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <div>
                                    <label for="groupName" class="block text-sm font-medium text-gray-700 mb-2">Tên dây hụi</label>
                                    <input type="text" id="groupName" name="groupName" value="<?php echo htmlspecialchars($hui['name']); ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary focus:border-transparent" required>
                                    <p class="error-message text-xs text-red-600 mt-1 hidden"></p>
                                </div>
                                <div>
                                    <label for="memberCount" class="block text-sm font-medium text-gray-700 mb-2">Số thành viên</label>
                                    <input type="number" id="memberCount" name="memberCount" value="<?php echo $hui['member_count']; ?>" min="3" max="50" class="w-full px-4 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary focus:border-transparent" required>
                                    <p class="error-message text-xs text-red-600 mt-1 hidden"></p>
                                </div>
                                <div>
                                    <label for="totalValue" class="block text-sm font-medium text-gray-700 mb-2">Tổng giá trị</label>
                                    <input type="text" id="totalValue" name="totalValue" value="<?php echo number_format($hui['total_value'], 0, ',', '.'); ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary focus:border-transparent" required>
                                    <input type="hidden" id="totalValueRaw" name="totalValueRaw" value="<?php echo $hui['total_value']; ?>">
                                    <p class="error-message text-xs text-red-600 mt-1 hidden"></p>
                                </div>
                                <div>
                                    <label for="amountPerPeriod" class="block text-sm font-medium text-gray-700 mb-2">Số tiền mỗi kỳ</label>
                                    <input type="text" id="amountPerPeriod" name="amountPerPeriod" value="<?php echo number_format($hui['amount_per_period'], 0, ',', '.'); ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary focus:border-transparent" required>
                                    <input type="hidden" id="amountPerPeriodRaw" name="amountPerPeriodRaw" value="<?php echo $hui['amount_per_period']; ?>">
                                    <p class="error-message text-xs text-red-600 mt-1 hidden"></p>
                                </div>
                            </div>
                        </div>
                        <!-- Time Information -->
                        <div class="space-y-6">
                            <h3 class="text-md font-medium text-gray-800 border-b border-gray-200 pb-2">Thông tin thời gian</h3>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <div>
                                    <label for="cycle" class="block text-sm font-medium text-gray-700 mb-2">Chu kỳ</label>
                                    <select id="cycle" name="cycle" class="w-full px-4 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary focus:border-transparent" required>
                                        <option value="weekly" <?php echo $hui['cycle'] === 'weekly' ? 'selected' : ''; ?>>Hàng tuần</option>
                                        <option value="biweekly" <?php echo $hui['cycle'] === 'biweekly' ? 'selected' : ''; ?>>Hai tuần</option>
                                        <option value="monthly" <?php echo $hui['cycle'] === 'monthly' ? 'selected' : ''; ?>>Hàng tháng</option>
                                        <option value="bimonthly" <?php echo $hui['cycle'] === 'bimonthly' ? 'selected' : ''; ?>>Hai tháng</option>
                                        <option value="quarterly" <?php echo $hui['cycle'] === 'quarterly' ? 'selected' : ''; ?>>Hàng quý</option>
                                    </select>
                                    <p class="error-message text-xs text-red-600 mt-1 hidden"></p>
                                </div>
                                <div>
                                    <label for="periods" class="block text-sm font-medium text-gray-700 mb-2">Số kỳ</label>
                                    <input type="number" id="periods" name="periods" value="<?php echo $hui['periods']; ?>" min="1" class="w-full px-4 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary focus:border-transparent" required>
                                    <p class="error-message text-xs text-red-600 mt-1 hidden"></p>
                                </div>
                                <div>
                                    <label for="startDate" class="block text-sm font-medium text-gray-700 mb-2">Ngày bắt đầu</label>
                                    <input type="date" id="startDate" name="startDate" value="<?php echo $hui['start_date']; ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary focus:border-transparent" required>
                                    <p class="error-message text-xs text-red-600 mt-1 hidden"></p>
                                </div>
                                <div>
                                    <label for="endDate" class="block text-sm font-medium text-gray-700 mb-2">Ngày kết thúc</label>
                                    <input type="date" id="endDate" name="endDate" value="<?php echo $hui['end_date']; ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg text-sm bg-gray-100" readonly>
                                    <p class="error-message text-xs text-red-600 mt-1 hidden"></p>
                                </div>
                            </div>
                        </div>
                        <!-- Additional Information -->
                        <div class="space-y-6">
                            <h3 class="text-md font-medium text-gray-800 border-b border-gray-200 pb-2">Thông tin bổ sung</h3>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <div>
                                    <label for="status" class="block text-sm font-medium text-gray-700 mb-2">Trạng thái</label>
                                    <select id="status" name="status" class="w-full px-4 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary focus:border-transparent">
                                        <option value="active" <?php echo $hui['status'] === 'active' ? 'selected' : ''; ?>>Đang hoạt động</option>
                                        <option value="completed" <?php echo $hui['status'] === 'completed' ? 'selected' : ''; ?>>Đã kết thúc</option>
                                        <option value="paused" <?php echo $hui['status'] === 'paused' ? 'selected' : ''; ?>>Tạm dừng</option>
                                        <option value="canceled" <?php echo $hui['status'] === 'canceled' ? 'selected' : ''; ?>>Đã hủy</option>
                                    </select>
                                    <p class="error-message text-xs text-red-600 mt-1 hidden"></p>
                                </div>
                                <div>
                                    <label for="managementFee" class="block text-sm font-medium text-gray-700 mb-2">Phí quản lý (VNĐ)</label>
                                    <input type="text" id="managementFee" name="managementFee" value="<?php echo number_format($hui['management_fee'], 0, ',', '.'); ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary focus:border-transparent">
                                    <input type="hidden" id="managementFeeRaw" name="managementFeeRaw" value="<?php echo $hui['management_fee']; ?>">
                                    <p class="error-message text-xs text-red-600 mt-1 hidden"></p>
                                </div>
                                <div>
                                    <label for="lateFee" class="block text-sm font-medium text-gray-700 mb-2">Phí phạt chậm (VNĐ)</label>
                                    <input type="text" id="lateFee" name="lateFee" value="<?php echo number_format($hui['late_fee'], 0, ',', '.'); ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary focus:border-transparent">
                                    <input type="hidden" id="lateFeeRaw" name="lateFeeRaw" value="<?php echo $hui['late_fee']; ?>">
                                    <p class="error-message text-xs text-red-600 mt-1 hidden"></p>
                                </div>
                            </div>
                            <div>
                                <label for="notes" class="block text-sm font-medium text-gray-700 mb-2">Ghi chú</label>
                                <textarea id="notes" name="notes" rows="4" class="w-full px-4 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary focus:border-transparent"><?php echo htmlspecialchars($hui['notes']); ?></textarea>
                                <p class="error-message text-xs text-red-600 mt-1 hidden"></p>
                            </div>
                            <div class="flex items-center">
                                <input type="checkbox" id="autoReminder" name="autoReminder" class="hidden" <?php echo $hui['auto_notify'] ? 'checked' : ''; ?>>
                                <label for="autoReminder" class="flex items-center cursor-pointer">
                                    <div class="relative w-12 h-6 bg-gray-300 rounded-full switch-custom">
                                        <div class="absolute w-5 h-5 bg-white rounded-full switch-dot transform transition-transform duration-200 <?php echo $hui['auto_notify'] ? 'translate-x-6 bg-primary' : 'translate-x-0.5'; ?>"></div>
                                    </div>
                                    <span class="ml-3 text-sm font-medium text-gray-700">Nhắc nhở tự động</span>
                                </label>
                            </div>
                        </div>
                    </div>
                    <!-- Form Footer -->
                    <div class="px-6 py-4 border-t border-gray-200 flex justify-end space-x-4">
                        <button type="button" id="cancelBtn" class="px-4 py-2 bg-gray-100 text-gray-700 rounded-button hover:bg-gray-200 !rounded-button">Hủy</button>
                        <button type="submit" class="px-4 py-2 bg-primary text-white rounded-button hover:bg-blue-700 !rounded-button">Lưu thay đổi</button>
                    </div>
                </form>
                <?php else: ?>
                    <div class="bg-red-100 border-l-4 border-red-500 text-red-700 p-4" role="alert">
                        <p><?php echo htmlspecialchars($error); ?></p>
                    </div>
                <?php endif; ?>
                <!-- Cancel Modal -->
                <div id="cancelModal" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center hidden z-50">
                    <div class="bg-white rounded-lg shadow-lg max-w-md w-full">
                        <div class="px-6 py-4 border-b border-gray-200">
                            <h2 class="text-lg font-semibold text-gray-800">Xác nhận hủy</h2>
                        </div>
                        <div class="p-6">
                            <p class="text-sm text-gray-600">Bạn có chắc chắn muốn hủy chỉnh sửa? Mọi thay đổi sẽ không được lưu.</p>
                        </div>
                        <div class="px-6 py-4 border-t border-gray-200 flex justify-end space-x-4">
                            <button id="cancelNoBtn" class="px-4 py-2 bg-gray-100 text-gray-700 rounded-button hover:bg-gray-200 !rounded-button">Không</button>
                            <button id="cancelYesBtn" class="px-4 py-2 bg-red-600 text-white rounded-button hover:bg-red-700 !rounded-button">Hủy</button>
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
    <script id="formValidation">
        document.addEventListener('DOMContentLoaded', function () {
            const form = document.getElementById('editForm');
            const inputs = form.querySelectorAll('input:not([type="checkbox"]), select, textarea');
            const errors = {};
            inputs.forEach(input => {
                errors[input.id] = input.parentElement.querySelector('.error-message') || document.createElement('p');
                errors[input.id].className = 'error-message text-xs text-red-600 mt-1 hidden';
                input.parentElement.appendChild(errors[input.id]);
            });
            function validateField(fieldName) {
                const input = document.getElementById(fieldName);
                const value = input.value.trim();
                let isValid = true;
                errors[fieldName].classList.add('hidden');
                if (input.required && !value) {
                    errors[fieldName].textContent = 'Trường này là bắt buộc';
                    errors[fieldName].classList.remove('hidden');
                    isValid = false;
                } else if (fieldName === 'memberCount') {
                    const num = parseInt(value);
                    if (num < 3 || num > 50) {
                        errors[fieldName].textContent = 'Số thành viên phải từ 3 đến 50';
                        errors[fieldName].classList.remove('hidden');
                        isValid = false;
                    }
                } else if (fieldName === 'amountPerPeriod') {
                    const rawInput = document.getElementById('amountPerPeriodRaw');
                    const num = parseFloat(rawInput.value);
                    if (isNaN(num) || num < 100000) {
                        errors[fieldName].textContent = 'Số tiền mỗi kỳ phải ít nhất 100,000 VNĐ';
                        errors[fieldName].classList.remove('hidden');
                        isValid = false;
                    }
                } else if (fieldName === 'totalValue') {
                    const rawInput = document.getElementById('totalValueRaw');
                    const num = parseFloat(rawInput.value);
                    if (isNaN(num) || num <= 0) {
                        errors[fieldName].textContent = 'Tổng giá trị phải lớn hơn 0';
                        errors[fieldName].classList.remove('hidden');
                        isValid = false;
                    }
                } else if (fieldName === 'managementFee' || fieldName === 'lateFee') {
                    const rawInput = document.getElementById(fieldName + 'Raw');
                    const num = parseFloat(rawInput.value || 0);
                    if (isNaN(num) || num < 0) {
                        errors[fieldName].textContent = 'Phí phải là số không âm';
                        errors[fieldName].classList.remove('hidden');
                        isValid = false;
                    }
                } else if (fieldName === 'periods') {
                    const num = parseInt(value);
                    if (num < 1) {
                        errors[fieldName].textContent = 'Số kỳ phải lớn hơn 0';
                        errors[fieldName].classList.remove('hidden');
                        isValid = false;
                    }
                } else if (fieldName === 'startDate') {
                    if (!value || !Date.parse(value)) {
                        errors[fieldName].textContent = 'Ngày bắt đầu không hợp lệ';
                        errors[fieldName].classList.remove('hidden');
                        isValid = false;
                    }
                }
                return isValid;
            }
            inputs.forEach(input => {
                input.addEventListener('input', () => validateField(input.id));
                input.addEventListener('change', () => validateField(input.id));
            });
            form.addEventListener('submit', function (e) {
                e.preventDefault();
                let isFormValid = true;
                const errorMessages = [];
                Object.keys(errors).forEach(fieldName => {
                    if (!validateField(fieldName)) {
                        isFormValid = false;
                        errorMessages.push(errors[fieldName].textContent);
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
                    console.log('Form data before submit:', new FormData(form));
                    form.submit();
                }
            });
        });
    </script>
    <script id="modalHandlers">
        document.addEventListener('DOMContentLoaded', function () {
            const cancelBtn = document.getElementById('cancelBtn');
            const cancelModal = document.getElementById('cancelModal');
            const cancelYesBtn = document.getElementById('cancelYesBtn');
            const cancelNoBtn = document.getElementById('cancelNoBtn');
            let hasChanges = false;
            const originalValues = {};
            const watchedInputs = ['groupName', 'memberCount', 'cycle', 'totalValue', 'status', 'periods', 'startDate', 'notes', 'managementFee', 'lateFee', 'autoReminder'];
            watchedInputs.forEach(id => {
                const element = document.getElementById(id);
                if (element) {
                    if (element.type === 'checkbox') {
                        originalValues[id] = element.checked;
                    } else {
                        originalValues[id] = element.value;
                    }
                    element.addEventListener('input', () => hasChanges = true);
                    element.addEventListener('change', () => hasChanges = true);
                }
            });
            cancelBtn.addEventListener('click', function () {
                if (hasChanges) {
                    cancelModal.classList.remove('hidden');
                } else {
                    window.location.href = './index.php';
                }
            });
            cancelYesBtn.addEventListener('click', function () {
                window.location.href = './index.php';
            });
            cancelNoBtn.addEventListener('click', function () {
                cancelModal.classList.add('hidden');
            });
        });
    </script>
    <script id="dateCalculation">
        document.addEventListener('DOMContentLoaded', function () {
            const startDateInput = document.getElementById('startDate');
            const endDateInput = document.getElementById('endDate');
            const cycleSelect = document.getElementById('cycle');
            const periodsInput = document.getElementById('periods');
            function calculateEndDate() {
                const startDate = new Date(startDateInput.value);
                const periods = parseInt(periodsInput.value) || 0;
                const cycle = cycleSelect.value;
                if (startDate && periods > 0 && cycle) {
                    let endDate = new Date(startDate);
                    switch (cycle) {
                        case 'weekly':
                            endDate.setDate(endDate.getDate() + (periods * 7));
                            break;
                        case 'biweekly':
                            endDate.setDate(endDate.getDate() + (periods * 14));
                            break;
                        case 'monthly':
                            endDate.setMonth(endDate.getMonth() + periods);
                            break;
                        case 'bimonthly':
                            endDate.setMonth(endDate.getMonth() + (periods * 2));
                            break;
                        case 'quarterly':
                            endDate.setMonth(endDate.getMonth() + (periods * 3));
                            break;
                    }
                    endDateInput.value = endDate.toISOString().split('T')[0];
                } else {
                    endDateInput.value = '';
                }
            }
            startDateInput.addEventListener('change', calculateEndDate);
            cycleSelect.addEventListener('change', calculateEndDate);
            periodsInput.addEventListener('input', calculateEndDate);
            // Gọi hàm ngay khi tải trang để cập nhật endDate
            calculateEndDate();
        });
    </script>
    <script id="amountFormatter">
        document.addEventListener('DOMContentLoaded', function () {
            const amountInputs = ['totalValue', 'amountPerPeriod', 'managementFee', 'lateFee'];
            amountInputs.forEach(id => {
                const input = document.getElementById(id);
                const rawInput = document.getElementById(id + 'Raw');
                input.addEventListener('input', function () {
                    let value = this.value.replace(/[^\d]/g, '');
                    rawInput.value = value || '0';
                    if (value) {
                        value = parseInt(value).toLocaleString('vi-VN');
                    }
                    this.value = value;
                    console.log(`Input ${id}: Display = ${this.value}, Raw = ${rawInput.value}`);
                });
                input.addEventListener('focus', function () {
                    this.select();
                });
            });
        });
    </script>
</body>
</html>