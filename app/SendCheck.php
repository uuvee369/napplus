<?php
declare(strict_types=1);

namespace NapLab;

// ค่าที่ส่งได้ของแต่ละใบ จำในเซสชันตอนค้นหา (hiv_requests, bc_requests) แล้วเทียบตอนส่ง (send_result)
// เพราะค่าที่หน้าเว็บส่งมาแก้ได้จากเบราว์เซอร์ เก็บแค่เลขที่ใบ วันที่ และผล ไม่เก็บชื่อ HN หรือเลขบัตร
final class SendCheck
{
    private const LIFETIME = 900;

    private static function version(array $row): string
    {
        $_SESSION['check_key'] ??= random_bytes(32);
        unset($row['SEND_VERSION'], $row['DATES']);
        return hash_hmac('sha256', serialize([$_SESSION['user_id'], config_hcode_lab(), $row]), $_SESSION['check_key']);
    }

    private static function rejected(array $row): bool
    {
        $approval = strtoupper(trim((string)($row['REQUEST_APPROVED_STATUS'] ?? '')));
        return in_array($approval, ['3', 'N', 'ไม่อนุมัติ'], true);
    }

    public static function capture(LabType $type, array &$rows, string $from, string $to): void
    {
        $allowed = [];
        $now = time();
        foreach ($_SESSION['send_check'][$type->value] ?? [] as $id => $old) {
            if (($old['expires'] ?? 0) <= $now || ($old['from'] === $from && $old['to'] === $to)) {
                unset($_SESSION['send_check'][$type->value][$id]);
            }
        }
        foreach ($rows as &$row) {
            unset($row['SEND_VERSION'], $row['DATES']);
            $id = (string)($row['LAB_REQUEST_ID'] ?? '');
            $allowed[$id] = null;
            if ($id === '' || self::rejected($row) || isset($row['MATCH_ERROR']) || !in_array($row['LAB_STATUS'] ?? '', ['ตรวจ', 'รอตรวจ'], true)) continue;
            $version = self::version($row);
            $row['SEND_VERSION'] = $version;
            $row['DATES'] = (object)self::dates($type, $row);
            $allowed[$id] = ['from' => $from, 'to' => $to, 'version' => $version, 'expires' => $now + self::LIFETIME];
        }
        self::remember($type, $allowed);
    }

    public static function current(LabType $type, string $id, string $version, callable $read): array
    {
        $stored = self::recall($type, $id);
        $error = 'ข้อมูลหมดอายุหรือเปลี่ยนแปลง กรุณาค้นหาและตรวจสอบใหม่';
        if (($stored['expires'] ?? 0) <= time() || !hash_equals($stored['version'], $version)) {
            throw new LabValueError($error);
        }
        $rows = $read($type, $stored['from'], $stored['to'], $id);
        $row = array_find($rows, fn($r) => ($r['LAB_REQUEST_ID'] ?? '') === $id);
        if (!$row || !hash_equals($version, self::version($row)) || time() >= $stored['expires']) {
            unset($_SESSION['send_check'][$type->value][$id]);
            throw new LabValueError($error);
        }
        return $row;
    }

    /**
     * วันที่ตรวจที่ผู้ส่งเลือกได้ในแถว มีแต่วันที่ของใบนี้ ไม่รับวันที่พิมพ์เอง (NAPPLUS รับวันที่ผิดปีโดยไม่เตือน)
     * @return array [วันที่แบบ NAP => ป้ายกำกับ]
     */
    public static function dates(LabType $type, array $row): array
    {
        $request = (string)($row['REQUEST_DATE'] ?? '');
        $sent = ($row['LAB_STATUS'] ?? '') === 'ตรวจ';
        if ($type === LabType::AntiHiv) {
            $old = [(string)($row['NAP_RESULT_DATE'] ?? '')];
            $match = array_find($sent ? $row['CHOICES'] ?? [] : [], fn($c) => strcasecmp($c['lab_order_result'], $row['NAP_RESULT'] ?? '') === 0);
            $order = NapDate::toNap((string)($match['order_date'] ?? $row['order_date'] ?? ''));
            // NAPPLUS เคยปฏิเสธวันที่ตรวจที่มาก่อนวันที่ส่งตรวจ (docs/nap-flow.md)
            if ($order < $request) $order = '';
        } else {
            $old = array_values(array_unique(array_column($row['NAP_RESULTS'] ?? [], 'RESULT_DATE')));
            $order = NapDate::toNap((string)($row['HIS_LAB_ORDERS'][0]['order_date'] ?? ''));
        }
        // ส่งแล้วแต่ไม่รู้วันเดิม หรือแต่ละรายการคนละวัน: ส่งทับทั้งใบไม่ได้
        if ($sent && (count($old) !== 1 || $old[0] === '')) return [];
        $dates = [];
        foreach (['ส่งตรวจ' => $request, 'สั่งแล็บ' => $order, 'เดิม' => $sent ? (string)$old[0] : ''] as $label => $date) {
            if (NapDate::canSend($date)) $dates[$date] ??= $label;
        }
        return $dates;
    }

