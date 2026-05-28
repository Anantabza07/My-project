<?php
// db.php - JSON-based storage (no MySQL needed)

define('DATA_DIR', __DIR__ . '/data/');
define('PLAYERS_FILE', DATA_DIR . 'players.json');
define('ROOMS_FILE', DATA_DIR . 'rooms.json');
define('SCORES_FILE', DATA_DIR . 'scores.json');
define('LEADERBOARD_FILE', DATA_DIR . 'leaderboard.json');

// Create data directory if not exists
if (!is_dir(DATA_DIR)) {
    mkdir(DATA_DIR, 0777, true);
}

function readJSON($file) {
    if (!file_exists($file)) {
        return [];
    }
    $content = file_get_contents($file);
    if (empty($content)) return [];
    return json_decode($content, true) ?? [];
}

function writeJSON($file, $data) {
    $dir = dirname($file);
    if (!is_dir($dir)) mkdir($dir, 0777, true);
    return file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
}

function getPlayers() {
    return readJSON(PLAYERS_FILE);
}

function savePlayers($players) {
    return writeJSON(PLAYERS_FILE, $players);
}

function getRooms() {
    return readJSON(ROOMS_FILE);
}

function saveRooms($rooms) {
    return writeJSON(ROOMS_FILE, $rooms);
}

function getLeaderboard() {
    return readJSON(LEADERBOARD_FILE);
}

function saveLeaderboard($lb) {
    return writeJSON(LEADERBOARD_FILE, $lb);
}

function updateLeaderboard($playerName) {
    $lb = getLeaderboard();
    $found = false;
    foreach ($lb as &$entry) {
        if ($entry['name'] === $playerName) {
            $entry['wins']++;
            $entry['updated'] = time();
            $found = true;
            break;
        }
    }
    if (!$found) {
        $lb[] = ['name' => $playerName, 'wins' => 1, 'updated' => time()];
    }
    // Sort by wins desc
    usort($lb, fn($a, $b) => $b['wins'] - $a['wins']);
    // Keep top 5
    $lb = array_slice($lb, 0, 5);
    saveLeaderboard($lb);
    return $lb;
}

function cleanOldRooms() {
    $rooms = getRooms();
    $now = time();
    $rooms = array_filter($rooms, function($r) use ($now) {
        return ($now - ($r['created'] ?? 0)) < 3600; // 1 hour
    });
    saveRooms(array_values($rooms));
}

function generateQuestions($topic, $level, $count = 5) {
    $questions = [];
    for ($i = 0; $i < $count; $i++) {
        $questions[] = generateQuestion($topic, $level);
    }
    return $questions;
}

function generateQuestion($topic, $level) {
    // Ranges by level
    $ranges = [
        'easy'    => [1, 10],
        'medium'  => [10, 50],
        'hard'    => [50, 200],
        'extreme' => [100, 999],
    ];
    $r = $ranges[$level] ?? $ranges['easy'];
    $min = $r[0]; $max = $r[1];

    switch ($topic) {
        case 'addition':
            $a = rand($min, $max); $b = rand($min, $max);
            return ['question' => "$a + $b = ?", 'answer' => $a + $b];
        case 'subtraction':
            $a = rand($min, $max); $b = rand($min, $max);
            if ($a < $b) [$a, $b] = [$b, $a];
            return ['question' => "$a - $b = ?", 'answer' => $a - $b];
        case 'multiplication':
            $maxM = ($level === 'easy') ? 10 : (($level === 'medium') ? 20 : (($level === 'hard') ? 50 : 99));
            $a = rand(2, $maxM); $b = rand(2, $maxM);
            return ['question' => "$a × $b = ?", 'answer' => $a * $b];
        case 'division':
            $maxD = ($level === 'easy') ? 10 : (($level === 'medium') ? 20 : 50);
            $b = rand(2, $maxD); $answer = rand(2, $maxD);
            $a = $b * $answer;
            return ['question' => "$a ÷ $b = ?", 'answer' => $answer];
        case 'mixed':
        default:
            $ops = ['+', '-', '×', '÷'];
            $op = $ops[array_rand($ops)];
            if ($op === '+') {
                $a = rand($min, $max); $b = rand($min, $max);
                return ['question' => "$a + $b = ?", 'answer' => $a + $b];
            } elseif ($op === '-') {
                $a = rand($min, $max); $b = rand($min, $max);
                if ($a < $b) [$a, $b] = [$b, $a];
                return ['question' => "$a - $b = ?", 'answer' => $a - $b];
            } elseif ($op === '×') {
                $maxM = ($level === 'easy') ? 10 : 20;
                $a = rand(2, $maxM); $b = rand(2, $maxM);
                return ['question' => "$a × $b = ?", 'answer' => $a * $b];
            } else {
                $b = rand(2, 12); $answer = rand(2, 12);
                $a = $b * $answer;
                return ['question' => "$a ÷ $b = ?", 'answer' => $answer];
            }
    }
}