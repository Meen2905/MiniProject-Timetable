<?php
// --- 1. การเชื่อมต่อ DATABASE ---
$host = "localhost";
$user = "root";
$pass = "";
$db   = "study_planner";

$conn = new mysqli($host, $user, $pass, $db);
$conn->set_charset("utf8mb4");

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// สร้างโฟลเดอร์สำหรับเก็บรูปถ้ายังไม่มี
$upload_dir = 'uploads/';
if (!file_exists($upload_dir)) {
    mkdir($upload_dir, 0777, true);
}

// --- 2. LOGIC จัดการข้อมูล ---

// 2.1 อัปโหลดรูปตารางเรียน
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_FILES['schedule_img']) && $_FILES['schedule_img']['error'] == 0) {
    $file_extension = strtolower(pathinfo($_FILES["schedule_img"]["name"], PATHINFO_EXTENSION));
    $new_filename = "myschedule." . $file_extension; 
    $target_file = $upload_dir . $new_filename;

    // ลบไฟล์รูปเก่าทุกลูกที่ชื่อ myschedule เพื่อป้องกันนามสกุลซ้ำ
    array_map('unlink', glob($upload_dir . "myschedule.*"));

    if (move_uploaded_file($_FILES["schedule_img"]["tmp_name"], $target_file)) {
        header("Location: /Smart_Study_Planner/index.php");
        exit();
    }
}

// 2.2 เพิ่มการบ้าน
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'add') {
    $subject = $_POST['subject'];
    $task = $_POST['task'];
    $priority = $_POST['priority'];
    $deadline = $_POST['deadline'];

    $stmt = $conn->prepare("INSERT INTO homeworks (subject, task, priority, deadline) VALUES (?, ?, ?, ?)");
    $stmt->bind_param("ssss", $subject, $task, $priority, $deadline);
    $stmt->execute();
    header("Location: index.php");
    exit();
}

// 2.3 อัปเดตสถานะ
if (isset($_GET['update_status']) && isset($_GET['id'])) {
    $id = $_GET['id'];
    $status = $_GET['update_status'];
    $stmt = $conn->prepare("UPDATE homeworks SET status = ? WHERE id = ?");
    $stmt->bind_param("si", $status, $id);
    $stmt->execute();
    header("Location: index.php");
    exit();
}

// 2.4 ลบการบ้าน
if (isset($_GET['delete'])) {
    $id = $_GET['delete'];
    $stmt = $conn->prepare("DELETE FROM homeworks WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    header("Location: index.php");
    exit();
}

// --- 3. ดึงข้อมูลแสดงผล ---
$result = $conn->query("SELECT * FROM homeworks ORDER BY status DESC, deadline ASC");
$homeworks = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];

// ค้นหาไฟล์รูปภาพตารางเรียน
$uploaded_files = glob($upload_dir . "myschedule.*");
$schedule_path = !empty($uploaded_files) ? $upload_dir . basename($uploaded_files[0]) : null;

// --- 4. HELPER FUNCTIONS ---

// ฟังก์ชันแสดงสถานะเป็นภาษาไทยและสี
function getStatusBadge($status) {
    switch ($status) {
        case 'Not Started': 
            return '<span class="badge bg-danger">ยังไม่เริ่ม</span>'; 
        case 'In Progress': 
            return '<span class="badge bg-warning text-dark">กำลังทำ</span>'; 
        case 'Completed':   
            return '<span class="badge bg-success">เสร็จแล้ว</span>'; 
        default: 
            return '<span class="badge bg-secondary">'.$status.'</span>';
    }
}

function calculateCountdown($deadline) {
    $now = new DateTime();
    $target = new DateTime($deadline);
    if ($now > $target) return "<span class='text-danger fw-bold'>❌ หมดเขตแล้ว</span>";
    $diff = $now->diff($target);
    if ($diff->days > 0) return $diff->format('%a วัน %h ชม.');
    return "<span class='text-danger animate-pulse fw-bold'>" . $diff->format('%h ชม. %i นาที') . "</span>";
}
?>

