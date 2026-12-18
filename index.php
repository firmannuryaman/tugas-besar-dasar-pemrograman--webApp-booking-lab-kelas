<?php
$host = '127.0.0.1';
$db = 'chronosalloc';
$user = 'root';
$pass = '';

$pdo = null;
$dbError = null;
try {
    $pdo = new PDO("mysql:host=$host;dbname=$db;charset=utf8mb4", $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (PDOException $exception) {
    $dbError = 'Database belum terhubung. Dashboard menampilkan data demo.';
}

function dbQuery(string $query, array $params = []): array
{
    global $pdo;
    if (!$pdo) return [];
    $statement = $pdo->prepare($query);
    $statement->execute($params);
    return $statement->fetchAll();
}

function dbExecute(string $query, array $params = []): bool
{
    global $pdo;
    if (!$pdo) return false;
    $statement = $pdo->prepare($query);
    return $statement->execute($params);
}

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function jsonResponse(array $payload): void
{
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload);
    exit;
}

function timeMinutes(string $time): int
{
    [$hours, $minutes] = array_map('intval', explode(':', substr($time, 0, 5)));
    return ($hours * 60) + $minutes;
}

function hasTimeOverlap(string $startA, string $endA, string $startB, string $endB, int $margin = 0): bool
{
    return timeMinutes($startA) < timeMinutes($endB) + $margin && timeMinutes($endA) + $margin > timeMinutes($startB);
}

function activeRule(string $ruleKey): bool
{
    $rules = dbQuery('SELECT is_active FROM constraint_rules WHERE rule_key = ?', [$ruleKey]);
    return !empty($rules) && (int)$rules[0]['is_active'] === 1;
}

function runRuleEngine(): int
{
    global $pdo;
    if (!$pdo) return 0;
    dbExecute('DELETE FROM conflict_logs WHERE resolved = 0');
    $schedules = dbQuery('SELECT s.*, c.lecturer_id, c.student_count, r.capacity, r.name AS room_name FROM schedules s JOIN courses c ON c.id = s.course_id JOIN rooms r ON r.id = s.room_id');
    $conflictCount = 0;
    foreach ($schedules as $index => $schedule) {
        if (activeRule('room_cap_match') && (int)$schedule['capacity'] < (int)$schedule['student_count']) {
            dbExecute('INSERT INTO conflict_logs (schedule_id, conflict_type, description) VALUES (?, ?, ?)', [$schedule['id'], 'Over Capacity', $schedule['room_name'] . ' hanya memiliki ' . $schedule['capacity'] . ' kursi untuk ' . $schedule['student_count'] . ' mahasiswa']);
            $conflictCount++;
        }
        foreach (array_slice($schedules, $index + 1) as $other) {
            if ($schedule['day_of_week'] !== $other['day_of_week'] || !hasTimeOverlap($schedule['start_time'], $schedule['end_time'], $other['start_time'], $other['end_time'])) continue;
            if ((int)$schedule['room_id'] === (int)$other['room_id']) {
                dbExecute('INSERT INTO conflict_logs (schedule_id, conflict_type, description) VALUES (?, ?, ?)', [$schedule['id'], 'Time Overlap', $schedule['room_name'] . ' digunakan oleh dua kelas pada waktu yang sama']);
                $conflictCount++;
            }
            if ((int)$schedule['lecturer_id'] === (int)$other['lecturer_id']) {
                dbExecute('INSERT INTO conflict_logs (schedule_id, conflict_type, description) VALUES (?, ?, ?)', [$schedule['id'], 'Lecturer Double-Booking', 'Dosen mengajar di dua jadwal yang waktunya beririsan']);
                $conflictCount++;
            }
        }
    }
    return $conflictCount;
}

function autoAllocate(): array
{
    global $pdo;
    if (!$pdo) return ['success' => true, 'message' => 'Mode demo: request simulasi berhasil dialokasikan.'];
    $requestRows = dbQuery("SELECT ar.id AS request_id, ar.course_id, c.* FROM allocation_requests ar JOIN courses c ON c.id = ar.course_id WHERE ar.request_status = 'Pending' ORDER BY ar.priority = 'High' DESC, ar.created_at ASC LIMIT 1");
    if (!$requestRows) return ['success' => false, 'message' => 'Tidak ada request yang menunggu alokasi.'];
    $request = $requestRows[0];
    $rooms = dbQuery('SELECT * FROM rooms ORDER BY capacity ASC');
    $schedules = dbQuery('SELECT s.*, c.lecturer_id, r.category AS room_category FROM schedules s JOIN courses c ON c.id = s.course_id JOIN rooms r ON r.id = s.room_id');
    $margin = activeRule('travel_time_margin') ? 15 : 0;
    $requiresCapacity = activeRule('room_cap_match');
    foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri'] as $day) {
        for ($start = 8 * 60; $start <= 17 * 60 - (int)$request['duration_minutes']; $start += 30) {
            $end = $start + (int)$request['duration_minutes'];
            $startTime = sprintf('%02d:%02d:00', intdiv($start, 60), $start % 60);
            $endTime = sprintf('%02d:%02d:00', intdiv($end, 60), $end % 60);
            foreach ($rooms as $room) {
                if ($room['category'] !== $request['preferred_category']) continue;
                if ($requiresCapacity && (int)$room['capacity'] < (int)$request['student_count']) continue;
                $available = true;
                foreach ($schedules as $schedule) {
                    if ($schedule['day_of_week'] !== $day) continue;
                    if ((int)$schedule['room_id'] === (int)$room['id'] && hasTimeOverlap($startTime, $endTime, $schedule['start_time'], $schedule['end_time'])) $available = false;
                    if ((int)$schedule['lecturer_id'] === (int)$request['lecturer_id'] && hasTimeOverlap($startTime, $endTime, $schedule['start_time'], $schedule['end_time'], $margin)) $available = false;
                    if (!$available) break;
                }
                if (!$available) continue;
                dbExecute('INSERT INTO schedules (course_id, room_id, day_of_week, start_time, end_time) VALUES (?, ?, ?, ?, ?)', [$request['course_id'], $room['id'], $day, $startTime, $endTime]);
                $scheduleId = (int)$pdo->lastInsertId();
                dbExecute("UPDATE allocation_requests SET request_status = 'Allocated' WHERE id = ?", [$request['request_id']]);
                $dayNames = ['Mon' => 'Senin', 'Tue' => 'Selasa', 'Wed' => 'Rabu', 'Thu' => 'Kamis', 'Fri' => 'Jumat'];
                $roomNames = ['Lecture Hall' => 'Ruang Kuliah', 'Meeting Room' => 'Ruang Rapat'];
                $displayRoom = str_replace(array_keys($roomNames), array_values($roomNames), $room['name']);
                return ['success' => true, 'message' => $request['code'] . ' berhasil dialokasikan ke ' . $displayRoom . ' pada hari ' . ($dayNames[$day] ?? $day) . ' pukul ' . substr($startTime, 0, 5), 'schedule_id' => $scheduleId];
            }
        }
    }
    return ['success' => false, 'message' => 'Tidak ditemukan slot yang memenuhi constraint aktif.'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'toggle_rule') {
        if ($pdo) dbExecute('UPDATE constraint_rules SET is_active = ? WHERE rule_key = ?', [(int)($_POST['is_active'] ?? 0), $_POST['rule_key'] ?? '']);
        jsonResponse(['success' => true]);
    }
    if ($action === 'run_rules') jsonResponse(['success' => true, 'conflicts' => runRuleEngine()]);
    if ($action === 'auto_allocate') jsonResponse(autoAllocate());
}