    // ตรวจที่มาของค่าและวันที่ตามชนิดงาน แม้ค่าเก่าและค่าใหม่ต่างก็อยู่ในใบเดียวกัน
    public static function operation(LabType $type, array $row, string $mode, string $date, array $results, array $codes = [], string $remark = ''): void
    {
        $hiv = $type === LabType::AntiHiv;
        $sent = ($row['LAB_STATUS'] ?? '') === 'ตรวจ';
        $error = 'สถานะใบหรือรายการที่ส่งไม่ตรงกับงาน กรุณาค้นหาใหม่';
        if (self::rejected($row) || isset($row['MATCH_ERROR']) || !in_array($mode, $sent ? ['more', 'edit', 'remark'] : ['send'], true)) {
            throw new LabValueError($error);
        }
        $allowed = $hiv ? self::hiv($row) : self::bc($row, $codes);
        self::verify($allowed, $date, $results);
        $target = $row['REQUEST_DATE'];
        if ($hiv) {
            if ($mode === 'more') throw new LabValueError($error);
            if ($sent) $target = $row['EDIT_DATE'] ?? '';
            $prior = $row['NAP_RESULT'] ?? '';
            $his = self::hiv(array_diff_key($row, ['NAP_RESULT' => true]));
            if ($mode === 'remark') {
                if ($results !== ($prior === '' ? [] : ['HIV' => $prior])) throw new LabValueError($error);
            } else {
                self::verify($his, $date, $results);
                if ($sent && (!$results || strcasecmp($prior, $results['HIV']) === 0)) throw new LabValueError($error);
            }
        } else {
            $his = self::bc(array_diff_key($row, ['NAP_RESULTS' => true]), $codes)['values'] ?? [];
            $old = [];
            if ($sent) {
                if ($mode === 'more' && $remark !== self::bcRemark($row)) throw new LabValueError($error);
                $dates = array_unique(array_column($row['NAP_RESULTS'] ?? [], 'RESULT_DATE'));
                if (count($dates) !== 1) throw new LabValueError($error);
                $target = reset($dates);
                foreach ($row['NAP_RESULTS'] as $item) {
                    $name = LabValue::bcItemFromNap((string)($item['LAB_ITEM'] ?? ''));
                    $v = trim((string)($item['TEST_RESULT']['result1'] ?? ''));
                    if ($v === '') continue;
                    if (!$name || isset($old[$name])) throw new LabValueError($error);
                    $old[$name] = $v;
                }
            } elseif (!empty($row['HIS_LAB_ORDERS'][0]['order_date'])) {
                $target = NapDate::toNap($row['HIS_LAB_ORDERS'][0]['order_date']);
            }
            if ($mode === 'remark' && array_diff_assoc($old, $results)) throw new LabValueError($error);
            if (in_array($mode, ['more', 'edit'], true) && !$results) throw new LabValueError($error);
            foreach ($results as $key => $value) {
                if ($mode === 'remark' && isset($old[$key])) continue;
                if (($mode === 'edit') !== isset($old[$key]) || (string)$value !== ($his[$key][0] ?? null)) {
                    throw new LabValueError($error);
                }
            }
        }
        // ส่งเพิ่มและแก้ผลของ BC ส่งเฉพาะบางรายการ ต้องใช้วันเดิม ไม่งั้นใบเดียวจะมีหลายวัน
        $canPick = $hiv || in_array($mode, ['send', 'remark'], true);
        if ($target !== $date && !($canPick && isset(self::dates($type, $row)[$date]))) throw new LabValueError($error);
    }

