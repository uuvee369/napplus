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
function clean_utf8_stat($val) {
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

$start_date = trim((string)($_POST['start_date'] ?? $_GET['start_date'] ?? ''));
$end_date   = trim((string)($_POST['end_date'] ?? $_GET['end_date'] ?? ''));
$lab_type   = trim((string)($_POST['lab_type'] ?? $_GET['lab_type'] ?? 'all'));
$mode       = trim((string)($_POST['mode'] ?? $_GET['mode'] ?? 'month'));

if (empty($start_date) || empty($end_date)) {
    echo json_encode([
        'success' => false,
        'error' => 'กรุณาระบุช่วงวันที่เริ่มต้นและสิ้นสุด (start_date, end_date)'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// สถิติการส่งผลนับเฉพาะงานที่ รพ. ส่งผลออก (Anti-HIV, PCR, BC) CD4/VL รพ. เป็นผู้ส่งตรวจ ดูที่หน้าเทียบผล
[$hiv_codes, $pcr_codes, $bc_codes] = array_map(
    static fn(string $group): array => array_values(array_filter(array_map(intval(...), config_lab_codes($group)))),
    ['hiv', 'pcr', 'bc']
);

$hiv_map = array_fill_keys($hiv_codes, true);
$pcr_map = array_fill_keys($pcr_codes, true);
$bc_map  = array_fill_keys($bc_codes, true);

$target_codes = match (strtolower($lab_type)) {
    'hiv'   => $hiv_codes,
    'pcr'   => $pcr_codes,
    'bc'    => $bc_codes,
    default => array_merge($hiv_codes, $pcr_codes, $bc_codes) |> array_unique(...) |> array_values(...),
};

if (empty($target_codes)) {
    echo json_encode(['success' => false, 'error' => 'ไม่พบรหัส Lab ที่กำหนดไว้ในระบบ'], JSON_UNESCAPED_UNICODE);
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

$in_placeholders = implode(',', array_fill(0, count($target_codes), '?'));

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
  STRING_AGG(DISTINCT lo.lab_items_code::text, ',') AS matched_lab_codes,
  STRING_AGG(DISTINCT li.lab_items_name, ' / ') AS lab_name,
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

$queryParams = array_merge([$start_date, $end_date], $target_codes);

try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($queryParams);
    $rows = $stmt->fetchAll();

    // ส่งแล้วตามประวัติการส่งของ NapLab
    $sent_from_local = [];
    try {
        $local_conn = null;
        $local_conn = \NapLab\Database::localOrNull();
        if (isset($local_conn) && $local_conn instanceof PDO) {
            $stmtLocal = $local_conn->prepare("SELECT `ref_key` FROM `usage_action_log` WHERE `status` = 'OK'");
            $stmtLocal->execute();
            while ($lrow = $stmtLocal->fetch(PDO::FETCH_ASSOC)) {
                $ref = trim((string)($lrow['ref_key'] ?? ''));
                if ($ref !== '') {
                    $sent_from_local[$ref] = true;
                }
            }
        }
    } catch (Throwable $_eLocal) {}
    // ref_key ทั้งหมดต่อกันด้วยขึ้นบรรทัดใหม่ (ไม่มีใน key) ใช้ค้นแบบ substring ด้านล่าง
    $sent_keys_text = implode("\n", array_keys($sent_from_local));

    // 4. ตรวจสอบสถานะการส่ง API จาก NAP Plus API แยกตามประเภท (CID เดียวกันอาจส่ง Anti-HIV แล้วแต่ PCR ยังไม่ส่ง)
    $sent_nap_cid_map = ['101' => [], '102' => [], '204' => []];
    $hcode     = config_hcode();
    $hcode_lab = config_hcode_lab();

    if (napplus_configured() && $hcode !== '') {
        $start_date_buddhist = \NapLab\NapDate::toNap($start_date);
        $end_date_buddhist   = \NapLab\NapDate::toNap($end_date);

        $nap_types_to_check = match (strtolower($lab_type)) {
            'hiv'   => ['101'],
            'pcr'   => ['102'],
            'bc'    => ['204'],
            default => ['101', '102', '204'],
        };

        foreach ($nap_types_to_check as $ntype) {
            // ใบที่ตรวจแล้ว (get_lab_request)
            try {
                $resp_json = \NapLab\NapApi::fromConfig(timeout: 6)->getLabRequest([
                        "HCODE_REQUEST"     => $hcode,
                        "HCODE_LAB"         => !empty($hcode_lab) ? $hcode_lab : $hcode,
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
                            if ($pid !== '') $sent_nap_cid_map[$ntype][$pid] = true;
                            if ($reqId !== '') $sent_nap_cid_map[$ntype][$reqId] = true;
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
                        if ($pid !== '') $sent_nap_cid_map[$ntype][$pid] = true;
                        if ($reqId !== '') $sent_nap_cid_map[$ntype][$reqId] = true;
                    }
                }
            }
        }
    }

    // แถวในตารางสรุปการส่งผล: all = Anti-HIV + PCR + BC
    $summary = array_fill_keys(['all', 'hiv', 'pcr', 'bc'], ['total' => 0, 'sent' => 0, 'pending' => 0, 'rate' => 0.0]);

    $timeline_map = []; // [date => ['sent' => n, 'pending' => n]]

    $lab_items_dict = [];
    try {
        $dict_placeholders = implode(',', array_fill(0, count($target_codes), '?'));
        $stmtDict = $pdo->prepare("SELECT lab_items_code, lab_items_name FROM lab_items WHERE lab_items_code IN ($dict_placeholders)");
        $stmtDict->execute($target_codes);
        while ($drow = $stmtDict->fetch(PDO::FETCH_ASSOC)) {
            $cd = (int)$drow['lab_items_code'];
            $lab_items_dict[$cd] = clean_utf8_stat($drow['lab_items_name']);
        }
    } catch (Throwable $_eDict) {}

    $lab_items_summary = [];

    $cleaned_rows = [];
    foreach ($rows as $idx => $row) {
        $cleaned = array_map(clean_utf8_stat(...), $row);

        $cid       = (string)($cleaned['cid'] ?? '');
        $order_num = (string)($cleaned['lab_order_number'] ?? '');
        $hn        = (string)($cleaned['hn'] ?? '');
        $o_date    = (string)($cleaned['order_date'] ?? '');
        $type_oi   = strtoupper((string)($cleaned['type_opd_ipd'] ?? 'OPD'));

        $matched_str = (string)($cleaned['matched_lab_codes'] ?? '');
        $row_codes = array_values(array_filter(array_map(intval(...), explode(',', $matched_str))));

        $cat_labels = [];
        $is_hiv = array_any($row_codes, fn($rc) => !empty($hiv_map[$rc]));
        $is_pcr = array_any($row_codes, fn($rc) => !empty($pcr_map[$rc]));
        $is_bc  = array_any($row_codes, fn($rc) => !empty($bc_map[$rc]));

        if ($is_hiv) $cat_labels[] = 'Anti-HIV';
        if ($is_pcr) $cat_labels[] = 'PCR';
        if ($is_bc)  $cat_labels[] = 'Blood Chemistry';

        $primary_cat = !empty($cat_labels) ? implode(' + ', $cat_labels) : 'Other LAB';
        $cleaned['lab_category'] = $primary_cat;

        $is_sent = false;
        $row_types = array_keys(array_filter(['101' => $is_hiv, '102' => $is_pcr, '204' => $is_bc]));
        if ($cid !== '' && array_any($row_types, fn($t) => !empty($sent_nap_cid_map[$t][$cid]))) {
            $is_sent = true;
        } elseif ($order_num !== '' && !empty($sent_from_local[$order_num])) {
            $is_sent = true;
        } elseif ($cid !== '' && !empty($sent_from_local[$cid])) {
            $is_sent = true;
        } elseif ($hn !== '' && !empty($sent_from_local[$hn])) {
            $is_sent = true;
        } else {
            // order_num / cid เป็นส่วนหนึ่งของ ref_key ใดก็ได้: ค้นในข้อความรวมครั้งเดียว แทนการวนทุก key ทุกแถว
            $is_sent = ($order_num !== '' && str_contains($sent_keys_text, $order_num))
                || ($cid !== '' && str_contains($sent_keys_text, $cid));
        }

        $cleaned['is_api_sent'] = $is_sent ? 1 : 0;
        $cleaned['row_number'] = $idx + 1;

        // สรุปยอด: ใบเดียวที่มีหลายกลุ่มนับในทุกแถวของกลุ่มนั้น แต่นับในแถวรวมครั้งเดียว
        foreach (['all' => true, 'hiv' => $is_hiv, 'pcr' => $is_pcr, 'bc' => $is_bc] as $group => $in) {
            if (!$in) continue;
            $summary[$group]['total']++;
            $summary[$group][$is_sent ? 'sent' : 'pending']++;
        }

        // ยอดแยกตามรหัสแล็บ
        foreach ($row_codes as $rc) {
            if ($rc <= 0) continue;

            if (!isset($lab_items_summary[$rc])) {
                [$cat, $cat_code, $sort_order] = match (true) {
                    !empty($hiv_map[$rc]) => ['Anti-HIV', 'hiv', 1],
                    !empty($pcr_map[$rc]) => ['PCR', 'pcr', 2],
                    !empty($bc_map[$rc])  => ['Blood Chemistry', 'bc', 3],
                    default               => ['Other LAB', 'other', 99],
                };

                $itemName = $lab_items_dict[$rc] ?? ('รหัสแล็บ ' . $rc);

                $lab_items_summary[$rc] = [
                    'code'          => $rc,
                    'name'          => $itemName,
                    'unit'          => '',
                    'category'      => $cat,
                    'category_code' => $cat_code,
                    'sort_order'    => $sort_order,
                    'total'         => 0,
                    'sent'          => 0,
                    'pending'       => 0,
                    'opd'           => 0,
                    'ipd'           => 0,
                    'success_rate'  => 0.0
                ];
            }

            $lab_items_summary[$rc]['total']++;
            if ($is_sent) {
                $lab_items_summary[$rc]['sent']++;
            } else {
                $lab_items_summary[$rc]['pending']++;
            }

            if ($type_oi === 'IPD') {
                $lab_items_summary[$rc]['ipd']++;
            } else {
                $lab_items_summary[$rc]['opd']++;
            }
        }

        if ($o_date !== '') {
            $timeline_map[$o_date] ??= ['sent' => 0, 'pending' => 0];
            $timeline_map[$o_date][$is_sent ? 'sent' : 'pending']++;
        }

        $cleaned_rows[] = $cleaned;
    }

    foreach ($lab_items_summary as $k => $v) {
        $t = $v['total'];
        $s = $v['sent'];
        $lab_items_summary[$k]['success_rate'] = $t > 0 ? round(($s / $t) * 100, 1) : 0.0;
    }

    uasort($lab_items_summary, function($a, $b) {
        if ($a['sort_order'] !== $b['sort_order']) {
            return $a['sort_order'] <=> $b['sort_order'];
        }
        return $b['total'] <=> $a['total'];
    });

    foreach ($summary as $group => $s) {
        $summary[$group]['rate'] = $s['total'] > 0 ? round($s['sent'] / $s['total'] * 100, 1) : 0.0;
    }

    // กราฟรายวัน: ส่งแล้ว / ยังไม่ส่ง เฉพาะงานที่ รพ. ส่งผลออก (Anti-HIV, PCR, BC) ช่วงไม่เกิน 62 วันแสดงทุกวัน ยาวกว่านั้นแสดงเฉพาะวันที่มีข้อมูล
    $thaiMonthsShort = ["", "ม.ค.", "ก.พ.", "มี.ค.", "เม.ย.", "พ.ค.", "มิ.ย.", "ก.ค.", "ส.ค.", "ก.ย.", "ต.ค.", "พ.ย.", "ธ.ค."];
    $cur_ts = strtotime($start_date);
    $end_ts = strtotime($end_date);
    $diff_days = ($end_ts - $cur_ts) / 86400;
    $is_single_month = (date('Y-m', $cur_ts) === date('Y-m', $end_ts)) && ($diff_days <= 32);
    $month_label = $is_single_month ? $thaiMonthsShort[(int)date('n', $cur_ts)] . ' ' . ((int)date('Y', $cur_ts) + 543) : '';

    $days = [];
    if ($diff_days <= 62) {
        for ($ts = $cur_ts; $ts <= $end_ts; $ts = strtotime('+1 day', $ts)) $days[] = date('Y-m-d', $ts);
    } else {
        ksort($timeline_map);
        $days = array_keys($timeline_map);
    }
    $timeline = ['day_numbers' => [], 'thai_labels' => [], 'sent' => [], 'pending' => []];
    foreach ($days as $d_str) {
        $ts = strtotime($d_str);
        $d_num = (int)date('j', $ts);
        $m_num = (int)date('n', $ts);
        $timeline['day_numbers'][] = $diff_days <= 62 ? (string)$d_num : $d_num . '/' . $m_num;
        $timeline['thai_labels'][] = $d_num . ' ' . $thaiMonthsShort[$m_num] . ' ' . ((int)date('Y', $ts) + 543);
        $timeline['sent'][]    = $timeline_map[$d_str]['sent'] ?? 0;
        $timeline['pending'][] = $timeline_map[$d_str]['pending'] ?? 0;
    }

    echo json_encode([
        'success'      => true,
        'total'        => count($cleaned_rows),
        'summary'      => $summary,
        'lab_items_summary' => array_values($lab_items_summary),
        'chart_data'   => [
            'month_label' => $month_label,
            'timeline' => $timeline,
            'categories_bar' => [
                'categories' => ['Anti-HIV', 'PCR', 'Blood Chemistry'],
                'sent'       => [$summary['hiv']['sent'], $summary['pcr']['sent'], $summary['bc']['sent']],
                'pending'    => [$summary['hiv']['pending'], $summary['pcr']['pending'], $summary['bc']['pending']]
            ]
        ],
        'data' => $cleaned_rows
    ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

} catch (Throwable $e) {
    echo json_encode([
        'success' => false,
        'error' => app_error_message('ประมวลผลสถิติไม่สำเร็จ แจ้งผู้ดูแลระบบ', $e)
    ], JSON_UNESCAPED_UNICODE);
}