$demoRooms = [
    ['code' => 'LAB-302', 'name' => 'Lab 302 (CS)', 'category' => 'Computer Lab', 'capacity' => 45, 'utilization' => 92, 'status' => 'High'],
    ['code' => 'LH-A', 'name' => 'Lecture Hall A', 'category' => 'Lecture Hall', 'capacity' => 120, 'utilization' => 78, 'status' => 'Moderate'],
    ['code' => 'MR-03', 'name' => 'Meeting Room 3', 'category' => 'Seminar Room', 'capacity' => 15, 'utilization' => 0, 'status' => 'Available'],
    ['code' => 'LAB-201', 'name' => 'Lab 201 (Network)', 'category' => 'Computer Lab', 'capacity' => 32, 'utilization' => 64, 'status' => 'Moderate'],
];
$demoSchedules = [
    ['course_code' => 'CS-201', 'course_name' => 'Data Structures', 'room_name' => 'Lab 302', 'day_of_week' => 'Mon', 'start_time' => '08:00', 'end_time' => '10:00', 'category' => 'Computer Lab'],
    ['course_code' => 'IF-310', 'course_name' => 'Software Engineering', 'room_name' => 'Lecture Hall A', 'day_of_week' => 'Mon', 'start_time' => '10:00', 'end_time' => '12:00', 'category' => 'Lecture Hall'],
    ['course_code' => 'CS-402', 'course_name' => 'Cloud Computing', 'room_name' => 'Lab 201', 'day_of_week' => 'Tue', 'start_time' => '09:00', 'end_time' => '11:00', 'category' => 'Computer Lab'],
    ['course_code' => 'DS-205', 'course_name' => 'Data Analytics', 'room_name' => 'Lecture Hall A', 'day_of_week' => 'Wed', 'start_time' => '13:00', 'end_time' => '15:00', 'category' => 'Lecture Hall'],
    ['course_code' => 'UX-110', 'course_name' => 'User Experience', 'room_name' => 'Meeting Room 3', 'day_of_week' => 'Thu', 'start_time' => '10:00', 'end_time' => '12:00', 'category' => 'Seminar Room'],
    ['course_code' => 'CS-220', 'course_name' => 'Computer Networks', 'room_name' => 'Lab 201', 'day_of_week' => 'Fri', 'start_time' => '14:00', 'end_time' => '16:00', 'category' => 'Computer Lab'],
];
$demoRequests = [
    ['course_code' => 'AI-501', 'course_name' => 'Applied Artificial Intelligence', 'student_count' => 38, 'priority' => 'High', 'request_status' => 'Pending'],
    ['course_code' => 'IS-230', 'course_name' => 'Information Systems', 'student_count' => 28, 'priority' => 'Normal', 'request_status' => 'Pending'],
    ['course_code' => 'CS-415', 'course_name' => 'Distributed Systems', 'student_count' => 30, 'priority' => 'Normal', 'request_status' => 'Pending'],
];

