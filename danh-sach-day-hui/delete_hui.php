<?php
header('Content-Type: application/json');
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

$hui_id = isset($_POST['hui_id']) ? (int)$_POST['hui_id'] : 0;
if ($hui_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'ID dây hụi không hợp lệ']);
    exit;
}

try {
    $stmt = $pdo->prepare("DELETE FROM hui WHERE id = ?");
    $stmt->execute([$hui_id]);
    echo json_encode(['success' => true]);
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'Lỗi khi xóa dây hụi: ' . $e->getMessage()]);
}
?>