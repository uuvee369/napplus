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

$start_date = trim((string)($_POST['start_date'] ?? $_GET['start_date'] ?? ''));
$end_date   = trim((string)($_POST['end_date'] ?? $_GET['end_date'] ?? ''));
$lab_type   = trim((string)($_POST['lab_type'] ?? $_GET['lab_type'] ?? 'all'));
$summaryOnly = ($_POST['summary_only'] ?? '') === '1';

if (empty($start_date) || empty($end_date)) {
    echo json_encode([
        'success' => false,
        'error' => 'กรุณาระบุช่วงวันที่เริ่มต้นและสิ้นสุด (start_date, end_date)'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// สถิติการส่งผลนับเฉพาะงานที่ รพ. ส่งผลออก (Anti-HIV, BC)
[$hiv_codes, $bc_codes] = array_map(
    static fn(string $group): array => array_values(array_filter(array_map(intval(...), config_lab_codes($group)))),
    ['hiv', 'bc']
);

$hiv_map = array_fill_keys($hiv_codes, true);
$bc_map  = array_fill_keys($bc_codes, true);

$target_codes = match (strtolower($lab_type)) {
    'hiv'   => $hiv_codes,
    'bc'    => $bc_codes,
    default => array_merge($hiv_codes, $bc_codes) |> array_unique(...) |> array_values(...),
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

try {
    $rows = \NapLab\HosxpOrders::read($pdo, $target_codes, $start_date, $end_date, $summaryOnly);

    // ส่งแล้วหรือยัง ถาม NAPPLUS ทีละประเภท (CID เดียวกันอาจส่ง Anti-HIV แล้วแต่ BC ยังไม่ส่ง) ดู app/NapSent.php
    $nap_types_to_check = match (strtolower($lab_type)) {
        'hiv'   => ['101'],
        'bc'    => ['204'],
        default => ['101', '204'],
    };
    $sent = \NapLab\NapSent::fetch($nap_types_to_check, $start_date, $end_date);

    // แถวในตารางสรุปการส่งผล: all = Anti-HIV + BC
    $summary = array_fill_keys(['all', 'hiv', 'bc'], ['total' => 0, 'sent' => 0, 'pending' => 0, 'rate' => 0.0]);

    $timeline_map = []; // [date => ['sent' => n, 'pending' => n]]

    $lab_items_summary = [];

    $cleaned_rows = [];
    foreach ($rows as $idx => $row) {
        $cleaned = $row;

        $cid       = (string)($cleaned['cid'] ?? '');
        $hn        = (string)($cleaned['hn'] ?? '');
        $o_date    = (string)($cleaned['order_date'] ?? '');
        $type_oi   = strtoupper((string)($cleaned['type_opd_ipd'] ?? 'OPD'));

        $matched_str = (string)($cleaned['matched_lab_codes'] ?? '');
        $row_codes = array_values(array_filter(array_map(intval(...), explode(',', $matched_str))));

        $cat_labels = [];
        $is_hiv = array_any($row_codes, fn($rc) => !empty($hiv_map[$rc]));
        $is_bc  = array_any($row_codes, fn($rc) => !empty($bc_map[$rc]));

        if ($is_hiv) $cat_labels[] = 'Anti-HIV';
        if ($is_bc)  $cat_labels[] = 'Blood Chemistry';

        $primary_cat = !empty($cat_labels) ? implode(' + ', $cat_labels) : 'Other LAB';
        $cleaned['lab_category'] = $primary_cat;

        $row_types = array_keys(array_filter(['101' => $is_hiv, '204' => $is_bc]));
        $is_sent = \NapLab\NapSent::isSent($sent, $row_types, $cid, $hn, $o_date);

        $cleaned['is_api_sent'] = $is_sent ? 1 : 0;
        $cleaned['row_number'] = $idx + 1;

        // สรุปยอด: ใบเดียวที่มีหลายกลุ่มนับในทุกแถวของกลุ่มนั้น แต่นับในแถวรวมครั้งเดียว
        // แถวของกลุ่มดูเฉพาะประเภทนั้น (ส่ง HIV แล้วแต่ BC ยังไม่ส่ง = แถว HIV ส่งแล้ว แถว BC ยังไม่ส่ง) แถวรวมต้องส่งครบทุกประเภท
        foreach (['all' => null, 'hiv' => 101, 'bc' => 204] as $group => $type) { // $row_types เป็น int (คีย์ตัวเลขของ array)
            if ($type !== null && !in_array($type, $row_types, true)) continue;
            $group_sent = $type === null ? $is_sent : \NapLab\NapSent::isSent($sent, [$type], $cid, $hn, $o_date);
            $summary[$group]['total']++;
            $summary[$group][$group_sent ? 'sent' : 'pending']++;
        }

        if ($summaryOnly) continue;

        // ยอดแยกตามรหัสแล็บ
        foreach ($row_codes as $rc) {
            if ($rc <= 0) continue;

            if (!isset($lab_items_summary[$rc])) {
                [$cat, $cat_code, $sort_order] = match (true) {
                    !empty($hiv_map[$rc]) => ['Anti-HIV', 'hiv', 1],
                    !empty($bc_map[$rc])  => ['Blood Chemistry', 'bc', 3],
                    default               => ['Other LAB', 'other', 99],
                };

                $itemName = array_find($row['items'], fn($item) => (int)$item['code'] === $rc)['name'] ?? ('รหัสแล็บ ' . $rc);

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

    if ($summaryOnly) {
        echo json_encode(['success' => true, 'summary' => $summary]);
        exit;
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

    // กราฟรายวัน: ส่งแล้ว / ยังไม่ส่ง เฉพาะงานที่ รพ. ส่งผลออก (Anti-HIV, BC) ช่วงไม่เกิน 62 วันแสดงทุกวัน ยาวกว่านั้นแสดงเฉพาะวันที่มีข้อมูล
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
                'categories' => ['Anti-HIV', 'Blood Chemistry'],
                'sent'       => [$summary['hiv']['sent'], $summary['bc']['sent']],
                'pending'    => [$summary['hiv']['pending'], $summary['bc']['pending']]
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
