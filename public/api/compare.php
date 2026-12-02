<?php
declare(strict_types=1);

use NapLab\{Database, LabComparison, LabType, NapApi, NapDate, NapHnMap};

require_once dirname(__DIR__, 2) . '/includes/auth_guard_api.php';
require_once dirname(__DIR__, 2) . '/includes/csrf.php';
csrf_verify_or_fail();
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
session_write_close();

$type = LabType::tryFrom((string)($_POST['lab_type'] ?? ''));
$start = (string)($_POST['start_date'] ?? '');
$end = (string)($_POST['end_date'] ?? '');
$validDate = static fn(string $s): bool => $s !== '' && NapDate::toIso(NapDate::toNap($s)) === $s;
if (!in_array($type, [LabType::Cd4, LabType::ViralLoad], true) || !$validDate($start) || !$validDate($end) || $start > $end) {
    http_response_code(400);
    echo json_encode(['error' => 'กรุณาเลือกประเภทแล็บและช่วงวันที่ให้ถูกต้อง'], JSON_UNESCAPED_UNICODE);
    exit;
}

function napRows(array $response, string $key): array
{
    if ((string)($response['RESULT'] ?? '') !== '1' || !is_array($response[$key] ?? [])) {
        throw new RuntimeException('อ่าน ' . $key . ' จาก NAPPLUS ไม่สำเร็จ');
    }
    return $response[$key] ?? [];
}

$settings = $type === LabType::Cd4
    ? ['%CD4' => 'lab.code_cd4_pct', 'Abs.CD4' => 'lab.code_cd4_abs']
    : ['VL' => 'lab.code_vl_display', 'VL log10' => 'lab.code_vl_log10'];
