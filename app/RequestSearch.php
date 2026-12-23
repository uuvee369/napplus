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

    private static function bc(array $requests, string $startDate, string $endDate): array
    {
        $codes = array_map(strval(...), array_keys(self::bcCodes()));

        // หา HN จากเลข NAP แล้วอ่านผลใน HOSxP ช่วง ±NapSent::DAYS วันจากวันส่งตรวจ (ใบละหนึ่งคำสั่ง SELECT)
        // เรียงผลที่สั่งใกล้วันส่งตรวจที่สุดขึ้นก่อน ใบที่ยังไม่รายงาน (report_date ว่าง) ไว้ท้าย เพราะหน้าเว็บใช้วันที่จากแถวแรก และใช้ผลแรกที่มีค่าของแต่ละรายการ
        $stmt = null;
        if ($codes !== []) {
            try {
                $stmt = Database::his()->prepare("
                    SELECT lh.hn, lh.order_date, lh.report_date, lo.lab_order_number, lo.lab_items_code, lo.lab_items_name_ref,
                           lo.lab_order_result,
                           (lh.confirm_report = 'Y' AND lo.confirm = 'Y') AS reported
                      FROM lab_head lh
                      INNER JOIN lab_order lo ON lo.lab_order_number = lh.lab_order_number
                     WHERE lh.hn = ?
                       AND ((lh.order_date BETWEEN ? AND ?) OR (lh.report_date BETWEEN ? AND ?))
                       AND lo.lab_items_code IN (" . implode(',', array_fill(0, count($codes), '?')) . ")
                     ORDER BY ABS(lh.order_date - CAST(? AS date)), lh.report_date DESC NULLS LAST, lo.lab_order_number DESC
                ");
            } catch (Throwable $e) {
                error_log('bc_requests: HIS unavailable: ' . $e::class);
            }
        }

        foreach ($requests as &$request) {
            $request['HIS_LAB_ORDERS'] = [];
            $request['HN'] = '';
            $request['MATCH_ERROR'] = $codes === [] ? 'ยังไม่ได้ตั้งรหัสแล็บ BC' : 'อ่านข้อมูล HOSxP ไม่สำเร็จ กรุณาค้นหาใหม่';
            if (!$stmt) continue;
            try {
                $hn = NapHnMap::hn((string)($request['PATIENT_ID'] ?? ''));
            } catch (Throwable) {
                error_log('bc_requests: HN lookup failed');
                continue;
            }
            if ($hn === null) {
                $request['MATCH_ERROR'] = 'ยังจับคู่ HN ไม่ได้';
                continue;
            }
            $request['HN'] = $hn;
            $anchor = NapDate::toIso((string)($request['REQUEST_DATE'] ?? ''));
            if (!$anchor) {
                $request['MATCH_ERROR'] = 'วันที่ส่งตรวจไม่ถูกต้อง';
                continue;
            }
            $from   = date('Y-m-d', strtotime($anchor . ' -' . NapSent::DAYS . ' days'));
            $to     = date('Y-m-d', strtotime($anchor . ' +' . NapSent::DAYS . ' days'));
            try {
                $stmt->execute([$hn, $from, $to, $from, $to, ...$codes, $anchor]);
                $request['HIS_LAB_ORDERS'] = array_map(LabValue::reportedOnly(...), $stmt->fetchAll(PDO::FETCH_ASSOC));
                unset($request['MATCH_ERROR']);
            } catch (Throwable $e) {
                error_log('bc_requests: HIS lookup failed');
            }
        }
        unset($request);

        // ใบที่ยังไม่ส่งแต่ไม่พบผลในช่วง ±NapSent::DAYS วัน: หาผลที่ใกล้ที่สุดในช่วง ±60 วัน (HIS_NEAREST_DATE) ให้หน้าเว็บเตือนว่าวันที่ในใบอาจผิด
        // ใช้แค่เตือน ไม่นำผลนี้ไปส่ง เพราะอาจเป็นผลของคนละครั้ง
        if ($stmt) {
            try {
                $near = Database::his()->prepare("
                    SELECT lh.order_date
                      FROM lab_head lh
                      INNER JOIN lab_order lo ON lo.lab_order_number = lh.lab_order_number
                     WHERE lh.hn = ? AND lh.order_date BETWEEN ? AND ?
                       AND lo.lab_items_code IN (" . implode(',', array_fill(0, count($codes), '?')) . ")
                       AND TRIM(COALESCE(lo.lab_order_result, '')) <> ''
                     ORDER BY ABS(lh.order_date - CAST(? AS date))
                     LIMIT 1
                ");
                foreach ($requests as &$request) {
                    $status = (string)($request['LAB_STATUS'] ?? '');
                    if (isset($request['MATCH_ERROR']) || $request['HIS_LAB_ORDERS'] !== [] || $status === 'ตรวจ' || $status === 'ไม่ตรวจ') continue;
                    $hn = $request['HN'];
                    $anchor = NapDate::toIso((string)($request['REQUEST_DATE'] ?? ''));
                    if ($hn === null || !$anchor) continue;
                    $near->execute([$hn, date('Y-m-d', strtotime($anchor . ' -60 days')), date('Y-m-d', strtotime($anchor . ' +60 days')), ...$codes, $anchor]);
                    $date = $near->fetchColumn();
                    if ($date) $request['HIS_NEAREST_DATE'] = $date;
                }
                unset($request);
            } catch (Throwable $e) {
                error_log('bc_requests: nearest HIS lookup failed: ' . $e::class);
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
