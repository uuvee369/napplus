<?php
declare(strict_types=1);

namespace NapLab;

use PDO;
use Throwable;

// ใช้คำค้นเดียวกันตอนแสดงผลและทวนก่อนส่ง เพื่อให้กฎเลือกผลไม่ต่างกัน
final class RequestSearch
{
    public static function find(LabType $type, string $startDate, string $endDate, ?string $id = null): array
    {
        $from = NapDate::toNap($startDate);
        $to = NapDate::toNap($endDate);
        if ($from === '' || $to === '' || $from > $to) throw new LabValueError('ช่วงวันที่ไม่ถูกต้อง');
        $bc = $type === LabType::BloodChemistry;
        $hcode = config_hcode();
        if ($hcode === '' || (!$bc && config_hcode_lab() === '')) throw new LabValueError('กรุณาตรวจรหัสหน่วยบริการ');
        $data = NapApi::fromConfig(timeout: 60)->getLabRequest([
            'HCODE_REQUEST' => $hcode, 'HCODE_LAB' => $bc ? '' : config_hcode_lab(),
            'LAB_TYPE' => $type->value, 'PATIENT_ID' => '', 'LAB_REQUEST_ID' => '',
            'REQUEST_DATE_FROM' => $from, 'REQUEST_DATE_TO' => $to, 'LAB_STATUS' => '',
        ]);
        if ((string)($data['RESULT'] ?? '') !== '1') throw new LabValueError('ดึงใบส่งตรวจจาก NAPPLUS ไม่สำเร็จ');
        $rows = $data['LAB_REQUEST'] ?? [];
        if (!is_array($rows)) throw new LabValueError('รูปแบบใบส่งตรวจไม่ถูกต้อง');
        if ($id !== null) {
            $matches = array_values(array_filter($rows, fn($r) => ($r['LAB_REQUEST_ID'] ?? '') === $id));
            if (count($matches) !== 1) return [];
            // HIV ต้องเก็บใบอื่นของคนเดียวกันไว้กันการจับผลวันเดียวกันซ้ำ
            $rows = $bc ? $matches : array_values(array_filter($rows, fn($r) => ($r['PATIENT_ID'] ?? '') === ($matches[0]['PATIENT_ID'] ?? '')));
        }
        if (!$rows) return [];
        return $bc ? self::bc($rows, $startDate, $endDate) : self::hiv($rows, $startDate, $endDate);
    }

    // ตรวจค่าที่เคยบันทึกไว้ด้วย เผื่ออัปเกรดจากรุ่นที่ยังไม่ตรวจรหัสซ้ำ
    public static function bcCodes(?array $settings = null): array
    {
        $settings ??= config_app_settings();
        $codes = static fn($value) => preg_split('/[,\s]+/', trim((string)$value), -1, PREG_SPLIT_NO_EMPTY);
        $seen = [];
        foreach ($codes($settings['lab']['hiv_codes']) as $code) $seen[(int)$code] = 'Anti-HIV';
        $items = [];
        foreach (LabValue::BC_ITEMS as $key => $name) {
            foreach ($codes($settings['bc']['code_' . $key]) as $code) {
                $other = $seen[(int)$code] ?? $name;
                if ($other !== $name) throw new LabValueError("รหัสแล็บซ้ำระหว่าง $other กับ $name กรุณาตรวจการตั้งค่า");
                $seen[(int)$code] = $name;
                $items[(int)$code] = $name;
            }
        }
        return $items;
    }

