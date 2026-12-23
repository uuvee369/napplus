<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once dirname(__DIR__, 2) . '/includes/auth_guard_api.php';
$local_conn = \NapLab\Database::localOrNull();
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';
require_once dirname(__DIR__, 2) . '/includes/csrf.php';
require_once dirname(__DIR__, 2) . '/includes/usage_log.php';

if (!isset($local_conn) || !($local_conn instanceof PDO)) {
    echo json_encode(['success' => false, 'error' => 'ไม่สามารถเชื่อมต่อฐานข้อมูล Local DB ได้']);
    exit;
}

// เฉพาะ Admin
if (!user_is_admin($local_conn, $_SESSION['user_id'] ?? '')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Forbidden: คุณไม่มีสิทธิ์เข้าถึงประวัติการใช้งาน (เฉพาะ Admin เท่านั้น)']);
    exit;
}

$action = trim((string)($_GET['action'] ?? $_POST['action'] ?? 'get_list'));

// เปิดรายละเอียดเฉพาะเมื่อผู้ดูแลเลือกดูหนึ่งรายการ
if ($action === 'detail') {
    $stmt = $local_conn->prepare("SELECT ref_key, message FROM usage_action_log
        WHERE id = ? AND action IN ('SEND_HIV', 'SEND_BC')");
    $stmt->execute([(int)($_GET['id'] ?? 0)]);
    $detail = $stmt->fetch(PDO::FETCH_ASSOC);
    echo json_encode(['detail' => $detail ? $detail['ref_key'] . ' ' . $detail['message'] : 'ไม่พบรายละเอียด'], JSON_UNESCAPED_UNICODE);
    exit;
}

// get_list: อ่านอย่างเดียว
if ($action === 'get_list') {
    try {
        $filterType = trim((string)($_GET['type'] ?? ''));
        $search     = trim((string)($_GET['search'] ?? ''));
        $dateFrom   = trim((string)($_GET['date_from'] ?? $_GET['start_date'] ?? ''));
        $dateTo     = trim((string)($_GET['date_to'] ?? $_GET['end_date'] ?? ''));
        $limit      = (int)($_GET['limit'] ?? 2000);
        if ($limit <= 0 || $limit > 5000) $limit = 2000;

        $where = ["1=1"];
        $params = [];

        if ($filterType !== '' && $filterType !== 'all') {
            if ($filterType === 'LOGIN_FAIL_ALL') {
                $where[] = "`activity_type` IN ('LOGIN_FAIL', 'LOGIN_BLOCKED')";
            } elseif ($filterType === 'API_ACTION') {
                $where[] = "`activity_type` IN ('API_ACTION', 'CLEAR_LOGS')";
            } else {
                $where[] = "`activity_type` = :filter_type";
                $params[':filter_type'] = $filterType;
            }
        }

        if ($dateFrom !== '') {
            $where[] = "`created_at` >= :date_from";
            $params[':date_from'] = $dateFrom . ' 00:00:00';
        }

        if ($dateTo !== '') {
            $where[] = "`created_at` <= :date_to";
            $params[':date_to'] = $dateTo . ' 23:59:59';
        }

        if ($search !== '') {
            $where[] = "(`user_id` LIKE :search OR `user_name` LIKE :search OR `page_name` LIKE :search OR `page_title` LIKE :search OR `ip_address` LIKE :search OR `action_detail` LIKE :search OR `browser_name` LIKE :search)";
            $params[':search'] = '%' . $search . '%';
        }

        $whereSql = implode(' AND ', $where);
        $sql = "SELECT id, user_id, user_name, activity_type, page_name, page_title, request_uri, action_detail, ip_address, user_agent, device_type, browser_name, status, created_at 
                FROM `system_usage_log` 
                WHERE {$whereSql} 
                ORDER BY `id` DESC 
                LIMIT {$limit}";

        $stmt = $local_conn->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $userMetaMap = [];
        try {
            $hasSa = (bool)$local_conn->query("SHOW TABLES LIKE 'settings_access'")->fetch();
            if ($hasSa) {
                $saRows = $local_conn->query("SELECT `user_id`, `display_name`, `position_name` FROM `settings_access`")->fetchAll(PDO::FETCH_ASSOC);
                foreach ($saRows as $sar) {
                    $uk = (string)$sar['user_id'] |> trim(...) |> strtolower(...);
                    $userMetaMap[$uk] = [
                        'name'     => trim((string)$sar['display_name']),
                        'position' => trim((string)$sar['position_name'])
                    ];
                }
            }
        } catch (Throwable $eSa) {}

        // ชื่อผู้ใช้จาก HIS ถ้าเชื่อมไม่ได้ ก็แสดงแค่ user_id
        try {
            $hisStmt = \NapLab\Database::his()->query("
                SELECT o.officer_login_name,
                       COALESCE(NULLIF(TRIM(o.officer_name), ''), o.officer_login_name) AS display_name,
                       COALESCE(NULLIF(TRIM(p.name), ''), NULLIF(TRIM(d.provider_id_position), '')) AS position_name
                FROM officer o
                LEFT JOIN doctor d ON d.code = o.officer_doctor_code
                LEFT JOIN doctor_position p ON p.id = d.position_id
            ");
            if ($hisStmt) {
                while ($hr = $hisStmt->fetch(PDO::FETCH_ASSOC)) {
                    $uk = (string)$hr['officer_login_name'] |> trim(...) |> strtolower(...);
                    if (!isset($userMetaMap[$uk])) {
                        $userMetaMap[$uk] = [
                            'name'     => trim((string)$hr['display_name']),
                            'position' => trim((string)($hr['position_name'] ?? ''))
                        ];
                    } else {
                        if (empty($userMetaMap[$uk]['name']) || $userMetaMap[$uk]['name'] === $hr['officer_login_name']) {
                            $userMetaMap[$uk]['name'] = trim((string)$hr['display_name']);
                        }
                        if (empty($userMetaMap[$uk]['position']) && !empty($hr['position_name'])) {
                            $userMetaMap[$uk]['position'] = trim((string)$hr['position_name']);
                        }
                    }
                }
            }
        } catch (Throwable $eHis) {
            error_log('usage_history: HIS officer lookup failed: ' . $eHis->getMessage());
        }

        foreach ($rows as &$r) {
            if ($r['activity_type'] === 'API_ACTION' && preg_match('/^SEND_(?:HIV|BC) #([0-9]+) /', (string)$r['action_detail'], $ref)) {
                $r['audit_id'] = $ref[1];
            }
            $uk = (string)$r['user_id'] |> trim(...) |> strtolower(...);
            $pos = '';
            if (isset($userMetaMap[$uk])) {
                if (!empty($userMetaMap[$uk]['name']) && ($r['user_name'] === $r['user_id'] || empty($r['user_name']))) {
                    $r['user_name'] = $userMetaMap[$uk]['name'];
                }
                $pos = $userMetaMap[$uk]['position'];
            }
            if (empty($pos)) {
                $pos = match (true) {
                    $uk === 'admin' || $uk === 'administrator' => 'ผู้ดูแลระบบ',
                    $uk === 'guest' || empty($uk)              => 'ผู้เยี่ยมชม',
                    default                                    => 'เจ้าหน้าที่',
                };
            }
            $r['position_name'] = $pos;
        }
        unset($r);

        $stmt = $local_conn->prepare("SELECT COUNT(*) FROM `system_usage_log` WHERE {$whereSql}");
        $stmt->execute($params);
        $sumTotal = (int)$stmt->fetchColumn();

        $stmt = $local_conn->prepare("SELECT COUNT(*) FROM `system_usage_log` WHERE {$whereSql} AND `activity_type` = 'LOGIN_SUCCESS'");
        $stmt->execute($params);
        $sumLogOk = (int)$stmt->fetchColumn();

        $stmt = $local_conn->prepare("SELECT COUNT(*) FROM `system_usage_log` WHERE {$whereSql} AND `activity_type` IN ('LOGIN_FAIL', 'LOGIN_BLOCKED')");
        $stmt->execute($params);
        $sumLogFail = (int)$stmt->fetchColumn();

        $stmt = $local_conn->prepare("SELECT COUNT(*) FROM `system_usage_log` WHERE {$whereSql} AND `activity_type` IN ('API_ACTION', 'CLEAR_LOGS')");
        $stmt->execute($params);
        $sumApi = (int)$stmt->fetchColumn();

        $summary = [
            'total'         => $sumTotal,
            'login_success' => $sumLogOk,
            'login_fail'    => $sumLogFail,
            'api_actions'   => $sumApi,
        ];

        echo json_encode([
            'success' => true,
            'data'    => $rows,
            'summary' => $summary,
            'count'   => count($rows)
        ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'error' => app_error_message('อ่านประวัติการใช้งานไม่สำเร็จ แจ้งผู้ดูแลระบบ', $e)], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

echo json_encode(['success' => false, 'error' => 'Action ไม่ถูกต้อง']);
