<?php
declare(strict_types=1);
ini_set('display_errors', '0');
error_reporting(E_ALL);
header('Content-Type: application/json; charset=utf-8');

// ผลแล็บที่ลงแล้วใน NAPPLUS ซึ่ง รพ. เป็นผู้ตรวจ (หน้า hiv_results และ bc_results)
require_once dirname(__DIR__, 2) . '/includes/auth_guard_api.php';
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use NapLab\LabType;
use NapLab\NapApi;
use NapLab\NapApiError;
use NapLab\NapDate;
use NapLab\NapSent;

function results_error(int $status, string $message): never
{
    http_response_code($status);
    echo json_encode(['RESULT' => '0', 'MESSAGE' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

$startDate = trim((string)($_POST['start_date'] ?? ''));
$endDate   = trim((string)($_POST['end_date'] ?? ''));
$labType   = LabType::tryFrom(trim((string)($_POST['lab_type'] ?? '')));

if ($startDate === '' || $endDate === '') {
    results_error(400, 'กรุณาระบุช่วงวันที่');
}
if (!in_array($labType, [LabType::AntiHiv, LabType::BloodChemistry], true)) {
    results_error(400, 'ประเภทแล็บไม่ถูกต้อง');
}

try {
    $api    = NapApi::fromConfig(timeout: 60);
    $search = fn(string $from, string $to) => $api->getLabResult([
        'HCODE_LAB'        => config_hcode_lab(),
        'LAB_TYPE'         => $labType->value,
        'LAB_REQUEST_ID'   => '',
        'RESULT_DATE_FROM' => $from,
        'RESULT_DATE_TO'   => $to,
        'LAB_STATUS'       => '1', // 1 = ลงผลแล้ว
    ]);
    $startNap = NapDate::toNap($startDate);
    $endNap   = NapDate::toNap($endDate);
    $data     = $search($startNap, $endNap);
} catch (NapApiError $e) {
    results_error(200, $e->getMessage());
}

// ผลไม่มี PATIENT_ID จึงหาจากใบส่งตรวจ (get_lab_request) แล้วหา HN
// Anti-HIV: PATIENT_ID = CID หา HN จาก patient ใน HOSxP, BC: PATIENT_ID = NAP ID หา HN ด้วย NapHnMap (ใบ BC ค้นด้วย HCODE_REQUEST อย่างเดียว)
// ใบส่งตรวจค้นย้อนจากวันแรก 1 ปี ใบที่เก่ากว่านั้นหรือหาไม่ได้แสดงเป็นว่าง (ไม่ทำให้หน้าใช้ไม่ได้)
$isBc = $labType === LabType::BloodChemistry;
$results = $data['LAB_RESULT'] ?? null;
if (is_array($results)) {
    $cidByRequest = [];
    $dateByRequest = [];
    $approvalByRequest = [];
    try {
        $requests = $api->getLabRequest([
            'HCODE_REQUEST'     => config_hcode(),
            'HCODE_LAB'         => $isBc ? '' : config_hcode_lab(),
            'LAB_TYPE'          => $labType->value,
            'PATIENT_ID'        => '',
            'LAB_REQUEST_ID'    => '',
            'REQUEST_DATE_FROM' => NapDate::toNap(date('Y-m-d', strtotime($startDate . ' -1 year'))),
            'REQUEST_DATE_TO'   => $endNap,
            'LAB_STATUS'        => '',
        ]);
        foreach ($requests['LAB_REQUEST'] ?? [] as $request) {
            $id = (string)($request['LAB_REQUEST_ID'] ?? '');
            $cidByRequest[$id]  = (string)($request['PATIENT_ID'] ?? '');
            $dateByRequest[$id] = (string)($request['REQUEST_DATE'] ?? '');
            $approvalByRequest[$id] = array_intersect_key($request, ['PATIENT_RIGHT' => 1, 'REQUEST_APPROVED_STATUS' => 1, 'REQUEST_APPROVED_REMARK' => 1]);
        }

        // ผลที่ปีผิด (เช่น 2784) ไม่อยู่ในช่วงที่ค้น จึงค้นอนาคตและก่อน พ.ศ. 2500 เพิ่ม เอาเฉพาะใบที่ส่งตรวจในช่วงนี้
        // shortcut: ปีผิดที่ตกใน พ.ศ. 2500 ถึงวันแรกที่ค้นจะไม่เจอ ถ้าพบจริงให้ค้นทีละใบด้วย LAB_REQUEST_ID
        $future = NapDate::toNap(date('Y-m-d', strtotime(max($endDate, date('Y-m-d')) . ' +1 day')));
        foreach ([[$future, '29991231'], ['20000101', '24991231']] as [$from, $to]) {
            foreach ($search($from, $to)['LAB_RESULT'] ?? [] as $row) {
                $requestDate = $dateByRequest[(string)($row['LAB_REQUEST_ID'] ?? '')] ?? '';
                if ($requestDate >= $startNap && $requestDate <= $endNap) $results[] = $row;
            }
        }
    } catch (NapApiError $e) {
        error_log('results: request or wrong-year lookup failed: ' . $e->getMessage());
    }

    $hnByCid = [];
    // เฉพาะใบที่มีผลในช่วงนี้ (ใบส่งตรวจที่ดึงมาย้อน 1 ปีมีมากกว่า)
    $cids = $results
        |> array_map(fn($row) => $cidByRequest[(string)($row['LAB_REQUEST_ID'] ?? '')] ?? '', ?)
        |> array_filter(...)
        |> array_unique(...)
        |> array_values(...);
    if ($isBc) {
        foreach ($cids as $napId) $hnByCid[$napId] = (string)\NapLab\NapHnMap::hn($napId);
    } elseif ($cids !== []) {
        try {
            $his = \NapLab\Database::his();
            foreach (array_chunk($cids, 1000) as $chunk) {
                $stmt = $his->prepare('SELECT cid, hn FROM patient WHERE cid IN (' . implode(',', array_fill(0, count($chunk), '?')) . ')');
                $stmt->execute($chunk);
                foreach ($stmt->fetchAll(PDO::FETCH_NUM) as [$cid, $hn]) {
                    $hnByCid[(string)$cid] ??= (string)$hn;
                }
            }
        } catch (Throwable $e) {
            error_log('results: HIS lookup failed: ' . $e->getMessage());
        }
    }

    foreach ($results as &$row) {
        $cid = $cidByRequest[(string)($row['LAB_REQUEST_ID'] ?? '')] ?? '';
        $row['PATIENT_ID'] = $cid;
        $row['HN'] = $hnByCid[$cid] ?? '';
        $row += $approvalByRequest[(string)($row['LAB_REQUEST_ID'] ?? '')] ?? [];
        $row['REQUEST_DATE'] = $dateByRequest[(string)($row['LAB_REQUEST_ID'] ?? '')] ?? '';
        // HIV ตรวจและรายงานผลวันเดียวกัน ส่วน BC ใช้ผลที่ห่างวันส่งตรวจได้ไม่เกิน NapSent::DAYS วัน
        $row['DATE_FLAG'] = NapDate::resultFlag($row['REQUEST_DATE'], (string)($row['RESULT_DATE'] ?? ''), $isBc ? NapSent::DAYS : 0);
    }
    unset($row);
    $data['LAB_RESULT'] = $results;
}

echo json_encode($data, JSON_UNESCAPED_UNICODE);
