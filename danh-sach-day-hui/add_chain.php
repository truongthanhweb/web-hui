<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tạo Dây Hụi Mới</title>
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
    $current_page = 'Tạo Dây Hụi Mới';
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

    // Xử lý form submit
    $error = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $groupName = trim($_POST['groupName'] ?? '');
        $memberCount = (int)($_POST['memberCount'] ?? 0);
        $totalValue = (float)($_POST['totalValueRaw'] ?? 0);
        $amountPerPeriod = (float)($_POST['amountPerPeriodRaw'] ?? 0);
        $cycle = $_POST['cycle'] ?? '';
        $startDate = $_POST['startDate'] ?? '';
        $periods = (int)($_POST['periods'] ?? 0);
        $paymentTime = trim($_POST['paymentTime'] ?? '');
        $terms = trim($_POST['terms'] ?? '');
        $managementFee = (float)($_POST['managementFeeRaw'] ?? 0);
        $lateFee = (float)($_POST['lateFeeRaw'] ?? 0);
        $allowInvite = isset($_POST['allowInvite']) ? 1 : 0;
        $autoNotify = isset($_POST['autoNotify']) ? 1 : 0;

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
        if (!$paymentTime) {
            $errors['paymentTime'] = 'Thời gian thanh toán là bắt buộc.';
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
                    INSERT INTO hui (name, member_count, total_value, amount_per_period, cycle, start_date, end_date, periods, 
                                     status, management_fee, late_fee, terms, notes, allow_invite, auto_notify)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active', ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([
                    $groupName, $memberCount, $totalValue, $amountPerPeriod, $cycle, 
                    $startDate, $endDate, $periods, $managementFee, $lateFee, 
                    $terms, '', $allowInvite, $autoNotify
                ]);
                // Hiển thị SweetAlert2 thành công
                echo "<script>
                    Swal.fire({
                        icon: 'success',
                        title: 'Tạo dây hụi thành công',
                        text: 'Dây hụi đã được tạo. Bạn sẽ được chuyển đến trang quản lý.',
                        confirmButtonText: 'OK'
                    }).then((result) => {
                        if (result.isConfirmed) {
                            window.location.href = './index.php';
                        }
                    });
                </script>";
                exit;
            } catch (PDOException $e) {
                $errors['database'] = 'Lỗi khi tạo dây hụi: ' . $e->getMessage();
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
    <div class="lg:pl-64 min-h-screen w-full">
        <!-- Header -->
        <header class="bg-white shadow-sm border-b">
            <div class="flex items-center justify-between px-6 py-4">
                <div class="flex items-center">
                    <button id="menuButton" class="lg:hidden w-8 h-8 flex items-center justify-center mr-4">
                        <i class="ri-menu-line text-gray-600"></i>
                    </button>
                    <div>
                        <h1 class="text-2xl font-bold text-gray-800">Tạo Dây Hụi Mới</h1>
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
                <div class="bg-white rounded-lg shadow-sm border">
                    <form id="createGroupForm" method="POST">
                        <!-- Form Header -->
                        <div class="px-6 py-4 border-b border-gray-200">
                            <h2 class="text-lg font-semibold text-gray-800">Thông tin dây hụi</h2>
                            <p class="text-sm text-gray-600 mt-1">Vui lòng điền đầy đủ thông tin để tạo dây hụi mới</p>
                        </div>
                        <!-- Form Body -->
                        <div class="p-6 space-y-8">
                            <!-- Basic Information -->
                            <div class="space-y-6">
                                <h3 class="text-md font-medium text-gray-800 border-b border-gray-200 pb-2">Thông tin cơ bản</h3>
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    <div>
                                        <label for="groupName" class="block text-sm font-medium text-gray-700 mb-2">Tên dây hụi</label>
                                        <input type="text" id="groupName" name="groupName" class="w-full px-4 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary focus:border-transparent" required>
                                        <p class="error-message text-xs text-red-600 mt-1 hidden"></p>
                                    </div>
                                    <div>
                                        <label for="memberCount" class="block text-sm font-medium text-gray-700 mb-2">Số thành viên</label>
                                        <input type="number" id="memberCount" name="memberCount" min="3" max="50" class="w-full px-4 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary focus:border-transparent" required>
                                        <p class="error-message text-xs text-red-600 mt-1 hidden"></p>
                                    </div>
                                    <div>
                                        <label for="totalValue" class="block text-sm font-medium text-gray-700 mb-2">Tổng giá trị</label>
                                        <input type="text" id="totalValue" name="totalValue" class="w-full px-4 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary focus:border-transparent" required>
                                        <input type="hidden" id="totalValueRaw" name="totalValueRaw">
                                        <p class="error-message text-xs text-red-600 mt-1 hidden"></p>
                                    </div>
                                    <div>
                                        <label for="amountPerPeriod" class="block text-sm font-medium text-gray-700 mb-2">Số tiền mỗi kỳ</label>
                                        <input type="text" id="amountPerPeriod" name="amountPerPeriod" class="w-full px-4 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary focus:border-transparent" required>
                                        <input type="hidden" id="amountPerPeriodRaw" name="amountPerPeriodRaw">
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
                                            <option value="">Chọn chu kỳ</option>
                                            <option value="weekly">Hàng tuần</option>
                                            <option value="biweekly">Hai tuần</option>
                                            <option value="monthly">Hàng tháng</option>
                                            <option value="bimonthly">Hai tháng</option>
                                            <option value="quarterly">Hàng quý</option>
                                        </select>
                                        <p class="error-message text-xs text-red-600 mt-1 hidden"></p>
                                    </div>
                                    <div>
                                        <label for="periods" class="block text-sm font-medium text-gray-700 mb-2">Số kỳ</label>
                                        <input type="number" id="periods" name="periods" min="1" class="w-full px-4 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary focus:border-transparent" required>
                                        <p class="error-message text-xs text-red-600 mt-1 hidden"></p>
                                    </div>
                                    <div>
                                        <label for="startDate" class="block text-sm font-medium text-gray-700 mb-2">Ngày bắt đầu</label>
                                        <input type="date" id="startDate" name="startDate" min="<?php echo date('Y-m-d'); ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary focus:border-transparent" required>
                                        <p class="error-message text-xs text-red-600 mt-1 hidden"></p>
                                    </div>
                                    <div>
                                        <label for="endDate" class="block text-sm font-medium text-gray-700 mb-2">Ngày kết thúc</label>
                                        <input type="date" id="endDate" name="endDate" class="w-full px-4 py-2 border border-gray-300 rounded-lg text-sm bg-gray-100" readonly>
                                        <p class="error-message text-xs text-red-600 mt-1 hidden"></p>
                                    </div>
                                    <div>
                                        <label for="paymentTime" class="block text-sm font-medium text-gray-700 mb-2">Thời gian thanh toán</label>
                                        <input type="text" id="paymentTime" name="paymentTime" placeholder="VD: 5 ngày trước khi kết thúc kỳ" class="w-full px-4 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary focus:border-transparent" required>
                                        <p class="error-message text-xs text-red-600 mt-1 hidden"></p>
                                    </div>
                                </div>
                            </div>
                            <!-- Terms and Conditions -->
                            <div class="space-y-6">
                                <h3 class="text-md font-medium text-gray-800 border-b border-gray-200 pb-2">Điều khoản</h3>
                                <div>
                                    <label for="terms" class="block text-sm font-medium text-gray-700 mb-2">Điều khoản</label>
                                    <textarea id="terms" name="terms" rows="4" class="w-full px-4 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary focus:border-transparent"></textarea>
                                    <p class="error-message text-xs text-red-600 mt-1 hidden"></p>
                                </div>
                            </div>
                            <!-- Additional Settings -->
                            <div class="space-y-6">
                                <h3 class="text-md font-medium text-gray-800 border-b border-gray-200 pb-2">Cài đặt bổ sung</h3>
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    <div>
                                        <label for="managementFee" class="block text-sm font-medium text-gray-700 mb-2">Phí quản lý (VNĐ)</label>
                                        <input type="text" id="managementFee" name="managementFee" class="w-full px-4 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary focus:border-transparent">
                                        <input type="hidden" id="managementFeeRaw" name="managementFeeRaw">
                                        <p class="error-message text-xs text-red-600 mt-1 hidden"></p>
                                    </div>
                                    <div>
                                        <label for="lateFee" class="block text-sm font-medium text-gray-700 mb-2">Phí phạt chậm (VNĐ)</label>
                                        <input type="text" id="lateFee" name="lateFee" class="w-full px-4 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary focus:border-transparent">
                                        <input type="hidden" id="lateFeeRaw" name="lateFeeRaw">
                                        <p class="error-message text-xs text-red-600 mt-1 hidden"></p>
                                    </div>
                                </div>
                                <div class="flex items-center">
                                    <input type="checkbox" id="allowInvite" name="allowInvite" class="hidden">
                                    <label for="allowInvite" class="flex items-center cursor-pointer">
                                        <div class="relative w-12 h-6 bg-gray-300 rounded-full switch-custom">
                                            <div class="absolute w-5 h-5 bg-white rounded-full switch-dot transform transition-transform duration-200 translate-x-0.5"></div>
                                        </div>
                                        <span class="ml-3 text-sm font-medium text-gray-700">Cho phép mời thành viên</span>
                                    </label>
                                </div>
                                <div class="flex items-center">
                                    <input type="checkbox" id="autoNotify" name="autoNotify" class="hidden">
                                    <label for="autoNotify" class="flex items-center cursor-pointer">
                                        <div class="relative w-12 h-6 bg-gray-300 rounded-full switch-custom">
                                            <div class="absolute w-5 h-5 bg-white rounded-full switch-dot transform transition-transform duration-200 translate-x-0.5"></div>
                                        </div>
                                        <span class="ml-3 text-sm font-medium text-gray-700">Nhắc nhở tự động</span>
                                    </label>
                                </div>
                            </div>
                        </div>
                        <!-- Form Footer -->
                        <div class="px-6 py-4 border-t border-gray-200 flex justify-end space-x-4">
                            <button type="button" id="cancelBtn" class="px-4 py-2 bg-gray-100 text-gray-700 rounded-button hover:bg-gray-200 !rounded-button">Hủy</button>
                            <button type="submit" class="px-4 py-2 bg-primary text-white rounded-button hover:bg-blue-700 !rounded-button">Tạo dây hụi</button>
                        </div>
                    </form>
                </div>
                <!-- Cancel Modal -->
                <div id="cancelModal" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center hidden z-50">
                    <div class="bg-white rounded-lg shadow-lg max-w-md w-full">
                        <div class="px-6 py-4 border-b border-gray-200">
                            <h2 class="text-lg font-semibold text-gray-800">Xác nhận hủy</h2>
                        </div>
                        <div class="p-6">
                            <p class="text-sm text-gray-600">Bạn có chắc chắn muốn hủy tạo dây hụi? Mọi thông tin sẽ không được lưu.</p>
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
    <script id="checkboxHandler">
        document.addEventListener('DOMContentLoaded', function () {
            const checkboxes = document.querySelectorAll('input[type="checkbox"]');
            checkboxes.forEach(checkbox => {
                const customCheckbox = checkbox.nextElementSibling.querySelector('.switch-custom');
                if (customCheckbox) {
                    const switchDot = customCheckbox.querySelector('.switch-dot');
                    function updateSwitch() {
                        if (checkbox.checked) {
                            customCheckbox.classList.add('bg-primary');
                            customCheckbox.classList.remove('bg-gray-300');
                            switchDot.classList.add('translate-x-6');
                            switchDot.classList.remove('translate-x-0.5');
                        } else {
                            customCheckbox.classList.remove('bg-primary');
                            customCheckbox.classList.add('bg-gray-300');
                            switchDot.classList.remove('translate-x-6');
                            switchDot.classList.add('translate-x-0.5');
                        }
                    }
                    customCheckbox.addEventListener('click', function () {
                        checkbox.checked = !checkbox.checked;
                        updateSwitch();
                    });
                    updateSwitch();
                }
            });
        });
    </script>
    <script id="formValidation">
        document.addEventListener('DOMContentLoaded', function () {
            const form = document.getElementById('createGroupForm');
            const startDateInput = document.getElementById('startDate');
            const today = new Date().toISOString().split('T')[0];
            startDateInput.min = today;
            const inputs = form.querySelectorAll('input:not([type="checkbox"]), select, textarea');
            const errors = {};
            inputs.forEach(input => {
                errors[input.id] = input.parentElement.querySelector('.error-message') || document.createElement('p');
                errors[input.id].className = 'error-message text-xs text-red-600 mt-1 hidden';
                input.parentElement.appendChild(errors[input.id]);
            });
            function validateField(fieldName) {
                const input = document.getElementById(fieldName);
                const value = input ? input.value.trim() : '';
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