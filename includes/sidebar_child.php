<?php
// Ensure $current_page is defined before including sidebar.php
$current_page = isset($current_page) ? $current_page : '';

// Map page names to their corresponding URLs
$pages = [
    'Trang Chính' => '../index.php',
    'Danh Sách Dây Hụi' => '../danh-sach-day-hui/index.php',
    'Tạo Dây Hụi Mới' => '../danh-sach-day-hui/add_chain.php', 
    'Quản Lý Thành Viên' => '../quan-ly-day-hui/index.php',
    'Ghi Nhận Đóng Góp' => '../thong-ke-bao-cao/index.php',
    'Chọn Người Hốt Hụi' => '../quan-ly-day-hui/select_chain.php',
    'Biểu Đồ Dòng Tiền' => '../thong-ke-bao-cao/chart.php', // Unique identifier for #
    'Lịch Sử Đóng Tiền' => '../thong-ke-bao-cao/history_payment.php', // Unique identifier for #
    'Danh Sách Đã Hốt' => '../thong-ke-bao-cao/list_chain.php'
];
?>

<!-- Sidebar -->
<div id="sidebar"
    class="fixed inset-y-0 left-0 z-50 w-64 bg-white shadow-lg transform -translate-x-full lg:translate-x-0 transition-transform duration-300 overflow-y-auto">
    <div class="flex items-center justify-between p-6 border-b">
        <h1 class="text-xl font-bold text-gray-800">Dashboard</h1>
        <button id="closeSidebar" class="lg:hidden w-6 h-6 flex items-center justify-center">
            <i class="ri-close-line text-gray-600"></i>
        </button>
    </div>
    <nav class="mt-6">
        <a href="<?php echo htmlspecialchars($pages['Trang Chính']); ?>" 
           class="flex items-center px-6 py-3 border-primary <?php echo ($current_page === 'Trang Chính') ? 'text-primary bg-blue-50 border-primary' : 'text-gray-600 hover:bg-gray-50'; ?>">
            <div class="w-5 h-5 flex items-center justify-center mr-3 border-primary">
                <i class="ri-home-line"></i>
            </div>
            Trang chính
        </a>
        <div class="px-6 py-3">
            <p class="text-xs font-medium text-gray-400 uppercase">Quản lý dây hụi</p>
        </div>
        <a href="<?php echo htmlspecialchars($pages['Danh Sách Dây Hụi']); ?>" 
           data-readdy="true" 
           class="flex items-center px-6 py-3 <?php echo ($current_page === 'Danh Sách Dây Hụi') ? 'text-primary bg-blue-50 border-r-2 border-primary' : 'text-gray-600 hover:bg-gray-50'; ?>">
            <div class="w-5 h-5 flex items-center justify-center mr-3">
                <i class="ri-list-check-line"></i>
            </div>
            Danh sách dây hụi
        </a>
        <a href="<?php echo htmlspecialchars($pages['Tạo Dây Hụi Mới']); ?>" 
           class="flex items-center px-6 py-3 <?php echo ($current_page === 'Tạo Dây Hụi Mới') ? 'text-primary bg-blue-50 border-r-2 border-primary' : 'text-gray-600 hover:bg-gray-50'; ?>">
            <div class="w-5 h-5 flex items-center justify-center mr-3">
                <i class="ri-add-circle-line"></i>
            </div>
            Tạo dây hụi mới
        </a>
        <div class="px-6 py-3">
            <p class="text-xs font-medium text-gray-400 uppercase">Chi tiết dây hụi</p>
        </div>
        <a href="<?php echo htmlspecialchars($pages['Quản Lý Thành Viên']); ?>" 
           data-readdy="true" 
           class="flex items-center px-6 py-3 <?php echo ($current_page === 'Quản Lý Thành Viên') ? 'text-primary bg-blue-50 border-r-2 border-primary' : 'text-gray-600 hover:bg-gray-50'; ?>">
            <div class="w-5 h-5 flex items-center justify-center mr-3">
                <i class="ri-team-line"></i>
            </div>
            Quản lý thành viên
        </a>
        <a href="<?php echo htmlspecialchars($pages['Chọn Người Hốt Hụi']); ?>" 
           data-readdy="true" 
           class="flex items-center px-6 py-3 <?php echo ($current_page === 'Chọn Người Hốt Hụi') ? 'text-primary bg-blue-50 border-r-2 border-primary' : 'text-gray-600 hover:bg-gray-50'; ?>">
            <div class="w-5 h-5 flex items-center justify-center mr-3">
                <i class="ri-user-star-line"></i>
            </div>
            Chọn người hốt hụi
        </a>
        <div class="px-6 py-3">
            <p class="text-xs font-medium text-gray-400 uppercase">Thống kê & Báo cáo</p>
        </div>
        <a href="<?php echo htmlspecialchars($pages['Ghi Nhận Đóng Góp']); ?>" 
           data-readdy="true" 
           class="flex items-center px-6 py-3 <?php echo ($current_page === 'Ghi Nhận Đóng Góp') ? 'text-primary bg-blue-50 border-r-2 border-primary' : 'text-gray-600 hover:bg-gray-50'; ?>">
            <div class="w-5 h-5 flex items-center justify-center mr-3">
                <i class="ri-money-dollar-circle-line"></i>
            </div>
            Ghi nhận đóng góp
        </a>
        <a href="<?php echo htmlspecialchars($pages['Biểu Đồ Dòng Tiền']); ?>" 
           class="flex items-center px-6 py-3 <?php echo ($current_page === 'Biểu Đồ Dòng Tiền') ? 'text-primary bg-blue-50 border-r-2 border-primary' : 'text-gray-600 hover:bg-gray-50'; ?>">
            <div class="w-5 h-5 flex items-center justify-center mr-3">
                <i class="ri-line-chart-line"></i>
            </div>
            Biểu đồ dòng tiền
        </a>
        <a href="<?php echo htmlspecialchars($pages['Lịch Sử Đóng Tiền']); ?>" 
           class="flex items-center px-6 py-3 <?php echo ($current_page === 'Lịch Sử Đóng Tiền') ? 'text-primary bg-blue-50 border-r-2 border-primary' : 'text-gray-600 hover:bg-gray-50'; ?>">
            <div class="w-5 h-5 flex items-center justify-center mr-3">
                <i class="ri-history-line"></i>
            </div>
            Lịch sử đóng tiền
        </a>
        <a href="<?php echo htmlspecialchars($pages['Danh Sách Đã Hốt']); ?>" 
           data-readdy="true" 
           class="flex items-center px-6 py-3 <?php echo ($current_page === 'Danh Sách Đã Hốt') ? 'text-primary bg-blue-50 border-r-2 border-primary' : 'text-gray-600 hover:bg-gray-50'; ?>">
            <div class="w-5 h-5 flex items-center justify-center mr-3">
                <i class="ri-user-received-line"></i>
            </div>
            Danh sách đã hốt
        </a>
    </nav>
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