    /** @param array $allowed [เลขที่ใบ => รุ่นข้อมูล หรือ null เมื่อส่งไม่ได้] */
    public static function remember(LabType $type, array $allowed): void
    {
        // รวมกับของเดิม: เปิดสองแท็บค้นคนละช่วงแล้วยังส่งได้ทั้งสองแท็บ
        $_SESSION['send_check'][$type->value] = $allowed + ($_SESSION['send_check'][$type->value] ?? []);
    }

    public static function recall(LabType $type, string $requestId): ?array
    {
        return $_SESSION['send_check'][$type->value][$requestId] ?? null;
    }

    /** แถวจาก api/hiv_requests.php */
    public static function hiv(array $row): array
    {
        $values = [trim((string)($row['lab_order_result'] ?? '')), $row['NAP_RESULT'] ?? '', ...array_column($row['CHOICES'] ?? [], 'lab_order_result')];
        return [
            'dates'  => array_values(array_filter([$row['REQUEST_DATE'] ?? '', $row['EDIT_DATE'] ?? '', ...array_map(strval(...), array_keys(self::dates(LabType::AntiHiv, $row)))])),
            'values' => ['HIV' => array_values(array_filter($values, static fn($v) => !in_array(strtoupper($v), ['', '-', 'N/A'], true)))],
        ];
    }

    /**
     * ใบจาก api/bc_requests.php เลือกผลแบบเดียวกับ bc_send.js: ผลแรกที่มีค่าของแต่ละรายการ
     * @param array $names [รหัสแล็บใน HOSxP => ชื่อรายการใน LabValue::BC_ITEMS]
     */
    public static function bc(array $request, array $names): ?array
    {
        if (isset($request['MATCH_ERROR']) || ($request['LAB_STATUS'] ?? '') === 'ไม่ตรวจ') return null;
        $orders = $request['HIS_LAB_ORDERS'] ?? [];
        $dates  = [(string)($request['REQUEST_DATE'] ?? '')];
        if (!empty($orders[0]['order_date'])) $dates[] = NapDate::toNap((string)$orders[0]['order_date']);
        $values = self::bcHisValues($orders, $names);
        // ตัวเลขกำกวมหรือมีหน่วยต้องตรวจต้นทาง แม้ผู้ใช้จะกรอกสาเหตุ
        foreach ($values as [$value]) {
            if (preg_match('/[0-9]/', $value) && LabValue::number($value) === null) return null;
        }
        foreach ($request['NAP_RESULTS'] ?? [] as $row) {
            $dates[] = (string)($row['RESULT_DATE'] ?? '');
            $name    = LabValue::bcItemFromNap((string)($row['LAB_ITEM'] ?? ''));
            $value   = trim((string)($row['TEST_RESULT']['result1'] ?? ''));
            if ($name !== null && $value !== '') $values[$name][] = $value;
        }
        return ['dates' => array_values(array_unique(array_filter($dates))), 'values' => $values];
    }

    // รายการเรียงตามวันใกล้สุด เลือกค่าแรกที่มีข้อมูลเพียงครั้งเดียวต่อรายการ
    private static function bcHisValues(array $orders, array $names): array
    {
        $values = [];
        foreach ($orders as $order) {
            $name = $names[trim((string)$order['lab_items_code'])] ?? null;
            $value = trim((string)($order['lab_order_result'] ?? ''));
            if ($name !== null && $value !== '' && $value !== 'N/A') $values[$name] ??= [$value];
        }
        return $values;
    }

    public static function hivView(array $row): array
    {
        $view = array_intersect_key($row, array_flip([
            'SEND_VERSION', 'DATES', 'LAB_TYPE', 'LAB_REQUEST_ID', 'REQUEST_DATE', 'LAB_STATUS',
            'PATIENT_ID', 'PATIENT_RIGHT', 'REQUEST_APPROVED_STATUS', 'REQUEST_APPROVED_REMARK',
            'MATCH_ERROR', 'hn', 'order_date', 'lab_order_result', 'lab_order_result_text',
            'NAP_RESULT', 'NAP_RESULT_DATE', 'NAP_REMARK', 'EDIT_DATE',
        ]));
        foreach ($row['CHOICES'] ?? [] as $choice) {
            $view['CHOICES'][] = array_intersect_key($choice, ['order_date' => true, 'lab_order_result' => true]);
        }
        return $view;
    }

