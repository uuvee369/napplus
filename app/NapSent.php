<?php
declare(strict_types=1);

namespace NapLab;

// ใบสั่งแล็บใน HOSxP ใบไหนส่งผลเข้า NAPPLUS แล้ว ใช้ร่วมกันใน api/hosxp_orders.php และ api/stats.php
// ประวัติการส่งของ NapLab เก็บ LAB_REQUEST_ID ของ NAP ซึ่งไม่ใช่เลขใดของ HOSxP จึงไม่ใช้เทียบ
final class NapSent
{
    // เฉพาะงานที่ รพ. ส่งผลออก (CD4/VL รพ. เป็นผู้ส่งตรวจ ดูที่หน้าเทียบผล): LAB_TYPE => กลุ่มรหัสแล็บ
    public const GROUPS = ['101' => 'hiv', '102' => 'pcr', '204' => 'bc'];

    /** LAB_TYPE ที่รหัสแล็บของแถวนั้นอยู่ */
    public static function typesOf(array $labCodes): array
    {
        static $codes = null;
        $codes ??= array_map(fn($g) => array_map(intval(...), config_lab_codes($g)), self::GROUPS);
        $labCodes = array_map(intval(...), $labCodes);
        return array_keys(array_filter($codes, fn($c) => array_intersect($labCodes, $c) !== []));
    }

    // ใบ NAP กับวันสั่งแล็บใน HOSxP ห่างกันได้ (ช่วงเดียวกับ HivMatch และ api/bc_requests.php)
    public const DAYS = 7;

    /** วันที่ส่งตรวจ (ISO) ของใบที่ส่งผลแล้ว ต่อ PATIENT_ID: ใบที่ NAP บอกว่าตรวจแล้ว หรือมีผลใน get_lab_result (ผลไม่มี PATIENT_ID จึงหาผ่านเลขใบ) */
    public static function sentDates(array $requests, array $results): array
    {
        $withResult = [];
        foreach ($results as $res) {
            $withResult[trim((string)($res['LAB_REQUEST_ID'] ?? ''))] = true;
        }
        $dates = [];
        foreach ($requests as $req) {
            $pid    = trim((string)($req['PATIENT_ID'] ?? ''));
            $date   = NapDate::toIso((string)($req['REQUEST_DATE'] ?? ''));
            $status = trim((string)($req['LAB_STATUS'] ?? ''));
            $done   = $status === 'ตรวจ' || $status === '1' || str_contains($status, 'ตรวจแล้ว')
                || isset($withResult[trim((string)($req['LAB_REQUEST_ID'] ?? ''))]);
            if ($pid !== '' && $date !== '' && $done) $dates[$pid][] = $date;
        }
        return $dates;
    }

    /** ถาม NAP ทีละประเภท คืน [LAB_TYPE => [กุญแจ => [วันที่ส่งตรวจ ISO]]] Anti-HIV/PCR กุญแจเป็น CID, BC เป็น HN (PATIENT_ID ของ BC เป็นเลข NAP) */
    public static function fetch(array $types, string $startIso, string $endIso): array
    {
        $sent = array_fill_keys($types, []);
        $hcode = config_hcode();
        if (!napplus_configured() || $hcode === '') return $sent; // NAP ไม่พร้อม: ทุกใบเป็นยังไม่ส่ง

        // เผื่อช่วง: ใบสั่งต้นช่วงอาจจับกับใบ NAP ที่ออกก่อนวันแรกไม่เกิน 7 วัน
        $from = NapDate::toNap(date('Y-m-d', strtotime($startIso . ' -' . self::DAYS . ' days')));
        $to   = NapDate::toNap(date('Y-m-d', strtotime($endIso . ' +' . self::DAYS . ' days')));
        // ผลหาถึงท้ายช่วง +30 วัน เหมือน api/hiv_requests.php และ api/bc_requests.php (ผลอาจลงทีหลัง)
        $resultTo = NapDate::toNap(date('Y-m-d', strtotime($endIso . ' +30 days')));
        foreach ($types as $type) {
            $type = (string)$type; // คีย์ '101' ของ array กลายเป็น int
            $isBc = $type === LabType::BloodChemistry->value;
            $api = NapApi::fromConfig(timeout: 6);
            try {
                // ใบ BC ออกโดย รพ. เอง ค้นด้วย HCODE_REQUEST อย่างเดียว
                $requests = (array)($api->getLabRequest(['HCODE_REQUEST' => $hcode, 'HCODE_LAB' => $isBc ? '' : config_hcode_lab(),
                    'LAB_TYPE' => $type, 'PATIENT_ID' => '', 'LAB_REQUEST_ID' => '',
                    'REQUEST_DATE_FROM' => $from, 'REQUEST_DATE_TO' => $to, 'LAB_STATUS' => ''])['LAB_REQUEST'] ?? []);
            } catch (NapApiError) {
                continue; // สถิติ: NAP ไม่ตอบ ก็แสดงเฉพาะข้อมูลจาก HIS
            }
            try {
                $byPatient = self::sentDates($requests, (array)($api->getLabResult(['HCODE_LAB' => config_hcode_lab(), 'LAB_TYPE' => $type,
                    'LAB_REQUEST_ID' => '', 'RESULT_DATE_FROM' => $from, 'RESULT_DATE_TO' => $resultTo, 'LAB_STATUS' => '1'])['LAB_RESULT'] ?? []));
            } catch (NapApiError) {
                $byPatient = self::sentDates($requests, []); // ดึงผลไม่ได้ ยังใช้ใบที่ NAP บอกว่าตรวจแล้ว
            }
            foreach ($byPatient as $pid => $dates) {
                $key = $isBc ? NapHnMap::hn((string)$pid) : (string)$pid;
                if ($key !== null && $key !== '') $sent[$type][$key] = [...($sent[$type][$key] ?? []), ...$dates];
            }
        }
        return $sent;
    }

    /** ใบสั่งแล็บวันที่ $orderDate ส่งแล้วไหม: ทุกประเภทในใบต้องส่งแล้ว วันส่งตรวจห่างได้ไม่เกิน 7 วัน (HIV/PCR กุญแจ CID, BC กุญแจ HN)
     *  shortcut: ไม่กันใบ NAP ใบเดียวนับให้ใบสั่งสองใบแบบ HivMatch ยอดเกินได้เมื่อคนเดียวสั่ง HIV สองครั้งใน 7 วัน (สถิติเท่านั้น ไม่กระทบการส่ง) */
    public static function isSent(array $sent, array $types, string $cid, string $hn, string $orderDate): bool
    {
        // นับเป็นวัน ไม่ใช่วินาที: เขตเวลาที่มีเวลาออมแสง 7 วันอาจเกิน 7×86400 วินาที
        $order = \DateTimeImmutable::createFromFormat('!Y-m-d', $orderDate);
        return $order !== false && $types !== [] && array_all($types, function ($t) use ($sent, $cid, $hn, $order) {
            $dates = $sent[$t][(string)$t === LabType::BloodChemistry->value ? $hn : $cid] ?? [];
            return array_any($dates, fn($d) => ($day = \DateTimeImmutable::createFromFormat('!Y-m-d', $d)) !== false
                && $order->diff($day)->days <= self::DAYS);
        });
    }
}