    private static function hiv(array $requests, string $startDate, string $endDate): array
    {
        self::bcCodes();
        $hivCodes = config_lab_codes('hiv');
        if (!$hivCodes) throw new LabValueError('กรุณาตั้งรหัสแล็บ Anti-HIV');
        $his = Database::his();
        // ผล HIS ทั้งช่วงวันที่ใน query เดียว เผื่อหัวท้ายให้ HivMatch หาวันสั่งที่ห่างจากวันส่งตรวจได้
        $days = NapSent::DAYS;
        $first = date('Y-m-d', strtotime("$startDate -$days days"));
        $lastOrder = date('Y-m-d', strtotime("$endDate +$days days"));
        $placeholders = implode(',', array_fill(0, count($hivCodes), '?'));

        $sql = "
            SELECT pt.cid, lh.hn, lh.order_date, lh.report_date, lo.lab_order_result, lo.lab_items_code, lo.lab_order_number,
                   (lh.confirm_report = 'Y' AND lo.confirm = 'Y') AS reported
            FROM lab_head lh
            INNER JOIN lab_order lo ON lo.lab_order_number = lh.lab_order_number
            INNER JOIN patient   pt ON pt.hn = lh.hn
            WHERE lh.order_date BETWEEN ? AND ?
              AND lo.lab_order_result IS NOT NULL
              AND lo.lab_items_code IN ($placeholders)
            ORDER BY lh.report_date, lo.lab_order_number, lo.lab_items_code, lo.lab_order_result
        ";

        $stmt = $his->prepare($sql);
        $stmt->execute([$first, $lastOrder, ...array_map(strval(...), $hivCodes)]);
        $hisRows = array_map(LabValue::reportedOnly(...), $stmt->fetchAll(PDO::FETCH_ASSOC));

        $registry = HivMatch::uniqueHns($his, array_column($requests, 'PATIENT_ID'));
        $rows = HivMatch::rows($hisRows, $requests, $registry);
        $sources = [];
        foreach ($hisRows as $result) $sources[trim((string)$result['cid'])][] = $result;
        foreach ($rows as &$row) {
            $row['HIS_VERSION'] = hash_hmac('sha256', serialize($sources[trim((string)($row['PATIENT_ID'] ?? ''))] ?? []), session_id());
        }
        unset($row);

        // ใบที่ส่งแล้ว: ผลและวันที่ตรวจที่ NAPPLUS มี ให้หน้าเว็บเทียบว่าแล็บแก้ผลใน HOSxP หลังส่งหรือไม่ ดึงไม่ได้ = ไม่มีคีย์ ไม่ขึ้นปุ่มแก้ไข
        if (array_any($rows, fn($r) => ($r['LAB_STATUS'] ?? '') === 'ตรวจ')) {
            try {
                $api = NapApi::fromConfig(timeout: 40);
                $last = date('Y-m-d', strtotime($endDate . ' +30 days'));
                $byId = [];
                // ใบที่ปีผิดต้องค้นด้วย เพราะเคยพบผลไม่ตรงกับ HOSxP ในใบกลุ่มนี้
                foreach ([[NapDate::toNap($first), NapDate::toNap($last)], ...NapDate::wrongYearRanges($last)] as [$from, $to]) {
                    $byId += array_column($api->getLabResult([
                        'HCODE_LAB'        => config_hcode_lab(),
                        'LAB_TYPE'         => LabType::AntiHiv->value,
                        'LAB_REQUEST_ID'   => '',
                        'RESULT_DATE_FROM' => $from,
                        'RESULT_DATE_TO'   => $to,
                        'LAB_STATUS'       => '1',
                    ])['LAB_RESULT'] ?? [], null, 'LAB_REQUEST_ID');
                }
                foreach ($rows as &$row) {
                    $nap = $byId[$row['LAB_REQUEST_ID']] ?? null;
                    if ($nap === null || ($row['LAB_STATUS'] ?? '') !== 'ตรวจ') continue;
                    $row['NAP_RESULT'] = LabValue::hivFromNap((array)($nap['TEST_RESULT'] ?? []));
                    $row['NAP_RESULT_DATE'] = (string)($nap['RESULT_DATE'] ?? '');
                    $row['NAP_REMARK'] = trim((string)($nap['REMARK_NODETECTED'] ?? ''), ' -');
                    // แก้ผลใช้วันที่ตรวจเดิม ถ้าปีผิดใช้วันที่ส่งตรวจแทน
                    $row['EDIT_DATE'] = NapDate::canSend($row['NAP_RESULT_DATE']) ? $row['NAP_RESULT_DATE'] : (string)($row['REQUEST_DATE'] ?? '');
                }
                unset($row);
            } catch (NapApiError $e) {
                error_log('hiv_requests: get_lab_result failed: ' . $e::class);
            }
        }
        return $rows;
    }