<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Smart Study Planner</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@300;400;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <style>
        body { font-family: 'Sarabun', sans-serif; background-color: #f8f9fa; }
        .card { border-radius: 15px; border: none; box-shadow: 0 5px 15px rgba(0,0,0,0.05); }
        .nav-pills .nav-link { color: #6c757d; font-weight: bold; border-radius: 10px; padding: 10px 25px; }
        .nav-pills .nav-link.active { background-color: #4834d4; color: white !important; }
        .img-schedule { max-width: 100%; height: auto; border-radius: 15px; border: 3px solid #fff; box-shadow: 0 10px 30px rgba(0,0,0,0.1); }
        .btn-quick { background-color: #4834d4; color: white; border-radius: 10px; }
        .animate-pulse { animation: pulse 2s infinite; }
        @keyframes pulse { 0% { opacity: 1; } 50% { opacity: 0.5; } 100% { opacity: 1; } }
    </style>
</head>
<body>

<div class="container py-5">
    <div class="text-center mb-5">
        <h1 class="fw-bold">🚀 Smart Study Planner</h1>
        <p class="text-muted">ระบบจัดการการบ้านและตารางเรียนส่วนตัว</p>
    </div>

    <ul class="nav nav-pills justify-content-center mb-4" id="pills-tab" role="tablist">
        <li class="nav-item">
            <button class="nav-link active" data-bs-toggle="pill" data-bs-target="#tab-homework" type="button">📝 รายการการบ้าน</button>
        </li>
        <li class="nav-item">
            <button class="nav-link" data-bs-toggle="pill" data-bs-target="#tab-schedule" type="button">📅 ตารางเรียน (รูปภาพ)</button>
        </li>
    </ul>

    <div class="tab-content">
        <div class="tab-pane fade show active" id="tab-homework">
            <div class="card p-4 mb-4">
                <h5 class="fw-bold mb-3"><i class="bi bi-plus-circle-fill"></i> จดการบ้านใหม่</h5>
                <form class="row g-2" method="POST">
                    <input type="hidden" name="action" value="add">
                    <div class="col-md-3"><input type="text" name="subject" class="form-control" placeholder="ชื่อวิชา..." required></div>
                    <div class="col-md-3"><input type="text" name="task" class="form-control" placeholder="หัวข้องาน..." required></div>
                    <div class="col-md-2">
                        <select name="priority" class="form-select">
                            <option value="Urgent">🔥 ด่วนมาก</option>
                            <option value="High">👥 งานกลุ่ม</option>
                            <option value="Medium" selected>👤 งานเดี่ยว</option>
                        </select>
                    </div>
                    <div class="col-md-3"><input type="datetime-local" name="deadline" class="form-control" required></div>
                    <div class="col-md-1"><button type="submit" class="btn btn-quick w-100">จด!</button></div>
                </form>
            </div>

            <div class="row">
                <?php foreach ($homeworks as $h): ?>
                    <div class="col-md-4 mb-4">
                        <div class="card h-100 p-3">
                            <div class="d-flex justify-content-between">
                                <span class="badge bg-light text-dark border"><?php echo htmlspecialchars($h['subject']); ?></span>
                                <?php echo getStatusBadge($h['status']); ?>
                            </div>
                            <h5 class="fw-bold mt-3"><?php echo htmlspecialchars($h['task']); ?></h5>
                            <div class="mb-3 mt-auto">⏳ <?php echo calculateCountdown($h['deadline']); ?></div>
                            <div class="d-flex justify-content-between">
                                <div class="dropdown">
                                    <button class="btn btn-sm btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown">เปลี่ยนสถานะ</button>
                                    <ul class="dropdown-menu">
                                        <li><a class="dropdown-item" href="?update_status=Not Started&id=<?php echo $h['id']; ?>">ยังไม่เริ่ม</a></li>
                                        <li><a class="dropdown-item" href="?update_status=In Progress&id=<?php echo $h['id']; ?>">กำลังทำ</a></li>
                                        <li><a class="dropdown-item" href="?update_status=Completed&id=<?php echo $h['id']; ?>">เสร็จแล้ว</a></li>
                                    </ul>
                                </div>
                                <a href="?delete=<?php echo $h['id']; ?>" class="btn btn-sm text-danger" onclick="return confirm('ลบรายการนี้?')">ลบทิ้ง</a>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="tab-pane fade" id="tab-schedule">
            <div class="card p-4 text-center">
                <h5 class="fw-bold mb-4">🖼️ ตารางเรียนของฉัน</h5>
                
                <?php if ($schedule_path && file_exists($schedule_path)): ?>
                    <img src="<?php echo $schedule_path; ?>?t=<?php echo time(); ?>" class="img-schedule mb-4 mx-auto d-block">
                <?php else: ?>
                    <div class="py-5 border border-dashed rounded mb-4 bg-light text-muted">
                        <i class="bi bi-image" style="font-size: 3rem;"></i>
                        <p class="mt-2">ยังไม่มีรูปตารางเรียน อัปโหลดรูปภาพเพื่อกดดูได้ที่นี่</p>
                    </div>
                <?php endif; ?>

                <form method="POST" enctype="multipart/form-data">
                    <div class="input-group justify-content-center">
                        <input type="file" name="schedule_img" class="form-control" style="max-width: 300px;" accept="image/*" required>
                        <button class="btn btn-dark" type="submit">อัปโหลดรูป</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>