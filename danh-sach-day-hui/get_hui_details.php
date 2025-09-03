<?php
header('Content-Type: application/json; charset=utf-8');

$dsn = 'mysql:host=localhost;dbname=122-cn-tran-quoc-toan;charset=utf8';
$username = 'root';
$password = '';
try {
    $pdo = new PDO($dsn, $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    echo json_encode(['error' => 'Kết nối database thất bại: ' . $e->getMessage()]);
    exit;
}

// Lấy hui_id từ request
$hui_id = isset($_GET['hui_id']) ? (int)$_GET['hui_id'] : 0;
if ($hui_id <= 0) {
    echo json_encode(['error' => 'ID dây hụi không hợp lệ']);
    exit;
}

// Lấy thông tin dây hụi
$stmt = $pdo->prepare("
    SELECT h.*, 
           (SELECT COUNT(DISTINCT t.member_id) 
            FROM transaction t 
            WHERE t.hui_id = h.id AND t.type = 'expense' AND t.status = 'success') as completed_periods
    FROM hui h
    WHERE h.id = ?
");
$stmt->execute([$hui_id]);
$hui = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$hui) {
    echo json_encode(['error' => 'Không tìm thấy dây hụi']);
    exit;
}

// Hàm tính ngày thanh toán dự kiến cho kỳ hiện tại
function getPaymentDueDate($start_date, $cycle, $periods_completed) {
    $date = new DateTime($start_date);
    switch ($cycle) {
        case 'weekly':
            $date->modify("+".(7 * $periods_completed)." days");
            break;
        case 'biweekly':
            $date->modify("+".(14 * $periods_completed)." days");
            break;
        case 'monthly':
            $date->modify("+".($periods_completed)." months");
            break;
        case 'bimonthly':
            $date->modify("+".(2 * $periods_completed)." months");
            break;
        case 'quarterly':
            $date->modify("+".(3 * $periods_completed)." months");
            break;
    }
    return $date->format('Y-m-d');
}

// Lấy danh sách thành viên
$stmt = $pdo->prepare("
    SELECT m.id, m.name, m.phone, m.join_date, m.paid_periods, m.status
    FROM members m
    WHERE m.hui_id = ?
");
$stmt->execute([$hui_id]);
$members = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Tính toán trạng thái thanh toán và khoản nợ
$current_date = new DateTime();
$members_data = [];
foreach ($members as &$member) {
    $join_date = new DateTime($member['join_date']);
    $periods_since_join = 0;
    $expected_payment_date = new DateTime($hui['start_date']);
    
    // Tính số kỳ dự kiến từ join_date đến hiện tại
    while ($expected_payment_date <= $current_date) {
        $periods_since_join++;
        $expected_payment_date = new DateTime(getPaymentDueDate($hui['start_date'], $hui['cycle'], $periods_since_join));
    }
    $periods_since_join--; // Giảm đi 1 để lấy kỳ hiện tại

    // Kiểm tra giao dịch expense cho kỳ hiện tại
    $current_period_start = new DateTime(getPaymentDueDate($hui['start_date'], $hui['cycle'], $member['paid_periods']));
    $current_period_end = new DateTime(getPaymentDueDate($hui['start_date'], $hui['cycle'], $member['paid_periods'] + 1));
    
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as payment_count, SUM(amount) as total_paid
        FROM transaction
        WHERE hui_id = ? AND member_id = ? AND type = 'expense' AND status = 'success'
        AND payment_time BETWEEN ? AND ?
    ");
    $stmt->execute([$hui_id, $member['id'], $current_period_start->format('Y-m-d 00:00:00'), $current_period_end->format('Y-m-d 23:59:59')]);
    $payment = $stmt->fetch(PDO::FETCH_ASSOC);

    // Xác định trạng thái thanh toán
    $member['payment_status'] = ($payment['payment_count'] > 0 && $payment['total_paid'] >= $hui['amount_per_period']) ? 'đã đóng tiền' : 'chưa đóng tiền';

    // Tính khoản nợ
    $debt = 0;
    if ($member['payment_status'] == 'chưa đóng tiền') {
        // Tính tổng số kỳ chưa đóng từ join_date đến hiện tại
        for ($i = $member['paid_periods']; $i < $periods_since_join; $i++) {
            $period_start = new DateTime(getPaymentDueDate($hui['start_date'], $hui['cycle'], $i));
            $period_end = new DateTime(getPaymentDueDate($hui['start_date'], $hui['cycle'], $i + 1));
            
            $stmt = $pdo->prepare("
                SELECT COUNT(*) as payment_count
                FROM transaction
                WHERE hui_id = ? AND member_id = ? AND type = 'expense' AND status = 'success'
                AND payment_time BETWEEN ? AND ?
            ");
            $stmt->execute([$hui_id, $member['id'], $period_start->format('Y-m-d 00:00:00'), $period_end->format('Y-m-d 23:59:59')]);
            $period_payment = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($period_payment['payment_count'] == 0) {
                $debt += $hui['amount_per_period'];
            }
        }
    }
    $member['debt'] = $debt;
    $members_data[] = $member;
}

// Trả về dữ liệu
echo json_encode([
    'hui' => [
        'name' => $hui['name'],
        'amount_per_period' => $hui['amount_per_period'],
        'start_date' => $hui['start_date'],
        'cycle' => $hui['cycle'],
        'next_period' => getPaymentDueDate($hui['start_date'], $hui['cycle'], $hui['completed_periods']),
        'periods' => $hui['periods']
    ],
    'members' => $members_data
]);
?>
