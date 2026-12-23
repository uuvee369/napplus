<?php
declare(strict_types=1);

namespace NapLab;

// ค่าที่ส่งได้ของแต่ละใบ จำในเซสชันตอนค้นหา (hiv_requests, bc_requests) แล้วเทียบตอนส่ง (send_result)
// เพราะค่าที่หน้าเว็บส่งมาแก้ได้จากเบราว์เซอร์ เก็บแค่เลขที่ใบ วันที่ และผล ไม่เก็บชื่อ HN หรือเลขบัตร
final class SendCheck
{
    /** @param array $allowed [เลขที่ใบ => ผลของ hiv() หรือ bc()] */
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
            'dates'  => array_values(array_filter([$row['REQUEST_DATE'] ?? '', $row['EDIT_DATE'] ?? ''])),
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
        $values = [];
        foreach ($orders as $order) {
            $name  = $names[trim((string)$order['lab_items_code'])] ?? null;
            $value = trim((string)($order['lab_order_result'] ?? ''));
            if ($name !== null && $value !== '' && $value !== 'N/A') $values[$name] ??= [$value];
        }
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
