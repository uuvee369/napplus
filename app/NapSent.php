<?php
declare(strict_types=1);

namespace NapLab;

// ใบสั่งแล็บใน HOSxP ใบไหนส่งผลเข้า NAPPLUS แล้ว ใช้ร่วมกันใน api/hosxp_orders.php และ api/stats.php
// ประวัติการส่งของ NapLab เก็บ LAB_REQUEST_ID ของ NAP ซึ่งไม่ใช่เลขใดของ HOSxP จึงไม่ใช้เทียบ
final class NapSent
{
    // งานที่ รพ. ส่งผลออก: LAB_TYPE => กลุ่มรหัสแล็บ
    public const GROUPS = ['101' => 'hiv', '204' => 'bc'];

    /** LAB_TYPE ที่รหัสแล็บของแถวนั้นอยู่ */
    public static function typesOf(array $labCodes): array
    {
        static $codes = null;
        $codes ??= array_map(fn($g) => array_map(intval(...), config_lab_codes($g)), self::GROUPS);
        $labCodes = array_map(intval(...), $labCodes);
        return array_keys(array_filter($codes, fn($c) => array_intersect($labCodes, $c) !== []));
    }

    // ใบ NAP กับวันสั่งแล็บใน HOSxP ห่างกันได้กี่วัน ใช้ค่านี้ที่เดียวทั้ง HIV และ BC (ผู้ใช้เปลี่ยนจาก 7 เป็น 14 เมื่อ 23 ธ.ค. 2569)
    public const DAYS = 14;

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

    /** ถาม NAP ทีละประเภท คืน [LAB_TYPE => [กุญแจ => [วันที่ส่งตรวจ ISO]]] Anti-HIV กุญแจเป็น CID, BC เป็น HN (PATIENT_ID ของ BC เป็นเลข NAP) */
    public static function fetch(array $types, string $startIso, string $endIso): array
    {
        $sent = array_fill_keys($types, null);
        $hcode = config_hcode();
        if (!napplus_configured() || $hcode === '') return $sent; // NAP ไม่พร้อมจึงยังสรุปสถานะไม่ได้

        // เผื่อช่วง: ใบสั่งต้นช่วงอาจจับกับใบ NAP ที่ออกก่อนวันแรกไม่เกิน DAYS วัน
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
                $response = $api->getLabRequest(['HCODE_REQUEST' => $hcode, 'HCODE_LAB' => $isBc ? '' : config_hcode_lab(),
                    'LAB_TYPE' => $type, 'PATIENT_ID' => '', 'LAB_REQUEST_ID' => '',
                    'REQUEST_DATE_FROM' => $from, 'REQUEST_DATE_TO' => $to, 'LAB_STATUS' => '']);
                if ((string)($response['RESULT'] ?? '') !== '1' || !is_array($response['LAB_REQUEST'] ?? null)) continue;
                $requests = $response['LAB_REQUEST'];
                $sent[$type] = [];
            } catch (NapApiError) {
                continue; // สถิติ: NAP ไม่ตอบ ก็แสดงเฉพาะข้อมูลจาก HIS
            }
            try {
                $response = $api->getLabResult(['HCODE_LAB' => config_hcode_lab(), 'LAB_TYPE' => $type,
                    'LAB_REQUEST_ID' => '', 'RESULT_DATE_FROM' => $from, 'RESULT_DATE_TO' => $resultTo, 'LAB_STATUS' => '1']);
                if ((string)($response['RESULT'] ?? '') !== '1') throw new NapApiError('ไม่พบผลยืนยัน');
                $byPatient = self::sentDates($requests, (array)($response['LAB_RESULT'] ?? []));
            } catch (NapApiError) {
                $sent['_partial'][$type] = true;
                $byPatient = self::sentDates($requests, []); // ดึงผลไม่ได้ ยังใช้ใบที่ NAP บอกว่าตรวจแล้ว
            }
            try {
                $hns = $isBc ? NapHnMap::hns(array_keys($byPatient)) : [];
            } catch (\Throwable) {
                $sent['_partial'][$type] = true;
                continue;
            }
            foreach ($byPatient as $pid => $dates) {
                $key = $isBc ? ($hns[$pid] ?? null) : (string)$pid;
                if ($key === null || $key === '') $sent['_partial'][$type] = true;
                else $sent[$type][$key] = [...($sent[$type][$key] ?? []), ...$dates];
            }
        }
        return $sent;
    }

    // ใบเดียวตรงกับหลายคำสั่งในช่วงเดียวกัน ให้ตรวจสอบแทนการนับซ้ำ
    public static function statuses(array $rows, array $sent, array $groups): array
    {
        $states = $matches = $owners = [];
        foreach ($rows as $i => $row) {
            $codes = explode(',', $row['matched_lab_codes']);
            foreach ($groups as $type => $configured) {
                if (!array_intersect($codes, $configured)) continue;
                $group = self::GROUPS[$type];
                $key = trim((string)($row[$group === 'bc' ? 'hn' : 'cid'] ?? ''));
                $states[$i][$group] = 'unknown';
                if ($key === '' || !isset($sent[$type])) continue;
                if (empty($sent['_partial'][$type])) $states[$i][$group] = 'pending';
                foreach ($sent[$type][$key] ?? [] as $date) {
                    if (!self::isSent([$type => [$key => [$date]]], [$type], $key, $key, $row['order_date'])) continue;
                    $matches[$i][$group][] = [$key, $date];
                    $owners[$group][$key][$date][] = $i;
                }
            }
        }
        foreach ($rows as $i => $_) {
            foreach ($matches[$i] ?? [] as $group => $choices) {
                [$key, $date] = $choices[0];
                $unique = count($choices) === 1 && count($owners[$group][$key][$date]) === 1;
                $states[$i][$group] = $unique ? 'sent' : 'unknown';
            }
            $parts = $states[$i] ?? [];
            $states[$i]['all'] = !$parts || in_array('unknown', $parts, true) ? 'unknown'
                : (in_array('pending', $parts, true) ? 'pending' : 'sent');
        }
        return $states;
    }

    public static function isSent(array $sent, array $types, string $cid, string $hn, string $orderDate): bool
    {
        // นับเป็นวัน ไม่ใช่วินาที: เขตเวลาที่มีเวลาออมแสง 14 วันอาจเกิน 14×86400 วินาที
        $order = \DateTimeImmutable::createFromFormat('!Y-m-d', $orderDate);
        return $order !== false && $types !== [] && array_all($types, function ($t) use ($sent, $cid, $hn, $order) {
            $dates = $sent[$t][(string)$t === LabType::BloodChemistry->value ? $hn : $cid] ?? [];
            return array_any($dates, fn($d) => ($day = \DateTimeImmutable::createFromFormat('!Y-m-d', $d)) !== false
                && $order->diff($day)->days <= self::DAYS);
        });
    }
}
