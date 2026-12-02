<?php
declare(strict_types=1);

ini_set('display_errors', '0');
error_reporting(E_ALL);
set_time_limit(300);
ini_set('memory_limit', '512M');
header('Content-Type: application/json; charset=utf-8');

require_once dirname(__DIR__, 2) . '/includes/auth_guard_api.php';

require_once dirname(__DIR__, 2) . '/includes/config.php';
require_once dirname(__DIR__, 2) . '/includes/preflight.php';
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

#[\NoDiscard]
function clean_utf8_value($val) {
    if ($val === null) return null;
    if (is_string($val)) {
        if (!mb_check_encoding($val, 'UTF-8')) {
            $converted = @iconv('TIS-620', 'UTF-8//IGNORE', $val);
            if ($converted !== false && mb_check_encoding($converted, 'UTF-8')) {
                $val = $converted;
            } else {
                $val = @iconv('UTF-8', 'UTF-8//IGNORE', $val);
            }
        }
        return trim($val);
    }
    return $val;
}

$start_date   = trim((string)($_POST['start_date'] ?? $_GET['start_date'] ?? ''));
$end_date     = trim((string)($_POST['end_date'] ?? $_GET['end_date'] ?? ''));
$lab_type     = trim((string)($_POST['lab_type'] ?? $_GET['lab_type'] ?? 'hiv'));
$custom_codes = trim((string)($_POST['custom_codes'] ?? $_GET['custom_codes'] ?? ''));

