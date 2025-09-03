<?php
require_once '../includes/db.php'; // Assume this file contains $conn = mysqli_connect(...);

// Create member_periods table if not exists
mysqli_query($conn, "CREATE TABLE IF NOT EXISTS `member_periods` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `member_id` int(11) NOT NULL,
  `hui_id` int(11) NOT NULL,
  `period_number` int(11) NOT NULL,
  `amount_paid` decimal(15,2) DEFAULT 0.00,
  `status` enum('pending', 'completed', 'overdue') DEFAULT 'pending',
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_period` (`member_id`, `hui_id`, `period_number`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

// Add owed_amount field if not exists
mysqli_query($conn, "ALTER TABLE members ADD IF NOT EXISTS owed_amount decimal(15,2) DEFAULT 0.00");

// Modify enum to include 'cash'
mysqli_query($conn, "ALTER TABLE `transaction` MODIFY `method` enum('bank_transfer', 'e_wallet', 'credit_card', 'cash')");

// Function to get period number
function get_period_number($start_date, $cycle, $date) {
    $start = new DateTime($start_date);
    $current = new DateTime($date);
    if ($current < $start) return 0;
    $period = 1;
    $current_start = clone $start;
    while (true) {
        if ($cycle == 'weekly') {
            $next_start = clone $current_start;
            $next_start->add(new DateInterval('P7D'));
        } elseif ($cycle == 'biweekly') {
            $next_start = clone $current_start;
            $next_start->add(new DateInterval('P14D'));
        } elseif ($cycle == 'monthly') {
            $next_start = clone $current_start;
            $next_start->add(new DateInterval('P1M'));
        } elseif ($cycle == 'bimonthly') {
            $next_start = clone $current_start;
            $next_start->add(new DateInterval('P2M'));
        }
        if ($current < $next_start) {
            return $period;
        }
        $current_start = $next_start;
        $period++;
    }
}

// Process form if submitted (for new contributions or withdrawals)
if ($_SERVER['REQUEST_METHOD'] == 'POST' && !isset($_POST['edit_transaction_id'])) {
    $member_id = mysqli_real_escape_string($conn, $_POST['member_id']);
    $hui_id = mysqli_real_escape_string($conn, $_POST['hui_id']);
    $amount = floatval($_POST['amount']); // Amount is sent without commas
    $contributionDate = mysqli_real_escape_string($conn, $_POST['contributionDate']);
    $notes = mysqli_real_escape_string($conn, $_POST['notes']);
    $payment_method = mysqli_real_escape_string($conn, $_POST['method']);
    $transaction_type = mysqli_real_escape_string($conn, $_POST['transaction_type']); // 'deposit' or 'withdraw'
    $payment_time = $contributionDate . ' ' . date('H:i:s');

    // Map method
    $method_map = [
        'chuyen-khoan' => 'bank_transfer',
        'tien-mat' => 'cash',
        'vi-dien-tu' => 'e_wallet'
    ];
    $method_db = $method_map[$payment_method] ?? 'bank_transfer';

    if ($transaction_type == 'deposit') {
        // Get hui info
        $hui_query = "SELECT amount_per_period, cycle, start_date FROM hui WHERE id = $hui_id";
        $hui_result = mysqli_query($conn, $hui_query);
        $hui_row = mysqli_fetch_assoc($hui_result);
        $amount_per = floatval($hui_row['amount_per_period']);
        $cycle = $hui_row['cycle'];
        $start_date = $hui_row['start_date'];

        // Calculate period number
        $period_number = get_period_number($start_date, $cycle, $contributionDate);

        // Find or create member_period
        $mp_query = "SELECT * FROM member_periods WHERE member_id = $member_id AND hui_id = $hui_id AND period_number = $period_number";
        $mp_result = mysqli_query($conn, $mp_query);
        if (mysqli_num_rows($mp_result) == 0) {
            mysqli_query($conn, "INSERT INTO member_periods (member_id, hui_id, period_number, amount_paid, status) VALUES ($member_id, $hui_id, $period_number, 0.00, 'pending')");
            $amount_paid = 0.0;
        } else {
            $mp_row = mysqli_fetch_assoc($mp_result);
            $amount_paid = floatval($mp_row['amount_paid']);
        }

        $amount_paid += $amount;

        // Update period status
        $current_period = get_period_number($start_date, $cycle, date('Y-m-d'));
        if ($amount_paid >= $amount_per) {
            $mp_status = 'completed';
        } else if ($period_number < $current_period) {
            $mp_status = 'overdue';
        } else {
            $mp_status = 'pending';
        }

        // Update member_periods
        mysqli_query($conn, "UPDATE member_periods SET amount_paid = $amount_paid, status = '$mp_status' WHERE member_id = $member_id AND hui_id = $hui_id AND period_number = $period_number");

        // Update members paid_periods and owed_amount
        $paid_periods_query = "SELECT COUNT(*) as count FROM member_periods WHERE member_id = $member_id AND hui_id = $hui_id AND status = 'completed'";
        $paid_periods_result = mysqli_query($conn, $paid_periods_query);
        $paid_periods = mysqli_fetch_assoc($paid_periods_result)['count'];

        $owed_query = "SELECT SUM($amount_per - amount_paid) as owed FROM member_periods WHERE member_id = $member_id AND hui_id = $hui_id AND status != 'completed'";
        $owed_result = mysqli_query($conn, $owed_query);
        $owed_amount = floatval(mysqli_fetch_assoc($owed_result)['owed']);

        mysqli_query($conn, "UPDATE members SET paid_periods = $paid_periods, owed_amount = $owed_amount WHERE id = $member_id");

        // Set transaction status
        $trans_status = ($mp_status == 'completed') ? 'success' : 'overdue';

        // Insert transaction as income
        $insert_query = "INSERT INTO `transaction` (hui_id, member_id, type, amount, description, payment_time, method, status) 
                         VALUES ($hui_id, $member_id, 'income', $amount, '$notes', '$payment_time', '$method_db', '$trans_status')";
        mysqli_query($conn, $insert_query);

        $success_message = "Ghi nhận nạp tiền thành công!";

    } elseif ($transaction_type == 'withdraw') {
        // For withdraw, record as expense and add to hui_draw
        $trans_status = ($amount > 0) ? 'paid' : 'pending'; // Simple status for withdraw

        // Insert transaction as expense
        $insert_query = "INSERT INTO `transaction` (hui_id, member_id, type, amount, description, payment_time, method, status) 
                         VALUES ($hui_id, $member_id, 'expense', $amount, '$notes', '$payment_time', '$method_db', '$trans_status')";
        mysqli_query($conn, $insert_query);

        // Insert into hui_draw
        $draw_query = "INSERT INTO `hui_draw` (hui_id, member_id, amount, draw_date, status) 
                       VALUES ($hui_id, $member_id, $amount, '$contributionDate', '$trans_status')";
        mysqli_query($conn, $draw_query);

        $success_message = "Ghi nhận rút tiền thành công!";
    }
}

// Process edit form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['edit_transaction_id'])) {
    $transaction_id = mysqli_real_escape_string($conn, $_POST['edit_transaction_id']);
    $member_id = mysqli_real_escape_string($conn, $_POST['member_id']);
    $hui_id = mysqli_real_escape_string($conn, $_POST['hui_id']);
    $amount = floatval($_POST['edit_amount']); // Unformatted amount
    $contributionDate = mysqli_real_escape_string($conn, $_POST['edit_contributionDate']);
    $notes = mysqli_real_escape_string($conn, $_POST['edit_notes']);
    $payment_method = mysqli_real_escape_string($conn, $_POST['edit_method']);
    $payment_time = $contributionDate . ' ' . date('H:i:s');

    // Map method
    $method_map = [
        'chuyen-khoan' => 'bank_transfer',
        'tien-mat' => 'cash',
        'vi-dien-tu' => 'e_wallet'
    ];
    $method_db = $method_map[$payment_method] ?? 'bank_transfer';

    // Get hui info
    $hui_query = "SELECT amount_per_period, cycle, start_date FROM hui WHERE id = $hui_id";
    $hui_result = mysqli_query($conn, $hui_query);
    $hui_row = mysqli_fetch_assoc($hui_result);
    $amount_per = floatval($hui_row['amount_per_period']);
    $cycle = $hui_row['cycle'];
    $start_date = $hui_row['start_date'];

    // Get old transaction data
    $old_trans_query = "SELECT amount, payment_time FROM `transaction` WHERE id = $transaction_id";
    $old_trans = mysqli_fetch_assoc(mysqli_query($conn, $old_trans_query));
    $old_amount = floatval($old_trans['amount']);
    $old_contributionDate = date('Y-m-d', strtotime($old_trans['payment_time']));
    $old_period_number = get_period_number($start_date, $cycle, $old_contributionDate);

    // Reverse old amount from old period
    $old_mp_query = "SELECT * FROM member_periods WHERE member_id = $member_id AND hui_id = $hui_id AND period_number = $old_period_number";
    $old_mp_result = mysqli_query($conn, $old_mp_query);
    if (mysqli_num_rows($old_mp_result) > 0) {
        $old_mp = mysqli_fetch_assoc($old_mp_result);
        $new_amount_paid = $old_mp['amount_paid'] - $old_amount;
        $new_amount_paid = max(0, $new_amount_paid); // Prevent negative
        $current_period = get_period_number($start_date, $cycle, date('Y-m-d'));
        if ($new_amount_paid >= $amount_per) {
            $old_mp_status = 'completed';
        } else if ($old_period_number < $current_period) {
            $old_mp_status = 'overdue';
        } else {
            $old_mp_status = 'pending';
        }
        mysqli_query($conn, "UPDATE member_periods SET amount_paid = $new_amount_paid, status = '$old_mp_status' WHERE id = " . $old_mp['id']);
    }

    // Apply new amount to new period
    $new_period_number = get_period_number($start_date, $cycle, $contributionDate);
    $mp_query = "SELECT * FROM member_periods WHERE member_id = $member_id AND hui_id = $hui_id AND period_number = $new_period_number";
    $mp_result = mysqli_query($conn, $mp_query);
    if (mysqli_num_rows($mp_result) == 0) {
        mysqli_query($conn, "INSERT INTO member_periods (member_id, hui_id, period_number, amount_paid, status) VALUES ($member_id, $hui_id, $new_period_number, 0.00, 'pending')");
        $amount_paid = 0.0;
    } else {
        $mp_row = mysqli_fetch_assoc($mp_result);
        $amount_paid = floatval($mp_row['amount_paid']);
    }

    $amount_paid += $amount;

    // Update new period status
    $current_period = get_period_number($start_date, $cycle, date('Y-m-d'));
    if ($amount_paid >= $amount_per) {
        $mp_status = 'completed';
    } else if ($new_period_number < $current_period) {
        $mp_status = 'overdue';
    } else {
        $mp_status = 'pending';
    }

    // Update member_periods
    mysqli_query($conn, "UPDATE member_periods SET amount_paid = $amount_paid, status = '$mp_status' WHERE member_id = $member_id AND hui_id = $hui_id AND period_number = $new_period_number");

    // Update members paid_periods and owed_amount
    $paid_periods_query = "SELECT COUNT(*) as count FROM member_periods WHERE member_id = $member_id AND hui_id = $hui_id AND status = 'completed'";
    $paid_periods_result = mysqli_query($conn, $paid_periods_query);
    $paid_periods = mysqli_fetch_assoc($paid_periods_result)['count'];

    $owed_query = "SELECT SUM($amount_per - amount_paid) as owed FROM member_periods WHERE member_id = $member_id AND hui_id = $hui_id AND status != 'completed'";
    $owed_result = mysqli_query($conn, $owed_query);
    $owed_amount = floatval(mysqli_fetch_assoc($owed_result)['owed']);

    mysqli_query($conn, "UPDATE members SET paid_periods = $paid_periods, owed_amount = $owed_amount WHERE id = $member_id");

    // Set new transaction status
    $trans_status = ($mp_status == 'completed') ? 'success' : 'overdue';

    // Update transaction
    $update_query = "UPDATE `transaction` SET 
                     amount = $amount, 
                     description = '$notes', 
                     payment_time = '$payment_time', 
                     method = '$method_db', 
                     status = '$trans_status' 
                     WHERE id = $transaction_id";
    mysqli_query($conn, $update_query);

    $success_message = "Cập nhật đóng góp thành công!";
}

// Fetch member groups
$memberGroups = [];
$query = "SELECT m.id AS member_id, m.name AS member_name, m.email, h.id AS hui_id, h.name AS hui_name, h.amount_per_period 
          FROM members m INNER JOIN hui h ON m.hui_id = h.id";
$result = mysqli_query($conn, $query);
while ($row = mysqli_fetch_assoc($result)) {
    $email = $row['email'];
    if (!isset($memberGroups[$email])) {
        $memberGroups[$email] = [
            'name' => $row['member_name'],
            'email' => $email,
            'hui' => []
        ];
    }
    $memberGroups[$email]['hui'][] = [
        'hui_id' => $row['hui_id'],
        'hui_name' => $row['hui_name'],
        'amount_per_period' => $row['amount_per_period'],
        'member_id' => $row['member_id']
    ];
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ghi nhận giao dịch</title>
    <script src="https://cdn.tailwindcss.com/3.4.16"></script>
    <script>tailwind.config = { theme: { extend: { colors: { primary: '#1976D2', secondary: '#607D8B' }, borderRadius: { 'none': '0px', 'sm': '4px', DEFAULT: '8px', 'md': '12px', 'lg': '16px', 'xl': '20px', '2xl': '24px', '3xl': '32px', 'full': '9999px', 'button': '8px' } } } }</script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/remixicon/4.6.0/remixicon.min.css">
    <style>
        :where([class^="ri-"])::before {
            content: "\f3c2";
        }
    </style>
</head>
<body class="bg-gray-50">
    <!-- Sidebar -->
    <?php
    $current_page = 'Ghi Nhận Giao Dịch';
    include ("../includes/sidebar_child.php");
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
                        <h1 class="text-2xl font-bold text-gray-800">Dashboard Thống Kê</h1>
                        <p class="text-sm text-gray-600">Quản lý và theo dõi dòng tiền</p>
                    </div>
                </div>
                <div class="flex items-center space-x-4">
                    <button
                        class="w-10 h-10 flex items-center justify-center bg-gray-100 rounded-full hover:bg-gray-200">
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
                        <div class="hidden absolute right-0 mt-2 w-48 bg-white rounded-lg shadow-lg py-1 z-50"
                            id="adminMenu">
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
        <!-- Content -->
        <div class="p-6">
            <?php if (isset($success_message)): ?>
                <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded relative mb-4" role="alert">
                    <span class="block sm:inline"><?php echo $success_message; ?></span>
                </div>
            <?php endif; ?>
            <!-- Form Section -->
            <div class="bg-white rounded-lg shadow-sm mb-8">
                <div class="px-6 py-4 border-b border-gray-200">
                    <h3 class="text-lg font-semibold text-gray-800">Thông tin giao dịch</h3>
                    <p class="text-sm text-gray-600 mt-1">Ghi nhận nạp tiền hoặc rút tiền từ thành viên</p>
                </div>
                <div class="p-6">
                    <div class="mb-6">
                        <label class="relative inline-flex items-center cursor-pointer">
                            <input type="checkbox" id="transactionSwitch" class="sr-only peer">
                            <div class="w-11 h-6 bg-gray-200 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-blue-300 dark:peer-focus:ring-blue-800 rounded-full peer dark:bg-gray-700 peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all dark:border-gray-600 peer-checked:bg-blue-600"></div>
                            <span class="ml-3 text-sm font-medium text-gray-900" id="switchLabel">Nạp tiền</span>
                        </label>
                    </div>
                    <form id="transactionForm" class="grid grid-cols-1 md:grid-cols-2 gap-6" method="post">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Chọn thành viên</label>
                            <div class="relative">
                                <button type="button" id="memberSelect"
                                    class="w-full flex items-center justify-between px-4 py-3 border border-gray-300 rounded-lg bg-white text-left focus:ring-2 focus:ring-primary focus:border-transparent">
                                    <div class="flex items-center space-x-3">
                                        <div class="w-8 h-8 bg-gray-300 rounded-full flex items-center justify-center">
                                            <i class="ri-user-line text-gray-500"></i>
                                        </div>
                                        <span class="text-gray-500">Chọn thành viên...</span>
                                    </div>
                                    <div class="w-5 h-5 flex items-center justify-center">
                                        <i class="ri-arrow-down-s-line text-gray-400"></i>
                                    </div>
                                </button>
                                <div id="memberDropdown"
                                    class="absolute z-10 w-full mt-1 bg-white border border-gray-300 rounded-lg shadow-lg hidden">
                                    <div class="p-2 max-h-60 overflow-y-auto">
                                        <?php foreach ($memberGroups as $email => $group): ?>
                                            <div class="flex items-center space-x-3 px-3 py-2 hover:bg-gray-50 rounded cursor-pointer member-option"
                                                data-value="<?php echo htmlspecialchars($email); ?>">
                                                <div class="w-8 h-8 bg-blue-500 rounded-full flex items-center justify-center">
                                                    <span class="text-white text-sm font-medium"><?php echo strtoupper(substr($group['name'], 0, 1)); ?></span>
                                                </div>
                                                <div>
                                                    <div class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($group['name']); ?></div>
                                                    <div class="text-xs text-gray-500"><?php echo htmlspecialchars($email); ?></div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Chọn dây hụi</label>
                            <div class="relative">
                                <button type="button" id="huiSelect"
                                    class="w-full flex items-center justify-between px-4 py-3 border border-gray-300 rounded-lg bg-white text-left focus:ring-2 focus:ring-primary focus:border-transparent">
                                    <span class="text-gray-500">Chọn dây hụi...</span>
                                    <div class="w-5 h-5 flex items-center justify-center">
                                        <i class="ri-arrow-down-s-line text-gray-400"></i>
                                    </div>
                                </button>
                                <div id="huiDropdown"
                                    class="absolute z-10 w-full mt-1 bg-white border border-gray-300 rounded-lg shadow-lg hidden">
                                    <div class="p-2 max-h-60 overflow-y-auto" id="huiOptions">
                                        <!-- Options added by JS -->
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Số tiền</label>
                            <div class="relative">
                                <input type="text" id="amountDisplay"
                                    class="w-full px-4 py-3 pr-12 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent text-sm"
                                    placeholder="0">
                                <input type="hidden" id="amount" name="amount">
                                <div class="absolute inset-y-0 right-0 flex items-center pr-4">
                                    <span class="text-sm text-gray-500">VND</span>
                                </div>
                            </div>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Ngày giao dịch</label>
                            <div class="relative">
                                <input type="date" id="contributionDate" name="contributionDate"
                                    class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent text-sm">
                            </div>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Phương thức thanh toán</label>
                            <div class="relative">
                                <button type="button" id="paymentSelect"
                                    class="w-full flex items-center justify-between px-4 py-3 border border-gray-300 rounded-lg bg-white text-left focus:ring-2 focus:ring-primary focus:border-transparent">
                                    <span class="text-gray-500">Chọn phương thức...</span>
                                    <div class="w-5 h-5 flex items-center justify-center">
                                        <i class="ri-arrow-down-s-line text-gray-400"></i>
                                    </div>
                                </button>
                                <div id="paymentDropdown"
                                    class="absolute z-10 w-full mt-1 bg-white border border-gray-300 rounded-lg shadow-lg hidden">
                                    <div class="p-2">
                                        <div class="flex items-center space-x-3 px-3 py-2 hover:bg-gray-50 rounded cursor-pointer payment-option"
                                            data-value="chuyen-khoan">
                                            <div class="w-5 h-5 flex items-center justify-center">
                                                <i class="ri-bank-card-line text-primary"></i>
                                            </div>
                                            <span class="text-sm text-gray-900">Chuyển khoản</span>
                                        </div>
                                        <div class="flex items-center space-x-3 px-3 py-2 hover:bg-gray-50 rounded cursor-pointer payment-option"
                                            data-value="tien-mat">
                                            <div class="w-5 h-5 flex items-center justify-center">
                                                <i class="ri-money-dollar-circle-line text-green-600"></i>
                                            </div>
                                            <span class="text-sm text-gray-900">Tiền mặt</span>
                                        </div>
                                        <div class="flex items-center space-x-3 px-3 py-2 hover:bg-gray-50 rounded cursor-pointer payment-option"
                                            data-value="vi-dien-tu">
                                            <div class="w-5 h-5 flex items-center justify-center">
                                                <i class="ri-smartphone-line text-orange-600"></i>
                                            </div>
                                            <span class="text-sm text-gray-900">Ví điện tử</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="md:col-span-2">
                            <label class="block text-sm font-medium text-gray-700 mb-2">Ghi chú</label>
                            <textarea id="notes" name="notes" rows="3"
                                class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent text-sm resize-none"
                                placeholder="Nhập ghi chú (không bắt buộc)..."></textarea>
                        </div>
                        <input type="hidden" id="member_id" name="member_id">
                        <input type="hidden" id="hui_id" name="hui_id">
                        <input type="hidden" id="payment_method" name="method">
                        <input type="hidden" id="transaction_type" name="transaction_type" value="deposit">
                        <div class="md:col-span-2 flex justify-end">
                            <button type="submit"
                                class="px-6 py-3 bg-primary text-white rounded-button hover:bg-blue-700 !rounded-button whitespace-nowrap">
                                <i class="ri-check-line mr-2"></i>Xác nhận ghi nhận
                            </button>
                        </div>
                    </form>
                </div>
            </div>
            <!-- Recent Transactions Table -->
            <div class="bg-white rounded-lg shadow-sm">
                <div class="px-6 py-4 border-b border-gray-200">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between">
                        <h3 class="text-lg font-semibold text-gray-800 mb-4 sm:mb-0">Danh sách giao dịch gần đây</h3>
                        <div class="flex flex-col sm:flex-row space-y-2 sm:space-y-0 sm:space-x-3">
                            <div class="relative">
                                <input type="text" placeholder="Tìm kiếm thành viên..."
                                    class="pl-10 pr-4 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary focus:border-transparent">
                                <div class="absolute inset-y-0 left-0 pl-3 flex items-center">
                                    <i class="ri-search-line text-gray-400"></i>
                                </div>
                            </div>
                            <button
                                class="px-4 py-2 bg-green-600 text-white rounded-button text-sm hover:bg-green-700 !rounded-button whitespace-nowrap">
                                <i class="ri-file-excel-line mr-2"></i>Xuất Excel
                            </button>
                        </div>
                    </div>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Tên thành viên</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Số tiền</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Ngày giao dịch</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Phương thức</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Loại</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Trạng thái</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Thao tác</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200">
                            <?php
                            // Fetch recent transactions dynamically
                            $recent_query = "SELECT t.*, m.name AS member_name, m.email AS member_email, h.id AS hui_id 
                                             FROM `transaction` t 
                                             INNER JOIN members m ON t.member_id = m.id 
                                             INNER JOIN hui h ON t.hui_id = h.id 
                                             ORDER BY t.payment_time DESC LIMIT 5";
                            $recent_result = mysqli_query($conn, $recent_query);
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
                            $method_values = [
                                'bank_transfer' => 'chuyen-khoan',
                                'cash' => 'tien-mat',
                                'e_wallet' => 'vi-dien-tu',
                                'credit_card' => 'chuyen-khoan'
                            ];
                            $status_badges = [
                                'success' => '<span class="px-2 py-1 text-xs font-medium bg-green-100 text-green-800 rounded-full">Đã xác nhận</span>',
                                'pending' => '<span class="px-2 py-1 text-xs font-medium bg-yellow-100 text-yellow-800 rounded-full">Chờ xác nhận</span>',
                                'overdue' => '<span class="px-2 py-1 text-xs font-medium bg-red-100 text-red-800 rounded-full">Quá hạn</span>'
                            ];
                            $status_values = [
                                'success' => 'confirmed',
                                'pending' => 'pending',
                                'overdue' => 'overdue'
                            ];
                            $type_labels = [
                                'income' => '<span class="px-2 py-1 text-xs font-medium bg-blue-100 text-blue-800 rounded-full">Nạp tiền</span>',
                                'expense' => '<span class="px-2 py-1 text-xs font-medium bg-orange-100 text-orange-800 rounded-full">Rút tiền</span>'
                            ];
                            while ($trans = mysqli_fetch_assoc($recent_result)):
                                $initial = strtoupper(substr($trans['member_name'], 0, 1));
                                $amount_formatted = '₫' . number_format($trans['amount'], 0, ',', ',');
                                $amount_raw = $trans['amount'];
                                $date_formatted = date('d/m/Y H:i', strtotime($trans['payment_time']));
                                $date_input = date('Y-m-d', strtotime($trans['payment_time']));
                                $method_icon = $method_icons[$trans['method']] ?? '<i class="ri-bank-card-line text-primary"></i>';
                                $method_name = $method_names[$trans['method']] ?? 'Chuyển khoản';
                                $method_value = $method_values[$trans['method']] ?? 'chuyen-khoan';
                                $status_badge = $status_badges[$trans['status']] ?? '<span class="px-2 py-1 text-xs font-medium bg-gray-100 text-gray-800 rounded-full">Không xác định</span>';
                                $status_value = $status_values[$trans['status']] ?? 'pending';
                                $notes = htmlspecialchars($trans['description'] ?? '');
                                $transaction_id = $trans['id'];
                                $member_id = $trans['member_id'];
                                $hui_id = $trans['hui_id'];
                                $type_badge = $type_labels[$trans['type']] ?? '<span class="px-2 py-1 text-xs font-medium bg-gray-100 text-gray-800 rounded-full">Không xác định</span>';
                            ?>
                                <tr>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="flex items-center">
                                            <div class="w-8 h-8 bg-blue-500 rounded-full flex items-center justify-center mr-3">
                                                <span class="text-white text-sm font-medium"><?php echo $initial; ?></span>
                                            </div>
                                            <div>
                                                <div class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($trans['member_name']); ?></div>
                                                <div class="text-sm text-gray-500"><?php echo htmlspecialchars($trans['member_email']); ?></div>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900"><?php echo $amount_formatted; ?></td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500"><?php echo date('d/m/Y', strtotime($trans['payment_time'])); ?></td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="flex items-center text-sm text-gray-500">
                                            <div class="w-4 h-4 flex items-center justify-center mr-2">
                                                <?php echo $method_icon; ?>
                                            </div>
                                            <?php echo $method_name; ?>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <?php echo $type_badge; ?>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <?php echo $status_badge; ?>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                        <button class="text-primary hover:text-blue-700 mr-3 view-details"
                                            data-id="<?php echo $transaction_id; ?>"
                                            data-member-name="<?php echo htmlspecialchars($trans['member_name']); ?>"
                                            data-member-email="<?php echo htmlspecialchars($trans['member_email']); ?>"
                                            data-amount="<?php echo $amount_raw; ?>"
                                            data-date="<?php echo $date_formatted; ?>"
                                            data-method="<?php echo $method_name; ?>"
                                            data-method-icon="<?php echo htmlspecialchars($method_icon); ?>"
                                            data-status="<?php echo $trans['status']; ?>"
                                            data-notes="<?php echo $notes; ?>"
                                            data-transaction-id="TXN<?php echo $transaction_id; ?>">
                                            <i class="ri-eye-line"></i>
                                        </button>
                                        <button class="text-gray-400 hover:text-gray-600 edit-contribution"
                                            data-id="<?php echo $transaction_id; ?>"
                                            data-member-name="<?php echo htmlspecialchars($trans['member_name']); ?>"
                                            data-member-email="<?php echo htmlspecialchars($trans['member_email']); ?>"
                                            data-amount="<?php echo $amount_raw; ?>"
                                            data-date="<?php echo $date_input; ?>"
                                            data-method="<?php echo $method_value; ?>"
                                            data-status="<?php echo $status_value; ?>"
                                            data-notes="<?php echo $notes; ?>"
                                            data-member-id="<?php echo $member_id; ?>"
                                            data-hui-id="<?php echo $hui_id; ?>">
                                            <i class="ri-edit-line"></i>
                                        </button>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
                <div class="px-6 py-3 bg-gray-50 border-t border-gray-200">
                    <div class="flex items-center justify-between">
                        <div class="text-sm text-gray-700">
                            Hiển thị <span class="font-medium">1</span> đến <span class="font-medium">5</span> trong
                            tổng số <span class="font-medium">127</span> kết quả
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
    <script id="formToggle">
        document.addEventListener('DOMContentLoaded', function () {
            const transactionSwitch = document.getElementById('transactionSwitch');
            const switchLabel = document.getElementById('switchLabel');
            const transactionType = document.getElementById('transaction_type');
            const formTitle = document.querySelector('.bg-white .border-b h3');
            const formDescription = document.querySelector('.bg-white .border-b p');
            transactionSwitch.addEventListener('change', function () {
                if (this.checked) {
                    switchLabel.textContent = 'Rút tiền';
                    transactionType.value = 'withdraw';
                    formTitle.textContent = 'Thông tin rút tiền';
                    formDescription.textContent = 'Ghi nhận khoản rút tiền từ thành viên';
                } else {
                    switchLabel.textContent = 'Nạp tiền';
                    transactionType.value = 'deposit';
                    formTitle.textContent = 'Thông tin nạp tiền';
                    formDescription.textContent = 'Ghi nhận khoản nạp tiền từ thành viên';
                }
            });
        });
    </script>
    <script id="dropdownHandlers">
        document.addEventListener('DOMContentLoaded', function () {
            const memberSelect = document.getElementById('memberSelect');
            const memberDropdown = document.getElementById('memberDropdown');
            const memberOptions = document.querySelectorAll('.member-option');
            const paymentSelect = document.getElementById('paymentSelect');
            const paymentDropdown = document.getElementById('paymentDropdown');
            const paymentOptions = document.querySelectorAll('.payment-option');
            const huiSelect = document.getElementById('huiSelect');
            const huiDropdown = document.getElementById('huiDropdown');
            const memberData = <?php echo json_encode($memberGroups); ?>;
            memberSelect.addEventListener('click', function () {
                memberDropdown.classList.toggle('hidden');
                paymentDropdown.classList.add('hidden');
                huiDropdown.classList.add('hidden');
            });
            paymentSelect.addEventListener('click', function () {
                paymentDropdown.classList.toggle('hidden');
                memberDropdown.classList.add('hidden');
                huiDropdown.classList.add('hidden');
            });
            huiSelect.addEventListener('click', function () {
                huiDropdown.classList.toggle('hidden');
                memberDropdown.classList.add('hidden');
                paymentDropdown.classList.add('hidden');
            });
            memberOptions.forEach(option => {
                option.addEventListener('click', function () {
                    const email = this.dataset.value;
                    const group = memberData[email];
                    const avatar = this.querySelector('.w-8').cloneNode(true);
                    const name = this.querySelector('.text-sm.font-medium').textContent;
                    memberSelect.querySelector('.flex.items-center.space-x-3').innerHTML = '';
                    memberSelect.querySelector('.flex.items-center.space-x-3').appendChild(avatar);
                    const nameSpan = document.createElement('span');
                    nameSpan.className = 'text-gray-900';
                    nameSpan.textContent = name;
                    memberSelect.querySelector('.flex.items-center.space-x-3').appendChild(nameSpan);
                    memberDropdown.classList.add('hidden');
                    // Populate hui options
                    const huiOptionsContainer = document.getElementById('huiOptions');
                    huiOptionsContainer.innerHTML = '';
                    group.hui.forEach(h => {
                        const div = document.createElement('div');
                        div.className = 'flex items-center space-x-3 px-3 py-2 hover:bg-gray-50 rounded cursor-pointer hui-option';
                        div.dataset.huiId = h.hui_id;
                        div.dataset.memberId = h.member_id;
                        div.dataset.amountPer = h.amount_per_period;
                        div.innerHTML = `
                            <div class="w-8 h-8 bg-gray-300 rounded-full flex items-center justify-center">
                                <i class="ri-group-line text-gray-500"></i>
                            </div>
                            <div>
                                <div class="text-sm font-medium text-gray-900">${h.hui_name}</div>
                                <div class="text-xs text-gray-500">Số tiền mỗi kỳ: ${parseInt(h.amount_per_period).toLocaleString('vi-VN')} VND</div>
                            </div>
                        `;
                        huiOptionsContainer.appendChild(div);
                    });
                    // Add events to new hui options
                    const huiOptions = document.querySelectorAll('.hui-option');
                    huiOptions.forEach(opt => {
                        opt.addEventListener('click', function () {
                            const huiName = this.querySelector('.text-sm.font-medium').textContent;
                            huiSelect.querySelector('span').textContent = huiName;
                            document.getElementById('hui_id').value = this.dataset.huiId;
                            document.getElementById('member_id').value = this.dataset.memberId;
                            huiDropdown.classList.add('hidden');
                        });
                    });
                });
            });
            paymentOptions.forEach(option => {
                option.addEventListener('click', function () {
                    const icon = option.querySelector('i').cloneNode(true);
                    const text = option.querySelector('span').textContent;
                    paymentSelect.innerHTML = `
                        <div class="flex items-center space-x-3">
                            <div class="w-5 h-5 flex items-center justify-center">
                                ${icon.outerHTML}
                            </div>
                            <span class="text-gray-900">${text}</span>
                        </div>
                        <div class="w-5 h-5 flex items-center justify-center">
                            <i class="ri-arrow-down-s-line text-gray-400"></i>
                        </div>
                    `;
                    document.getElementById('payment_method').value = this.dataset.value;
                    paymentDropdown.classList.add('hidden');
                });
            });
            document.addEventListener('click', function (e) {
                if (!memberSelect.contains(e.target) && !memberDropdown.contains(e.target)) {
                    memberDropdown.classList.add('hidden');
                }
                if (!paymentSelect.contains(e.target) && !paymentDropdown.contains(e.target)) {
                    paymentDropdown.classList.add('hidden');
                }
                if (!huiSelect.contains(e.target) && !huiDropdown.contains(e.target)) {
                    huiDropdown.classList.add('hidden');
                }
            });
        });
    </script>
    <script id="amountFormatter">
        document.addEventListener('DOMContentLoaded', function () {
            const amountDisplay = document.getElementById('amountDisplay');
            const amountHidden = document.getElementById('amount');
            const contributionDate = document.getElementById('contributionDate');
            const form = document.querySelector('form');
            const today = new Date();
            contributionDate.value = today.toISOString().split('T')[0];
            amountDisplay.addEventListener('input', function () {
                let value = this.value.replace(/[^\d]/g, '');
                amountHidden.value = value;
                if (value) {
                    value = parseInt(value).toLocaleString('vi-VN');
                }
                this.value = value;
            });
            amountDisplay.addEventListener('focus', function () {
                this.select();
            });
            form.addEventListener('submit', function () {
                amountHidden.value = amountDisplay.value.replace(/[^\d]/g, '');
            });
            const editAmountDisplay = document.getElementById('editAmountDisplay');
            const editAmountHidden = document.getElementById('editAmount');
            editAmountDisplay.addEventListener('input', function () {
                let value = this.value.replace(/[^\d]/g, '');
                editAmountHidden.value = value;
                if (value) {
                    value = parseInt(value).toLocaleString('vi-VN');
                }
                this.value = value;
            });
            editAmountDisplay.addEventListener('focus', function () {
                this.select();
            });
            document.getElementById('editForm').addEventListener('submit', function () {
                editAmountHidden.value = editAmountDisplay.value.replace(/[^\d]/g, '');
            });
        });
    </script>
    <script id="modalHandler">
        document.addEventListener('DOMContentLoaded', function () {
            const viewModal = document.getElementById('contributionModal');
            const editModal = document.getElementById('editModal');
            const closeModal = document.getElementById('closeModal');
            const closeModalButton = document.getElementById('closeModalButton');
            const closeEditModal = document.getElementById('closeEditModal');
            const cancelEdit = document.getElementById('cancelEdit');
            const viewButtons = document.querySelectorAll('.view-details');
            const editButtons = document.querySelectorAll('.edit-contribution');
            const editPaymentSelect = document.getElementById('editPaymentSelect');
            const editPaymentDropdown = document.getElementById('editPaymentDropdown');
            const editPaymentOptions = document.querySelectorAll('.edit-payment-option');
            const editStatusSelect = document.getElementById('editStatusSelect');
            const editStatusDropdown = document.getElementById('editStatusDropdown');
            const editStatusOptions = document.querySelectorAll('.edit-status-option');
            const statusClasses = {
                'success': 'bg-green-100 text-green-800',
                'pending': 'bg-yellow-100 text-yellow-800',
                'overdue': 'bg-red-100 text-red-800'
            };
            const statusText = {
                'success': 'Đã xác nhận',
                'pending': 'Chờ xác nhận',
                'overdue': 'Quá hạn'
            };
            const methodIcons = {
                'chuyen-khoan': '<i class="ri-bank-card-line text-primary"></i>',
                'tien-mat': '<i class="ri-money-dollar-circle-line text-green-600"></i>',
                'vi-dien-tu': '<i class="ri-smartphone-line text-orange-600"></i>'
            };
            function showViewModal(data) {
                viewModal.querySelector('.member-initial').textContent = data.memberName.charAt(0).toUpperCase();
                viewModal.querySelector('.member-name').textContent = data.memberName;
                viewModal.querySelector('.member-email').textContent = data.memberEmail;
                viewModal.querySelector('.contribution-amount').textContent = '₫' + parseInt(data.amount).toLocaleString('vi-VN');
                viewModal.querySelector('.contribution-date').textContent = data.date;
                viewModal.querySelector('.payment-method-icon').innerHTML = data.methodIcon;
                viewModal.querySelector('.payment-method').textContent = data.method;
                viewModal.querySelector('.transaction-id').textContent = data.transactionId;
                viewModal.querySelector('.contribution-notes').textContent = data.notes || 'Không có ghi chú';
                const statusSpan = viewModal.querySelector('.contribution-status');
                statusSpan.textContent = statusText[data.status] || 'Không xác định';
                statusSpan.className = `px-2 py-1 text-xs font-medium ${statusClasses[data.status] || 'bg-gray-100 text-gray-800'} rounded-full`;
                viewModal.classList.remove('hidden');
                document.body.style.overflow = 'hidden';
            }
            function showEditModal(data) {
                editModal.querySelector('.edit-member-initial').textContent = data.memberName.charAt(0).toUpperCase();
                editModal.querySelector('.edit-member-name').textContent = data.memberName;
                editModal.querySelector('.edit-member-email').textContent = data.memberEmail;
                editModal.querySelector('#editAmountDisplay').value = parseInt(data.amount).toLocaleString('vi-VN');
                editModal.querySelector('#editAmount').value = data.amount;
                editModal.querySelector('#editDate').value = data.date;
                editModal.querySelector('#editNotes').value = data.notes;
                editModal.querySelector('#edit_transaction_id').value = data.id;
                editModal.querySelector('#edit_member_id').value = data.memberId;
                editModal.querySelector('#edit_hui_id').value = data.huiId;
                // Set payment method
                const methodText = {
                    'chuyen-khoan': 'Chuyển khoản',
                    'tien-mat': 'Tiền mặt',
                    'vi-dien-tu': 'Ví điện tử'
                };
                editPaymentSelect.innerHTML = `
                    <div class="flex items-center space-x-3">
                        <div class="w-5 h-5 flex items-center justify-center">
                            ${methodIcons[data.method]}
                        </div>
                        <span class="text-gray-900">${methodText[data.method]}</span>
                    </div>
                    <div class="w-5 h-5 flex items-center justify-center">
                        <i class="ri-arrow-down-s-line text-gray-400"></i>
                    </div>
                `;
                editModal.querySelector('#edit_payment_method').value = data.method;
                // Set status
                editStatusSelect.innerHTML = `
                    <span class="px-2 py-1 text-xs font-medium ${statusClasses[data.status]} rounded-full">${statusText[data.status]}</span>
                    <div class="w-5 h-5 flex items-center justify-center">
                        <i class="ri-arrow-down-s-line text-gray-400"></i>
                    </div>
                `;
                editModal.querySelector('#edit_status').value = data.status;
                editModal.classList.remove('hidden');
                document.body.style.overflow = 'hidden';
            }
            function hideViewModal() {
                viewModal.classList.add('hidden');
                document.body.style.overflow = '';
            }
            function hideEditModal() {
                editModal.classList.add('hidden');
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
            editButtons.forEach(button => {
                button.addEventListener('click', function () {
                    const data = {
                        id: this.dataset.id,
                        memberName: this.dataset.memberName,
                        memberEmail: this.dataset.memberEmail,
                        amount: this.dataset.amount,
                        date: this.dataset.date,
                        method: this.dataset.method,
                        status: this.dataset.status,
                        notes: this.dataset.notes,
                        memberId: this.dataset.memberId,
                        huiId: this.dataset.huiId
                    };
                    showEditModal(data);
                });
            });
            closeModal.addEventListener('click', hideViewModal);
            closeModalButton.addEventListener('click', hideViewModal);
            viewModal.addEventListener('click', function (e) {
                if (e.target === viewModal) {
                    hideViewModal();
                }
            });
            closeEditModal.addEventListener('click', hideEditModal);
            cancelEdit.addEventListener('click', hideEditModal);
            editModal.addEventListener('click', function (e) {
                if (e.target === editModal) {
                    hideEditModal();
                }
            });
            editPaymentSelect.addEventListener('click', function () {
                editPaymentDropdown.classList.toggle('hidden');
                editStatusDropdown.classList.add('hidden');
            });
            editStatusSelect.addEventListener('click', function () {
                editStatusDropdown.classList.toggle('hidden');
                editPaymentDropdown.classList.add('hidden');
            });
            editPaymentOptions.forEach(option => {
                option.addEventListener('click', function () {
                    const icon = option.querySelector('i').cloneNode(true);
                    const text = option.querySelector('span').textContent;
                    editPaymentSelect.innerHTML = `
                        <div class="flex items-center space-x-3">
                            <div class="w-5 h-5 flex items-center justify-center">
                                ${icon.outerHTML}
                            </div>
                            <span class="text-gray-900">${text}</span>
                        </div>
                        <div class="w-5 h-5 flex items-center justify-center">
                            <i class="ri-arrow-down-s-line text-gray-400"></i>
                        </div>
                    `;
                    document.getElementById('edit_payment_method').value = this.dataset.value;
                    editPaymentDropdown.classList.add('hidden');
                });
            });
            editStatusOptions.forEach(option => {
                option.addEventListener('click', function () {
                    const status = option.querySelector('span').cloneNode(true);
                    editStatusSelect.innerHTML = `
                        ${status.outerHTML}
                        <div class="w-5 h-5 flex items-center justify-center">
                            <i class="ri-arrow-down-s-line text-gray-400"></i>
                        </div>
                    `;
                    document.getElementById('edit_status').value = this.dataset.value;
                    editStatusDropdown.classList.add('hidden');
                });
            });
            document.addEventListener('click', function (e) {
                if (!editPaymentSelect.contains(e.target) && !editPaymentDropdown.contains(e.target)) {
                    editPaymentDropdown.classList.add('hidden');
                }
                if (!editStatusSelect.contains(e.target) && !editStatusDropdown.contains(e.target)) {
                    editStatusDropdown.classList.add('hidden');
                }
            });
            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape') {
                    hideViewModal();
                    hideEditModal();
                }
            });
        });
    </script>
</body>
</html>