$rooms = $pdo ? dbQuery("SELECT r.*, COALESCE(ROUND(SUM(TIME_TO_SEC(TIMEDIFF(s.end_time, s.start_time))) / 3600 * 100 / 40), 0) AS utilization FROM rooms r LEFT JOIN schedules s ON s.room_id = r.id GROUP BY r.id ORDER BY r.capacity DESC") : $demoRooms;
$schedules = $pdo ? dbQuery('SELECT s.*, c.code AS course_code, c.name AS course_name, r.name AS room_name, r.category FROM schedules s JOIN courses c ON c.id = s.course_id JOIN rooms r ON r.id = s.room_id ORDER BY s.day_of_week, s.start_time') : $demoSchedules;
$requests = $pdo ? dbQuery("SELECT ar.*, c.code AS course_code, c.name AS course_name, c.student_count FROM allocation_requests ar JOIN courses c ON c.id = ar.course_id WHERE ar.request_status = 'Pending' ORDER BY ar.priority = 'High' DESC, ar.created_at") : $demoRequests;
$rules = $pdo ? dbQuery('SELECT * FROM constraint_rules ORDER BY id') : [
    ['rule_key' => 'room_cap_match', 'label' => 'Kesesuaian Kapasitas Ruang', 'is_active' => 1],
    ['rule_key' => 'travel_time_margin', 'label' => 'Jeda Perjalanan Dosen', 'is_active' => 1],
    ['rule_key' => 'no_back_to_back_labs', 'label' => 'Tanpa Praktikum Berturut-turut', 'is_active' => 0],
];

$conflicts = [];
if ($pdo) {
    $conflicts = dbQuery("SELECT * FROM conflict_logs WHERE resolved = 0 ORDER BY created_at DESC");
} else {
    foreach ($schedules as $index => $schedule) {
        foreach (array_slice($schedules, $index + 1) as $other) {
            $sameRoom = $schedule['room_name'] === $other['room_name'];
            $sameDay = $schedule['day_of_week'] === $other['day_of_week'];
            $overlap = $schedule['start_time'] < $other['end_time'] && $schedule['end_time'] > $other['start_time'];
            if ($sameRoom && $sameDay && $overlap) {
                $conflicts[] = ['conflict_type' => 'Time Overlap', 'description' => $schedule['course_code'] . ' bertabrakan dengan ' . $other['course_code'] . ' di ' . $schedule['room_name']];
            }
        }
    }
}