if (empty($start_date) || empty($end_date)) {
    echo json_encode([
        'success' => false,
        'error' => 'กรุณาระบุช่วงวันที่เริ่มต้นและสิ้นสุด (start_date, end_date)'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$lab_codes = [];
if (!empty($custom_codes)) {
    $lab_codes = preg_split('/[,\s]+/', $custom_codes, -1, PREG_SPLIT_NO_EMPTY) ?: [];
} else {
    $lab_codes = match (strtolower($lab_type)) {
        'pcr', 'cd4', 'vl', 'bc' => config_lab_codes(strtolower($lab_type)),
        'all' => array_merge(...array_map(config_lab_codes(...), ['hiv', 'pcr', 'cd4', 'vl', 'bc'])),
        default => config_lab_codes('hiv'), // 'hiv' และค่าอื่น
    };
}

$clean_codes = [];
foreach ($lab_codes as $c) {
    $c = trim((string)$c);
    if (is_numeric($c)) {
        $clean_codes[] = (int)$c;
    }
}
$clean_codes = $clean_codes |> array_unique(...) |> array_values(...);

if (empty($clean_codes)) {
    echo json_encode([
        'success' => false,
        'error' => 'ไม่พบรหัส Lab ที่ถูกต้องสำหรับการค้นหา'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $pdo = \NapLab\Database::his();
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    echo json_encode([
        'success' => false,
        'error' => his_error_message($e)
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$in_placeholders = implode(',', array_fill(0, count($clean_codes), '?'));

$sql = "SELECT
  h.hn AS hn,
  pt.cid AS cid,
  CAST(CONCAT(COALESCE(pt.pname,''), COALESCE(pt.fname,''), ' ', COALESCE(pt.lname,'')) AS VARCHAR(250)) AS ptname,
  CASE WHEN h.department = 'OPD' THEN v.age_y ELSE a.age_y END AS age,
  pt.sex AS sex,
  h.department AS type_opd_ipd,
  lp.lab_perform_status_name AS report_status,
  h.order_date AS order_date,
  h.order_time AS order_time,
  h.lab_order_number AS lab_order_number,

  -- รวมชื่อรายการแล็บ (ไม่ซ้ำ) เป็นข้อความเดียว คั่นด้วยเครื่องหมาย /  (เดิมใช้ GROUP_CONCAT ของ MySQL)
  STRING_AGG(DISTINCT li.lab_items_name, ' / ') AS lab_name,

  -- ผลที่เป็นตัวเลขล้วนคือค่า COI ที่เหลือเป็นข้อความ (Negative/Positive) ไม่ผูกกับรหัสแล็บของ รพ. ใด
  MAX(CASE WHEN NOT TRIM(lo.lab_order_result) ~ '^[0-9]*[.]{0,1}[0-9]+$' THEN lo.lab_order_result END) AS lab_result_text,

  MAX(CASE WHEN TRIM(lo.lab_order_result) ~ '^[0-9]*[.]{0,1}[0-9]+$' THEN lo.lab_order_result END) AS lab_result_numeric

FROM
  lab_head h
  LEFT OUTER JOIN patient pt ON pt.hn = h.hn
  LEFT OUTER JOIN vn_stat v ON v.vn = h.vn
  LEFT OUTER JOIN an_stat a ON a.an = h.vn
  LEFT OUTER JOIN lab_perform_status lp ON lp.lab_perform_status_id = h.lab_perform_status_id
  INNER JOIN lab_order lo ON lo.lab_order_number = h.lab_order_number
  LEFT OUTER JOIN lab_items li ON li.lab_items_code = lo.lab_items_code

WHERE
  h.order_date BETWEEN ? AND ?
  AND lo.lab_items_code IN ($in_placeholders)

GROUP BY
  h.lab_order_number,
  h.hn,
  pt.cid,
  pt.pname,
  pt.fname,
  pt.lname,
  v.age_y,
  a.age_y,
  pt.sex,
  h.department,
  lp.lab_perform_status_name,
  h.order_date,
  h.order_time

ORDER BY
  h.order_date DESC,
  h.order_time DESC";

try {
    $stmt = $pdo->prepare($sql);
    $params = array_merge([$start_date, $end_date], $clean_codes);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    // ส่งแล้ว = มีในประวัติการส่งของ NapLab หรือใน NAPPLUS
    $sent_from_local = [];
    $local_conn = null;
    try {
        $local_conn = \NapLab\Database::localOrNull();
    } catch (Throwable $e) {}

    if (isset($local_conn) && $local_conn instanceof PDO) {
        try {
            $st = $local_conn->prepare("
                SELECT ref_key 
                FROM usage_action_log 
                WHERE status = 'OK'
            ");
            $st->execute();
            while ($lrow = $st->fetch(PDO::FETCH_ASSOC)) {
                $rk = trim((string)($lrow['ref_key'] ?? ''));
                if ($rk !== '') {
                    $sent_from_local[$rk] = true;
                }
            }
        } catch (Throwable $e) {}
    }

    $sent_nap_cid_map = [];
    $hcode     = config_hcode();
    $hcode_lab = config_hcode_lab();

    if (napplus_configured() && $hcode !== '') {
        $start_date_buddhist = \NapLab\NapDate::toNap($start_date);
        $end_date_buddhist   = \NapLab\NapDate::toNap($end_date);

        $nap_types_to_check = match (strtolower($lab_type)) {
            'hiv'   => ['101'],
            'cd4'   => ['201'],
            'vl'    => ['202'],
            'bc'    => ['204'],
            default => ['101', '201', '202', '204'],
        };

        foreach ($nap_types_to_check as $ntype) {
            // ใบที่ตรวจแล้ว (get_lab_request)
            try {
                $resp_json = \NapLab\NapApi::fromConfig(timeout: 6)->getLabRequest([
                        "HCODE_REQUEST"     => $hcode,
                        "HCODE_LAB"         => $hcode_lab ?: $hcode,
                        "LAB_TYPE"          => $ntype,
                        "PATIENT_ID"        => "",
                        "LAB_REQUEST_ID"    => "",
                        "REQUEST_DATE_FROM" => $start_date_buddhist,
                        "REQUEST_DATE_TO"   => $end_date_buddhist,
                        "LAB_STATUS"        => ""
                    ]);
            } catch (\NapLab\NapApiError) {
                $resp_json = []; // สถิติ: NAP ไม่ตอบ ก็แสดงเฉพาะข้อมูลจาก HIS
            }
            if ($resp_json !== []) {
                if (!empty($resp_json['LAB_REQUEST']) && is_array($resp_json['LAB_REQUEST'])) {
                    foreach ($resp_json['LAB_REQUEST'] as $req) {
                        $pid = trim((string)($req['PATIENT_ID'] ?? ''));
                        $status = trim((string)($req['LAB_STATUS'] ?? ''));
                        $reqId = trim((string)($req['LAB_REQUEST_ID'] ?? ''));
                        if ($status === 'ตรวจ' || $status === '1' || str_contains($status, 'ตรวจแล้ว')) {
                            if ($pid !== '') $sent_nap_cid_map[$pid] = true;
                            if ($reqId !== '') $sent_nap_cid_map[$reqId] = true;
                        }
                    }
                }
            }

            // ผลที่ลงแล้ว (get_lab_result)
            try {
                $resp_json2 = \NapLab\NapApi::fromConfig(timeout: 6)->getLabResult([
                        "HCODE_LAB"        => $hcode,
                        "LAB_TYPE"         => $ntype,
                        "LAB_REQUEST_ID"   => "",
                        "RESULT_DATE_FROM" => $start_date_buddhist,
                        "RESULT_DATE_TO"   => $end_date_buddhist,
                        "LAB_STATUS"       => "1"
                    ]);
            } catch (\NapLab\NapApiError) {
                $resp_json2 = [];
            }
            if ($resp_json2 !== []) {
                if (!empty($resp_json2['LAB_RESULT']) && is_array($resp_json2['LAB_RESULT'])) {
                    foreach ($resp_json2['LAB_RESULT'] as $resItem) {
                        $pid = trim((string)($resItem['PATIENT_ID'] ?? ''));
                        $reqId = trim((string)($resItem['LAB_REQUEST_ID'] ?? ''));
                        if ($pid !== '') $sent_nap_cid_map[$pid] = true;
                        if ($reqId !== '') $sent_nap_cid_map[$reqId] = true;
                    }
                }
            }
        }
    }

    $cleaned_rows = [];
    foreach ($rows as $idx => $row) {
        $cleaned = array_map(clean_utf8_value(...), $row);
        $cid = (string)($cleaned['cid'] ?? '');
        $order_num = (string)($cleaned['lab_order_number'] ?? '');
        $hn = (string)($cleaned['hn'] ?? '');

        $is_sent = false;
        if ($cid !== '' && !empty($sent_nap_cid_map[$cid])) {
            $is_sent = true;
        } elseif ($order_num !== '' && !empty($sent_from_local[$order_num])) {
            $is_sent = true;
        } elseif ($cid !== '' && !empty($sent_from_local[$cid])) {
            $is_sent = true;
        } elseif ($hn !== '' && !empty($sent_from_local[$hn])) {
            $is_sent = true;
        } else {
            $is_sent = array_any(
                $sent_from_local,
                fn($dummy, $rk) => ($order_num !== '' && str_contains($rk, $order_num))
                    || ($cid !== '' && str_contains($rk, $cid))
            );
        }

        $cleaned['is_api_sent'] = $is_sent ? 1 : 0;
        $cleaned['row_number'] = $idx + 1;
        $cleaned_rows[] = $cleaned;
    }

    echo json_encode([
        'success' => true,
        'total'   => count($cleaned_rows),
        'lab_type'  => $lab_type,
        'data'    => $cleaned_rows
    ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

} catch (Throwable $e) {
    echo json_encode([
        'success' => false,
        'error' => app_error_message('สืบค้นข้อมูลจาก HOSxP ไม่สำเร็จ แจ้งผู้ดูแลระบบ', $e)
    ], JSON_UNESCAPED_UNICODE);
}