$codes = [];
foreach ($settings as $label => $key) {
    $codes[$label] = preg_split('/[,\s]+/', trim((string)config_get($key, '')), -1, PREG_SPLIT_NO_EMPTY);
}
if (in_array([], $codes, true)) {
    http_response_code(400);
    echo json_encode(['error' => 'ยังไม่ได้ตั้งรหัส Lab ' . ($type === LabType::Cd4 ? 'CD4' : 'Viral Load') . ' ในหน้าตั้งค่าระบบ'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    if (array_intersect(...array_values($codes))) throw new RuntimeException('รหัสรายการตรวจซ้ำข้ามช่องผล');
    $api = NapApi::fromConfig();
    $header = ['HCODE_REQUEST' => config_hcode() ?: throw new RuntimeException('ยังไม่ได้ตั้ง HCODE'), 'LAB_TYPE' => $type->value];
    $results = napRows($api->getLabResult($header + [
        'RESULT_DATE_FROM' => NapDate::toNap($start), 'RESULT_DATE_TO' => NapDate::toNap($end),
        'LAB_REQUEST_ID' => '', 'LAB_STATUS' => '',
    ]), 'LAB_RESULT');
    $requests = [];
    $cancelled = [];
    $claims = [];
    $indexRequest = static function (array $r) use (&$requests, &$claims, &$cancelled): void {
        $id = trim((string)($r['LAB_REQUEST_ID'] ?? ''));
        if ($id === '') return;
        if (trim((string)($r['LAB_STATUS'] ?? '')) === 'ไม่ตรวจ' || (string)($r['REQUEST_APPROVED_STATUS'] ?? '') === '3') {
            $cancelled[$id] = true;
        }
        $nap = NapHnMap::normalize((string)($r['PATIENT_ID'] ?? ''));
        $date = NapDate::toIso((string)($r['REQUEST_DATE'] ?? ''));
        $requests[$id][$nap . '|' . $date] = [$nap, $date];
        $claims[$nap . '|' . $date][$id] = true;
    };
    if ($results) {
        $from = (new DateTimeImmutable($start))->modify('-7 days')->format('Y-m-d');
        foreach (napRows($api->getLabRequest($header + [
            'REQUEST_DATE_FROM' => NapDate::toNap($from), 'REQUEST_DATE_TO' => NapDate::toNap($end),
            'LAB_REQUEST_ID' => '', 'LAB_STATUS' => '',
        ]), 'LAB_REQUEST') as $r) $indexRequest($r);
    }
    foreach ($results as $result) {
        $id = trim((string)($result['LAB_REQUEST_ID'] ?? ''));
        if ($id !== '' && !isset($requests[$id])) {
            // ผลอาจออกนานหลังวันสั่ง ใช้เลขใบส่งตรวจแทนการเดาวันจากวันที่ออกผล
            $requests[$id] = [];
            foreach (napRows($api->getLabRequest($header + ['LAB_REQUEST_ID' => $id]), 'LAB_REQUEST') as $r) {
                if (trim((string)($r['LAB_REQUEST_ID'] ?? '')) === $id) $indexRequest($r);
            }
        }
    }
    $patients = $records = $orderCache = $owners = [];
    $allCodes = array_merge(...array_values($codes));
    foreach ($results as $result) {
        $id = trim((string)($result['LAB_REQUEST_ID'] ?? ''));
        $nap = NapHnMap::normalize((string)($result['PATIENT_ID'] ?? ''));
        $expected = LabComparison::expected($type, $result['TEST_RESULT'] ?? []);
        $comparison = LabComparison::review('ข้อมูลใบส่งตรวจไม่ครบหรือจับคู่ไม่ได้');
        $hn = $date = '';
        $pairs = array_values($requests[$id] ?? []);
        if (isset($cancelled[$id]) || trim((string)($result['LAB_STATUS'] ?? '')) === 'ไม่ตรวจ') {
            $comparison = LabComparison::review('ใบส่งตรวจถูกยกเลิกหรือไม่อนุมัติ');
        } elseif (count($pairs) === 1) {
            [$patient, $date] = $pairs[0];
            if ($patient !== '' && $date !== '' && ($nap === '' || $patient === $nap)) {
                $nap = $patient;
                if (!array_key_exists($nap, $patients)) $patients[$nap] = NapHnMap::hn($nap);
                $hn = $patients[$nap] ?? '';
                if ($hn === '') {
                    $comparison = LabComparison::review('ไม่พบ HN ที่จับคู่ได้กับเลข NAP');
                } elseif (count($claims[$nap . '|' . $date]) > 1) {
                    $comparison = LabComparison::review('พบหลายใบส่งตรวจ NAPPLUS ในวันเดียวกัน');
                } else {
                    $key = $hn . '|' . $date;
                    $owners[$key][] = count($records);
                    $orderCache[$key] ??= LabComparison::orders(Database::his(), $hn, $date, $allCodes);
                    $comparison = LabComparison::compare($expected, $codes, $orderCache[$key]);
                }
            }
        }
        $records[] = [
            'LAB_REQUEST_ID' => $id, 'PATIENT_ID' => $nap, 'HN' => $hn, 'orderDate' => $date,
            'RESULT_DATE' => $result['RESULT_DATE'] ?? '', 'LAB_ITEM' => $result['LAB_ITEM'] ?? '',
            'HCODE_LAB' => $result['HCODE_LAB'] ?? '', 'HCODE_LAB_OTHER' => $result['HCODE_LAB_OTHER'] ?? '',
            'IS_DETECTED' => $result['IS_DETECTED'] ?? '', 'vlNumeric' => $result['TEST_RESULT']['result2'] ?? '',
            'expected' => $expected, 'comparison' => $comparison,
        ];
    }
    foreach ($owners as $indexes) {
        if (count($indexes) < 2) continue;
        foreach ($indexes as $i) $records[$i]['comparison'] = LabComparison::review('หลายผลจาก NAPPLUS อ้างถึง HN และวันส่งตรวจเดียวกัน');
    }
    echo json_encode(['rows' => $records], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    http_response_code(503);
    echo json_encode(['error' => app_error_message('ตรวจสอบผลไม่ได้ กรุณาตรวจการเชื่อมต่อ NAPPLUS, HOSxP และรหัสแล็บในหน้าตั้งค่า แล้วลองอีกครั้ง', $e)], JSON_UNESCAPED_UNICODE);
}