    // สร้างเงื่อนไขวันต่อ HN แล้วแยกผลตามลำดับใบ แม้ผู้ป่วยคนเดิมมีหลายวันส่งตรวจ
    public static function bcOrders(PDO $his, array $batch, array $codes, bool $hint = false): array
    {
        if (!$batch || !$codes) return [];
        $days = $hint ? 60 : NapSent::DAYS;
        $where = $args = $windows = [];
        foreach ($batch as $index => [$hn, $anchor]) {
            $from = date('Y-m-d', strtotime("$anchor -$days days"));
            $to = date('Y-m-d', strtotime("$anchor +$days days"));
            $windows[$hn][$index] = [$from, $to];
            $where[] = $hint ? '(lh.hn = ? AND lh.order_date BETWEEN ? AND ?)'
                : '(lh.hn = ? AND (lh.order_date BETWEEN ? AND ? OR lh.report_date BETWEEN ? AND ?))';
            array_push($args, $hn, $from, $to);
            if (!$hint) array_push($args, $from, $to);
        }
        $in = implode(',', array_fill(0, count($codes), '?'));
        $columns = $hint ? 'lh.hn, lh.order_date' : "lh.hn, lh.order_date, lh.report_date, lo.lab_order_number,
            lo.lab_items_code, lo.lab_order_result, (lh.confirm_report = 'Y' AND lo.confirm = 'Y') AS reported";
        $extra = $hint ? "AND TRIM(COALESCE(lo.lab_order_result, '')) <> ''" : '';
        $filter = implode(' OR ', $where);
        $stmt = $his->prepare("SELECT $columns FROM lab_head lh
            JOIN lab_order lo ON lo.lab_order_number = lh.lab_order_number
            WHERE lo.lab_items_code IN ($in) AND ($filter) $extra
            ORDER BY lh.report_date DESC NULLS LAST, lo.lab_order_number DESC, lo.lab_items_code");
        $stmt->execute([...$codes, ...$args]);
        $found = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $date = $row['order_date'];
            $reported = $row['report_date'] ?? '';
            foreach ($windows[$row['hn']] ?? [] as $index => [$from, $to]) {
                if (($date >= $from && $date <= $to) || ($reported >= $from && $reported <= $to)) {
                    $found[$index][] = $hint ? $row : LabValue::reportedOnly($row);
                }
            }
        }
        // เมื่อระยะห่างเท่ากันให้คงลำดับวันรายงานและเลขใบจาก SQL
        foreach ($found as $index => &$orders) {
            $day = strtotime($batch[$index][1]);
            $distance = static fn($row) => $row['order_date'] ? abs(strtotime($row['order_date']) - $day) : PHP_INT_MAX;
            usort($orders, static fn($a, $b) => $distance($a) <=> $distance($b));
        }
        return $found;
    }

