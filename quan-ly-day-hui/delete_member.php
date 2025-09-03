<?php
header('Content-Type: application/json; charset=utf-8');
ini_set('display_errors', 0);
error_reporting(0);

$dsn = 'mysql:host=localhost;dbname=122-cn-tran-quoc-toan;charset=utf8';
$username = 'root';
$password = '';
try {
    $pdo = new PDO($dsn, $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'Kết nối database thất bại: ' . $e->getMessage()]);
    exit;
}

$member_id = isset($_POST['member_id']) ? (int)$_POST['member_id'] : 0;
if ($member_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'ID thành viên không hợp lệ']);
    exit;
}

try {
    $stmt = $pdo->prepare("DELETE FROM members WHERE id = ?");
    $stmt->execute([$member_id]);
    echo json_encode(['success' => true]);
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'Lỗi khi xóa thành viên: ' . $e->getMessage()]);
}
exit;
?>