$totalRooms = count($rooms);
$allocatedHours = 164;
$avgUtilization = $totalRooms ? round(array_sum(array_map(static fn (array $room): float => (float)($room['utilization'] ?? 0), $rooms)) / $totalRooms, 1) : 0;
$activeConflicts = count($conflicts);
$systemHealthy = $activeConflicts === 0;
$categoryClass = static function (string $category): string {
    return match ($category) {
        'Computer Lab' => 'navy',
        'Lecture Hall' => 'sage',
        default => 'coral',
    };
};
$categoryLabel = static function (string $category): string {
    return match ($category) {
        'Computer Lab' => 'Laboratorium Komputer',
        'Lecture Hall' => 'Ruang Kuliah',
        default => 'Ruang Seminar',
    };
};
$statusLabel = static function (string $status): string {
    return match ($status) {
        'High' => 'Tinggi',
        'Moderate' => 'Sedang',
        'Available' => 'Tersedia',
        default => $status,
    };
};
$priorityLabel = static fn (string $priority): string => $priority === 'High' ? 'Tinggi' : 'Normal';
$courseLabel = static function (string $code, string $name): string {
    return [
        'CS-201' => 'Struktur Data',
        'IF-310' => 'Rekayasa Perangkat Lunak',
        'CS-402' => 'Komputasi Awan',
        'DS-205' => 'Analitik Data',
        'UX-110' => 'Pengalaman Pengguna',
        'CS-220' => 'Jaringan Komputer',
        'AI-501' => 'Kecerdasan Buatan Terapan',
        'IS-230' => 'Sistem Informasi',
        'CS-415' => 'Sistem Terdistribusi',
    ][$code] ?? $name;
};
$roomLabel = static function (string $name): string {
    return str_replace(['Lecture Hall', 'Meeting Room'], ['Aula Kuliah', 'Ruang Rapat'], $name);
};
$dayLabel = static fn (string $day): string => [
    'Mon' => 'Sen',
    'Tue' => 'Sel',
    'Wed' => 'Rab',
    'Thu' => 'Kam',
    'Fri' => 'Jum',
][$day] ?? $day;
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>ChronosAlloc — Penjadwalan Cerdas</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<div class="app-shell">
    <header class="topbar">
        <a class="brand" href="index.php"><span class="brand-mark">CA</span><span><strong>ChronosAlloc</strong><small>Penjadwalan &amp; Alokasi Ruang Cerdas</small></span></a>
        <div class="topbar-tools">
            <label class="search"><span>⌕</span><input id="globalSearch" type="search" placeholder="Cari ruang, mata kuliah, dosen..."></label>
            <nav class="view-tabs" aria-label="Tampilan dasbor"><button class="tab active" data-view="weekly">Mingguan</button><button class="tab" data-view="room">Tampilan Ruang</button><button class="tab" data-view="conflict">Log Konflik</button></nav>
        </div>
        <div class="topbar-actions"><span class="status-badge <?= $systemHealthy ? 'healthy' : 'warning' ?>"><i></i><?= $systemHealthy ? 'Sistem Optimal' : $activeConflicts . ' Konflik' ?></span><span class="date-range">17 Des – 23 Des 2026</span><button class="primary" id="autoAllocate">✦ Alokasi Otomatis</button><span class="avatar">RA</span></div>
    </header>

    <?php if ($dbError): ?><div class="demo-notice">Mode demo aktif — hubungkan database MySQL untuk menyimpan perubahan secara permanen.</div><?php endif; ?>

    <main class="dashboard" id="dashboard">
        <section class="column left-column">
            <div class="card overview-card">
                <div class="card-heading"><div><span class="eyebrow">Ringkasan</span><h2>Ikhtisar Sistem</h2></div><button class="icon-button" title="Muat ulang">↻</button></div>
                <div class="metric-grid"><div class="metric"><span>Total Ruang</span><strong><?= $totalRooms ?></strong><small>di seluruh kampus</small></div><div class="metric"><span>Jam Teralokasi</span><strong><?= $allocatedHours ?> jam</strong><small class="positive">↑ 12,4% minggu ini</small></div><div class="metric"><span>Rata-rata Okupansi</span><strong><?= $avgUtilization ?>%</strong><span class="sparkline"><b></b><b></b><b></b><b></b><b></b><b></b><b></b></span></div><div class="metric"><span>Konflik Aktif</span><strong class="<?= $activeConflicts ? 'danger-text' : 'good-text' ?>"><?= $activeConflicts ?></strong><small class="<?= $activeConflicts ? 'danger-text' : 'positive' ?>"><?= $activeConflicts ? 'Perlu ditinjau' : '✓ Semua aman' ?></small></div></div>
            </div>
            <div class="card capacity-card"><div class="card-heading"><div><span class="eyebrow">Kapasitas langsung</span><h2>Status Ruang &amp; Lab</h2></div><button class="text-button">Lihat semua <span>→</span></button></div><div class="room-list" id="roomList"><?php foreach ($rooms as $room): ?><article class="room-item searchable" data-search="<?= e($room['name'] . ' ' . $room['category'] . ' ' . $categoryLabel($room['category'])) ?>"><div class="room-icon <?= $categoryClass($room['category']) ?>">▦</div><div class="room-info"><strong><?= e($roomLabel($room['name'])) ?></strong><span><?= (int)$room['capacity'] ?> kursi · <?= e($categoryLabel($room['category'])) ?></span><div class="progress"><i class="<?= $room['utilization'] >= 85 ? 'high' : '' ?>" style="width: <?= (int)$room['utilization'] ?>%"></i></div></div><div class="room-stat"><strong><?= (int)$room['utilization'] ? (int)$room['utilization'] . '%' : '—' ?></strong><span class="room-status <?= strtolower($room['status']) ?>"><?= e($statusLabel($room['status'])) ?></span></div></article><?php endforeach; ?></div></div>
        </section>

        <section class="column middle-column">
            <div class="card conflict-card"><div class="card-heading"><div><span class="eyebrow">Mesin aturan</span><h2>Detektor Konflik Langsung</h2></div><span class="live-dot"><i></i> Aktif</span></div><div class="conflict-summary <?= $systemHealthy ? 'safe' : 'unsafe' ?>"><span class="check-icon"><?= $systemHealthy ? '✓' : '!' ?></span><div><strong><?= $activeConflicts ?> Konflik Ditemukan <span>•</span> <?= $systemHealthy ? 'Semua Aturan Terpenuhi' : 'Perlu Ditinjau' ?></strong><small>Terakhir diperiksa baru saja</small></div><button class="outline-button" id="runRules">Jalankan Mesin Aturan</button></div><div class="rules-checks"><div><span class="rule-check <?= $activeConflicts ? 'alert' : '' ?>">⌁</span><span>Jadwal Tumpang Tindih</span><strong><?= $activeConflicts ? $activeConflicts . ' terdeteksi' : 'Tidak ada' ?></strong></div><div><span class="rule-check">◈</span><span>Kesesuaian Kapasitas Ruang</span><strong>Valid</strong></div><div><span class="rule-check">♙</span><span>Dosen Mengajar Ganda</span><strong>0 bentrok</strong></div></div></div>
            <div class="card schedule-card" id="scheduleCard"><div class="card-heading"><div><span class="eyebrow">17 – 23 Desember 2026</span><h2>Jadwal Alokasi Mingguan</h2></div><div class="schedule-controls"><button class="icon-button">‹</button><button class="icon-button">›</button><button class="icon-button">⋮</button></div></div><div class="schedule-grid"><div class="time-axis"><span></span><span>08:00</span><span>10:00</span><span>12:00</span><span>14:00</span><span>16:00</span></div><div class="days-grid"><?php foreach (['Mon','Tue','Wed','Thu','Fri'] as $day): ?><div class="day-column"><div class="day-label"><?= $dayLabel($day) ?><small>Des <?= 17 + array_search($day, ['Mon','Tue','Wed','Thu','Fri']) ?></small></div><div class="day-slots"><span></span><span></span><span></span><span></span><span></span><?php foreach ($schedules as $schedule): if ($schedule['day_of_week'] !== $day) continue; $startHour = (int)substr($schedule['start_time'], 0, 2); $endHour = (int)substr($schedule['end_time'], 0, 2); $top = max(0, ($startHour - 8) * 25); $height = max(48, ($endHour - $startHour) * 25 - 5); ?><button class="schedule-block <?= $categoryClass($schedule['category']) ?> searchable" data-search="<?= e($schedule['course_code'] . ' ' . $schedule['course_name'] . ' ' . $schedule['room_name']) ?>" style="top: <?= $top ?>%; height: <?= $height ?>%;"><strong><?= e($schedule['course_code']) ?></strong><small><?= e($roomLabel($schedule['room_name'])) ?></small><em><?= e($schedule['start_time']) ?>–<?= e($schedule['end_time']) ?></em></button><?php endforeach; ?></div></div><?php endforeach; ?></div></div><div class="schedule-legend"><span><i class="sage"></i>Laboratorium Komputer</span><span><i class="navy"></i>Ruang Kuliah</span><span><i class="coral"></i>Ruang Seminar</span></div></div>
            <div class="card queue-card"><div class="card-heading"><div><span class="eyebrow">Perlu perhatian</span><h2>Antrean Alokasi <span class="count-badge"><?= count($requests) ?></span></h2></div><button class="text-button">Lihat antrean <span>→</span></button></div><div class="queue-list"><?php foreach ($requests as $request): ?><article class="queue-item searchable" data-search="<?= e($request['course_code'] . ' ' . $request['course_name']) ?>"><div class="queue-course"><strong><?= e($request['course_code']) ?></strong><span><?= e($courseLabel($request['course_code'], $request['course_name'])) ?></span></div><span class="students">◉ <?= (int)$request['student_count'] ?> mahasiswa</span><span class="priority <?= strtolower($request['priority']) ?>"><?= e($priorityLabel($request['priority'])) ?></span><button class="queue-action approve">Alokasikan</button><button class="queue-action swap">↔</button><button class="queue-action detail">•••</button></article><?php endforeach; ?></div></div>
        </section>

        <section class="column right-column">
            <div class="card utilization-card"><div class="card-heading"><div><span class="eyebrow">Minggu ini</span><h2>Okupansi Ruang</h2></div><button class="icon-button">⋮</button></div><div class="donut-wrap"><div class="donut"><div><strong><?= number_format((float)$avgUtilization, 1, ',', '') ?>%</strong><span>Okupansi</span></div></div><div class="utilization-legend"><span><i class="navy"></i>Laboratorium Komputer <b>42%</b></span><span><i class="sage"></i>Ruang Kuliah <b>36%</b></span><span><i class="coral"></i>Ruang Seminar <b>22%</b></span></div></div><div class="utilization-footer"><span>↑ 8,6% <small>dibanding minggu lalu</small></span><button class="text-button">Detail →</button></div></div>
            <div class="card constraints-card"><div class="card-heading"><div><span class="eyebrow">Logika penjadwalan</span><h2>Aturan Aktif</h2></div><button class="info-button">?</button></div><div class="constraint-list"><?php foreach ($rules as $rule): ?><label class="constraint"><span><strong><?= $rule['rule_key'] === 'room_cap_match' ? 'Kesesuaian Kapasitas Ruang' : ($rule['rule_key'] === 'travel_time_margin' ? 'Jeda Perjalanan Dosen' : 'Tanpa Praktikum Berturut-turut') ?></strong><small><?= $rule['rule_key'] === 'room_cap_match' ? 'Kapasitas ≥ jumlah mahasiswa' : ($rule['rule_key'] === 'travel_time_margin' ? '15–30 menit antar ruang' : 'Mencegah sesi lab berurutan') ?></small></span><input class="rule-toggle" type="checkbox" data-rule="<?= e($rule['rule_key']) ?>" <?= $rule['is_active'] ? 'checked' : '' ?>><i></i></label><?php endforeach; ?></div><button class="manage-button">Kelola aturan <span>→</span></button></div>
<div class="card next-card"><div class="card-heading"><div><span class="eyebrow">Akan datang</span><h2>Sesi Berikutnya</h2></div><span class="time-left">15 menit lagi</span></div><div class="next-session"><div class="session-icon sage">◫</div><div><strong>CS-402</strong><span>Komputasi Awan</span><small>Lab 201 · 32 kursi</small></div><button class="icon-button">→</button></div></div>
             <div class="tip-card"><span class="tip-icon">✦</span><div><strong>Saran optimasi</strong><p>Pindahkan 1 sesi ke <b>Ruang Rapat 3</b> untuk mengurangi okupansi puncak.</p></div><button class="close-tip">×</button></div>
        </section>
    </main>
</div>
<div class="toast" id="toast" role="status"></div>
<script src="assets/app.js"></script>
</body>
</html>
