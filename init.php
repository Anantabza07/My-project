<?php
// init.php - Run once to create data directory and files
$dataDir = __DIR__ . '/data/';
if (!is_dir($dataDir)) {
    mkdir($dataDir, 0777, true);
    echo "✅ สร้าง data/ directory แล้ว\n";
} else {
    echo "✅ data/ directory มีอยู่แล้ว\n";
}

$files = [
    'players.json'     => '[]',
    'rooms.json'       => '[]',
    'leaderboard.json' => '[]',
    'scores.json'      => '[]',
];

foreach ($files as $name => $default) {
    $path = $dataDir . $name;
    if (!file_exists($path)) {
        file_put_contents($path, $default);
        echo "✅ สร้าง $name แล้ว\n";
    } else {
        echo "✅ $name มีอยู่แล้ว\n";
    }
}

// Test write
$test = $dataDir . 'test_write.txt';
if (file_put_contents($test, 'ok') !== false) {
    unlink($test);
    echo "✅ ทดสอบเขียนไฟล์: สำเร็จ\n";
} else {
    echo "❌ ไม่สามารถเขียนไฟล์ได้ — ตรวจสอบสิทธิ์ permission ของโฟลเดอร์\n";
}
echo "\n✅ ระบบพร้อมใช้งาน! เปิด index.html ได้เลย\n";  