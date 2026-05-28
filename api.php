<?php
// api.php - Main API handler
require_once __DIR__ . '/db.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

$action = $_GET['action'] ?? $_POST['action'] ?? '';
$input = json_decode(file_get_contents('php://input'), true) ?? [];

function respond($data, $code = 200) {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

switch ($action) {

    // ── Register or login player ──────────────────────────────────
    case 'register':
        $name = trim($input['name'] ?? '');
        if (empty($name) || mb_strlen($name) > 20) {
            respond(['ok' => false, 'msg' => 'ชื่อต้องมี 1-20 ตัวอักษร']);
        }
        $players = getPlayers();
        // Check duplicate
        $existing = null;
        foreach ($players as $p) {
            if ($p['name'] === $name) { $existing = $p; break; }
        }
        if (!$existing) {
            $pid = uniqid('p_', true);
            $player = ['id' => $pid, 'name' => $name, 'online' => true, 'last_seen' => time()];
            $players[] = $player;
            savePlayers($players);
            respond(['ok' => true, 'player' => $player]);
        } else {
            // Update online status
            foreach ($players as &$p) {
                if ($p['name'] === $name) {
                    $p['online'] = true;
                    $p['last_seen'] = time();
                    $existing = $p;
                    break;
                }
            }
            savePlayers($players);
            respond(['ok' => true, 'player' => $existing]);
        }

    // ── Heartbeat (keep player online) ───────────────────────────
    case 'heartbeat':
        $pid = $input['player_id'] ?? '';
        if (!$pid) respond(['ok' => false]);
        $players = getPlayers();
        foreach ($players as &$p) {
            if ($p['id'] === $pid) {
                $p['online'] = true;
                $p['last_seen'] = time();
                break;
            }
        }
        savePlayers($players);
        respond(['ok' => true]);

    // ── Search players ────────────────────────────────────────────
    case 'search':
        $query = trim($input['query'] ?? $_GET['query'] ?? '');
        $myId  = $input['player_id'] ?? $_GET['player_id'] ?? '';
        $players = getPlayers();
        // Mark offline if last_seen > 30s
        $now = time();
        $results = [];
        foreach ($players as $p) {
            if ($p['id'] === $myId) continue;
            if (mb_stripos($p['name'], $query) !== false) {
                $online = ($now - ($p['last_seen'] ?? 0)) < 30;
                $results[] = ['id' => $p['id'], 'name' => $p['name'], 'online' => $online];
            }
        }
        respond(['ok' => true, 'players' => $results]);

    // ── Create room (invite) ──────────────────────────────────────
    case 'create_room':
        cleanOldRooms();
        $hostId   = $input['host_id']   ?? '';
        $hostName = $input['host_name'] ?? '';
        $guestId  = $input['guest_id']  ?? '';
        $guestName= $input['guest_name']?? '';
        $topic    = $input['topic']     ?? 'mixed';
        $level    = $input['level']     ?? 'easy';

        if (!$hostId || !$guestId) respond(['ok' => false, 'msg' => 'ข้อมูลไม่ครบ']);

        $roomId = strtoupper(substr(md5(uniqid()), 0, 6));
        $questions = generateQuestions($topic, $level, 5);

        $room = [
            'id'         => $roomId,
            'host_id'    => $hostId,
            'host_name'  => $hostName,
            'guest_id'   => $guestId,
            'guest_name' => $guestName,
            'topic'      => $topic,
            'level'      => $level,
            'status'     => 'waiting',   // waiting → selecting → countdown → playing → finished
            'questions'  => $questions,
            'round'      => 0,
            'scores'     => [$hostId => 0, $guestId => 0],
            'cards_used' => [],
            'host_card'  => null,
            'guest_card' => null,
            'host_ready' => false,
            'guest_ready'=> false,
            'round_winner'=> null,
            'created'    => time(),
            'updated'    => time(),
        ];

        $rooms = getRooms();
        $rooms[] = $room;
        saveRooms($rooms);

        respond(['ok' => true, 'room' => $room]);

    // ── Check incoming invite ─────────────────────────────────────
    case 'check_invite':
        $playerId = $input['player_id'] ?? $_GET['player_id'] ?? '';
        $rooms = getRooms();
        $now = time();
        foreach ($rooms as $r) {
            if ($r['guest_id'] === $playerId && $r['status'] === 'waiting' && ($now - $r['created']) < 60) {
                respond(['ok' => true, 'room' => $r]);
            }
        }
        respond(['ok' => true, 'room' => null]);

    // ── Accept/reject invite ──────────────────────────────────────
    case 'respond_invite':
        $roomId  = $input['room_id'] ?? '';
        $accept  = $input['accept']  ?? false;
        $rooms   = getRooms();
        foreach ($rooms as &$r) {
            if ($r['id'] === $roomId) {
                if ($accept) {
                    $r['status']  = 'topic_select';
                    $r['updated'] = time();
                } else {
                    $r['status']  = 'rejected';
                    $r['updated'] = time();
                }
                saveRooms($rooms);
                respond(['ok' => true, 'room' => $r]);
            }
        }
        respond(['ok' => false, 'msg' => 'ไม่พบห้อง']);

    // ── Set topic & level ─────────────────────────────────────────
    case 'set_topic':
        $roomId = $input['room_id'] ?? '';
        $topic  = $input['topic']   ?? 'mixed';
        $level  = $input['level']   ?? 'easy';
        $rooms  = getRooms();
        foreach ($rooms as &$r) {
            if ($r['id'] === $roomId) {
                $r['topic']     = $topic;
                $r['level']     = $level;
                $r['questions'] = generateQuestions($topic, $level, 5);
                $r['status']    = 'card_select';
                $r['updated']   = time();
                saveRooms($rooms);
                respond(['ok' => true, 'room' => $r]);
            }
        }
        respond(['ok' => false, 'msg' => 'ไม่พบห้อง']);

    // ── Get room state ────────────────────────────────────────────
    case 'get_room':
        $roomId = $input['room_id'] ?? $_GET['room_id'] ?? '';
        $rooms  = getRooms();
        foreach ($rooms as $r) {
            if ($r['id'] === $roomId) {
                respond(['ok' => true, 'room' => $r]);
            }
        }
        respond(['ok' => false, 'msg' => 'ไม่พบห้อง']);

    // ── Select card ───────────────────────────────────────────────
    case 'select_card':
        $roomId   = $input['room_id']   ?? '';
        $playerId = $input['player_id'] ?? '';
        $cardIdx  = (int)($input['card_index'] ?? -1);
        $rooms    = getRooms();
        foreach ($rooms as &$r) {
            if ($r['id'] !== $roomId) continue;
            // Validate card not used
            if (in_array($cardIdx, $r['cards_used'])) {
                respond(['ok' => false, 'msg' => 'การ์ดนี้ถูกใช้แล้ว']);
            }
            if ($r['host_id'] === $playerId) {
                $r['host_card']  = $cardIdx;
                $r['host_ready'] = true;
            } else {
                $r['guest_card']  = $cardIdx;
                $r['guest_ready'] = true;
            }
            // Both selected → countdown
            if ($r['host_ready'] && $r['guest_ready']) {
                $r['status']     = 'countdown';
                $r['countdown_start'] = time();
            } else {
                $r['status'] = 'waiting_opponent';
            }
            $r['updated'] = time();
            saveRooms($rooms);
            respond(['ok' => true, 'room' => $r]);
        }
        respond(['ok' => false, 'msg' => 'ไม่พบห้อง']);

    // ── Start round (after countdown) ────────────────────────────
    case 'start_round':
        $roomId = $input['room_id'] ?? '';
        $rooms  = getRooms();
        foreach ($rooms as &$r) {
            if ($r['id'] !== $roomId) continue;
            $r['status']       = 'playing';
            $r['round_winner'] = null;
            $r['round_start']  = time();
            $r['updated']      = time();
            saveRooms($rooms);
            respond(['ok' => true, 'room' => $r]);
        }
        respond(['ok' => false]);

    // ── Submit answer ─────────────────────────────────────────────
    case 'submit_answer':
        $roomId   = $input['room_id']   ?? '';
        $playerId = $input['player_id'] ?? '';
        $answer   = trim($input['answer'] ?? '');
        $rooms    = getRooms();
        foreach ($rooms as &$r) {
            if ($r['id'] !== $roomId) continue;
            if ($r['status'] !== 'playing') respond(['ok' => false, 'msg' => 'ยังไม่ได้เริ่มรอบ']);
            if ($r['round_winner']) respond(['ok' => false, 'msg' => 'มีผู้ชนะรอบนี้แล้ว']);

            // Get card used by this player
            $cardIdx = ($r['host_id'] === $playerId) ? $r['host_card'] : $r['guest_card'];
            $q = $r['questions'][$cardIdx] ?? null;
            if (!$q) respond(['ok' => false, 'msg' => 'ไม่พบโจทย์']);

            $correct = (string)$q['answer'] === (string)$answer;
            if ($correct) {
                $r['round_winner'] = $playerId;
                $r['scores'][$playerId] = ($r['scores'][$playerId] ?? 0) + 1;
                $r['round']++;
                if ($r['host_card'] !== null && !in_array($r['host_card'], $r['cards_used'])) {
                    $r['cards_used'][] = $r['host_card'];
                }
                if ($r['guest_card'] !== null && !in_array($r['guest_card'], $r['cards_used'])) {
                    $r['cards_used'][] = $r['guest_card'];
                }
                $r['cards_used'] = array_values(array_unique($r['cards_used']));

                // Check if game over (5 rounds or all cards used)
                if ($r['round'] >= 5 || count($r['cards_used']) >= 5) {
                    $r['status'] = 'finished';
                    // Determine overall winner
                    $hScore = $r['scores'][$r['host_id']] ?? 0;
                    $gScore = $r['scores'][$r['guest_id']] ?? 0;
                    if ($hScore > $gScore) {
                        $r['game_winner'] = $r['host_id'];
                        $r['game_winner_name'] = $r['host_name'];
                        updateLeaderboard($r['host_name']);
                    } elseif ($gScore > $hScore) {
                        $r['game_winner'] = $r['guest_id'];
                        $r['game_winner_name'] = $r['guest_name'];
                        updateLeaderboard($r['guest_name']);
                    } else {
                        $r['game_winner'] = 'draw';
                        $r['game_winner_name'] = 'เสมอ';
                    }
                } else {
                    // Next round: reset card selections
                    $r['status']      = 'round_end';
                    $r['host_card']   = null;
                    $r['guest_card']  = null;
                    $r['host_ready']  = false;
                    $r['guest_ready'] = false;
                }
                $r['updated'] = time();
                saveRooms($rooms);
                respond(['ok' => true, 'correct' => true, 'room' => $r]);
            } else {
                $r['updated'] = time();
                saveRooms($rooms);
                respond(['ok' => true, 'correct' => false, 'room' => $r]);
            }
        }
        respond(['ok' => false, 'msg' => 'ไม่พบห้อง']);

    // ── Next round (go back to card select) ──────────────────────
    case 'next_round':
        $roomId = $input['room_id'] ?? '';
        $rooms  = getRooms();
        foreach ($rooms as &$r) {
            if ($r['id'] !== $roomId) continue;
            $r['status']   = 'card_select';
            $r['updated']  = time();
            $r['round_winner'] = null;
            saveRooms($rooms);
            respond(['ok' => true, 'room' => $r]);
        }
        respond(['ok' => false]);

    // ── Leaderboard ───────────────────────────────────────────────
    case 'leaderboard':
        $lb = getLeaderboard();
        respond(['ok' => true, 'leaderboard' => $lb]);

    default:
        respond(['ok' => false, 'msg' => 'Unknown action'], 400);
}