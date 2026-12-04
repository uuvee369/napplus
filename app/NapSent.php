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

    /** PATIENT_ID ที่ส่งผลแล้ว: ใบที่ NAP บอกว่าตรวจแล้ว หรือมีผลใน get_lab_result (ผลไม่มี PATIENT_ID จึงหาผ่านเลขใบ) */
    public static function patientIds(array $requests, array $results): array
    {
        $withResult = [];
        foreach ($results as $res) {
            $withResult[trim((string)($res['LAB_REQUEST_ID'] ?? ''))] = true;
        }
        $ids = [];
        foreach ($requests as $req) {
            $pid    = trim((string)($req['PATIENT_ID'] ?? ''));
            $status = trim((string)($req['LAB_STATUS'] ?? ''));
            $done   = $status === 'ตรวจ' || $status === '1' || str_contains($status, 'ตรวจแล้ว')
                || isset($withResult[trim((string)($req['LAB_REQUEST_ID'] ?? ''))]);
            if ($pid !== '' && $done) $ids[$pid] = true;
        }
        return $ids;
    }

    /** ถาม NAP ทีละประเภท คืน [LAB_TYPE => [กุญแจ => true]] Anti-HIV/PCR กุญแจเป็น CID, BC เป็น HN (PATIENT_ID ของ BC เป็นเลข NAP) */
    public static function fetch(array $types, string $startIso, string $endIso): array
    {
        $sent = array_fill_keys($types, []);
        $hcode = config_hcode();
        if (!napplus_configured() || $hcode === '') return $sent; // NAP ไม่พร้อม: ทุกใบเป็นยังไม่ส่ง

        $from = NapDate::toNap($startIso);
        $to   = NapDate::toNap($endIso);
        foreach ($types as $type) {
            $type = (string)$type; // คีย์ '101' ของ array กลายเป็น int
            $isBc = $type === LabType::BloodChemistry->value;
            try {
                $api = NapApi::fromConfig(timeout: 6);
                // ใบ BC ออกโดย รพ. เอง ค้นด้วย HCODE_REQUEST อย่างเดียว
                $requests = $api->getLabRequest(['HCODE_REQUEST' => $hcode, 'HCODE_LAB' => $isBc ? '' : config_hcode_lab(),
                    'LAB_TYPE' => $type, 'PATIENT_ID' => '', 'LAB_REQUEST_ID' => '',
                    'REQUEST_DATE_FROM' => $from, 'REQUEST_DATE_TO' => $to, 'LAB_STATUS' => '']);
                $results = $api->getLabResult(['HCODE_LAB' => config_hcode_lab(), 'LAB_TYPE' => $type, 'LAB_REQUEST_ID' => '',
                    'RESULT_DATE_FROM' => $from, 'RESULT_DATE_TO' => $to, 'LAB_STATUS' => '1']);
            } catch (NapApiError) {
                continue; // สถิติ: NAP ไม่ตอบ ก็แสดงเฉพาะข้อมูลจาก HIS
            }
            $ids = self::patientIds((array)($requests['LAB_REQUEST'] ?? []), (array)($results['LAB_RESULT'] ?? []));
            foreach (array_keys($ids) as $pid) {
                $key = $isBc ? NapHnMap::hn((string)$pid) : (string)$pid;
                if ($key !== null && $key !== '') $sent[$type][$key] = true;
            }
        }
        return $sent;
    }

    public static function isSent(array $sent, array $types, string $cid, string $hn): bool
    {
        return array_any($types, fn($t) => isset($sent[$t][(string)$t === LabType::BloodChemistry->value ? $hn : $cid]));
    }
}