    private static function bc(array $requests, string $startDate, string $endDate): array
    {
        $codes = array_map(strval(...), array_keys(self::bcCodes()));

        $byNap = [];
        $his = null;
        if ($codes) {
            try {
                $byNap = NapHnMap::hns(array_column($requests, 'PATIENT_ID'));
                $his = Database::his();
            } catch (Throwable) {
                error_log('bc_requests: อ่านทะเบียนไม่ได้');
            }
        }
        $targets = [];
        foreach ($requests as $index => &$request) {
            $request['HIS_LAB_ORDERS'] = [];
            $request['HN'] = $byNap[$request['PATIENT_ID'] ?? ''] ?? '';
            $anchor = NapDate::toIso((string)($request['REQUEST_DATE'] ?? ''));
            $problem = match (true) {
                !$codes => 'ยังไม่ได้ตั้งรหัสแล็บ BC',
                !$his => 'อ่านข้อมูล HOSxP ไม่สำเร็จ กรุณาค้นหาใหม่',
                $request['HN'] === '' => 'ยังจับคู่ HN ไม่ได้',
                !$anchor => 'วันที่ส่งตรวจไม่ถูกต้อง',
                default => null,
            };
            if ($problem) $request['MATCH_ERROR'] = $problem;
            else $targets[$index] = [$request['HN'], $anchor];
        }
        unset($request);

        foreach (array_chunk($targets, 50, true) as $batch) {
            try {
                $found = self::bcOrders($his, $batch, $codes);
            } catch (Throwable) {
                foreach ($batch as $index => $_) $requests[$index]['MATCH_ERROR'] = 'อ่านข้อมูล HOSxP ไม่สำเร็จ กรุณาค้นหาใหม่';
                error_log('bc_requests: อ่านผลไม่ได้');
                continue;
            }
            $missing = [];
            foreach ($batch as $index => $target) {
                $requests[$index]['HIS_LAB_ORDERS'] = $found[$index] ?? [];
                if (empty($found[$index]) && ($requests[$index]['LAB_STATUS'] ?? '') === 'รอตรวจ') $missing[$index] = $target;
            }
            if (!$missing) continue;
            // วันที่นอกช่วงใช้เตือนเท่านั้น ห้ามส่งผลจากการค้นครั้งนี้
            try {
                foreach (self::bcOrders($his, $missing, $codes, true) as $index => $orders) {
                    $requests[$index]['HIS_NEAREST_DATE'] = $orders[0]['order_date'];
                }
            } catch (Throwable) {
                error_log('bc_requests: ตรวจวันที่ใกล้เคียงไม่ได้');
            }
        }

        // ใบที่ส่งแล้ว: ผลที่ NAPPLUS มีอยู่ทีละรายการ (NAP_RESULTS) ให้หน้าเว็บแสดงวันที่ตรวจ ผลการพิจารณา สาเหตุ และหารายการที่ HOSxP มีผลแต่ยังไม่ได้ส่ง (ส่งเพิ่มได้ สปสช. ยืนยัน)
        // RESULT_DATE ที่ส่งคือวันที่สั่ง Lab ใน HOSxP (ห่างวันส่งตรวจได้ ±NapSent::DAYS วัน) ค้นเผื่อต้นช่วงเท่ากัน และท้าย 30 วันสำหรับผลที่โปรแกรมอื่นลงวันตรวจจริง
        // ดึงไม่ได้ ใบนั้นไม่มีคีย์นี้ หน้าเว็บจะไม่แสดงปุ่มส่งเพิ่ม
        if (array_any($requests, fn($r) => ($r['LAB_STATUS'] ?? '') === 'ตรวจ')) {
            try {
                $results = NapApi::fromConfig(timeout: 40)->getLabResult([
                    'HCODE_LAB'        => config_hcode_lab(),
                    'LAB_TYPE'         => LabType::BloodChemistry->value,
                    'LAB_REQUEST_ID'   => '',
                    'RESULT_DATE_FROM' => NapDate::toNap(date('Y-m-d', strtotime($startDate . ' -' . NapSent::DAYS . ' days'))),
                    'RESULT_DATE_TO'   => NapDate::toNap(date('Y-m-d', strtotime($endDate . ' +30 days'))),
                    'LAB_STATUS'       => '1',
                ]);
                $napResults = [];
                foreach ($results['LAB_RESULT'] ?? [] as $row) {
                    $napResults[(string)($row['LAB_REQUEST_ID'] ?? '')][] = $row;
                }
                foreach ($requests as &$request) {
                    $id = (string)($request['LAB_REQUEST_ID'] ?? '');
                    if (($request['LAB_STATUS'] ?? '') === 'ตรวจ' && isset($napResults[$id])) {
                        $request['NAP_RESULTS'] = $napResults[$id];
                    }
                }
                unset($request);
            } catch (NapApiError $e) {
                error_log('bc_requests: get_lab_result failed: ' . $e::class);
            }
        }
        return $requests;
    }
}