    // สาเหตุอาจซ้ำทุกผลของใบ ให้หน้าเว็บกับตัวตรวจสิทธิ์ใช้ข้อความเดียวกัน
    private static function bcRemark(array $row): string
    {
        $remarks = [];
        foreach ($row['NAP_RESULTS'] ?? [] as $item) {
            $remark = trim((string)($item['REMARK_NODETECTED'] ?? ''));
            if ($remark !== '' && $remark !== '-') $remarks[] = $remark;
        }
        return implode(', ', array_unique($remarks));
    }

    public static function bcView(array $row, array $names): array
    {
        $orders = $row['HIS_LAB_ORDERS'] ?? [];
        $his = self::bcHisValues($orders, $names);
        $view = array_intersect_key($row, array_flip([
            'SEND_VERSION', 'DATES', 'PATIENT_ID', 'LAB_REQUEST_ID', 'REQUEST_DATE', 'LAB_STATUS',
            'MATCH_ERROR', 'PATIENT_RIGHT', 'REQUEST_APPROVED_STATUS', 'REQUEST_APPROVED_REMARK',
            'HCODE_REQUEST', 'HCODE_LAB', 'HN', 'HIS_NEAREST_DATE',
        ]));
        $view['ORDER_DATE'] = $orders[0]['order_date'] ?? '';
        foreach (LabValue::BC_ITEMS as $key => $name) {
            $view['BC_VALUES'][$key] = $his[$name][0] ?? 'N/A';
        }
        if (!isset($view['MATCH_ERROR']) && ($row['LAB_STATUS'] ?? '') !== 'ไม่ตรวจ' && self::bc($row, $names) === null) {
            $view['MATCH_ERROR'] = 'รูปแบบตัวเลขไม่ถูกต้อง กรุณาตรวจผลใน HOSxP';
            unset($view['SEND_VERSION']);
        }
        $view['NAP_REMARK'] = self::bcRemark($row);
        $view['NAP_VALUES'] = empty($row['NAP_RESULTS']) ? null : [];
        foreach ($row['NAP_RESULTS'] ?? [] as $result) {
            $view['NAP_RESULTS'][] = array_intersect_key($result, array_flip(['RESULT_DATE', 'IS_DETECTED']));
            $name = LabValue::bcItemFromNap((string)($result['LAB_ITEM'] ?? ''));
            $value = trim((string)($result['TEST_RESULT']['result1'] ?? ''));
            if ($name && $value !== '') $view['NAP_VALUES'][$name] = $value;
        }
        return $view;
    }

    /** @param array $results [ชื่อรายการ => ค่า] ที่หน้าเว็บส่งมา ว่าง = ตรวจไม่ได้ */
    public static function verify(?array $allowed, string $date, array $results): void
    {
        $again = 'ยังไม่ได้ส่ง กรุณาค้นหาใหม่แล้วลองอีกครั้ง';
        if ($allowed === null) {
            throw new LabValueError("ไม่พบใบนี้ในรายการที่ค้นหาไว้ $again");
        }
        if (!in_array($date, $allowed['dates'], true)) {
            throw new LabValueError("วันที่ตรวจไม่ตรงกับข้อมูลของใบนี้ $again");
        }
        $same = static fn(string $a, string $b): bool => strcasecmp(LabValue::number($a) ?? trim($a), LabValue::number($b) ?? trim($b)) === 0;
        foreach ($results as $name => $value) {
            if (!array_any($allowed['values'][$name] ?? [], static fn($v) => $same((string)$v, (string)$value))) {
                throw new LabValueError("ค่า $name \"$value\" ไม่ตรงกับผลใน HOSxP $again");
            }
        }
        // HIV มีข้อความใดก็ห้ามส่งเป็นตรวจไม่ได้ (อาจเป็นผลที่พิมพ์ไม่ตรงคำ) ส่วน BC ข้อความอย่าง "CBC Clot" คือตรวจไม่ได้จริง
        $hasResult = static fn($list, $name): bool => array_any($list, static fn($v) => $name === 'HIV' || $v === LabValue::NOT_REPORTED || LabValue::number((string)$v) !== null);
        if ($results === [] && array_any($allowed['values'], $hasResult)) {
            throw new LabValueError("ใบนี้มีผลใน HOSxP แล้ว ห้ามส่งเป็น \"ตรวจไม่ได้\" $again");
        }
    }
}
