<?php
declare(strict_types=1);

namespace NapLab;

use PDO;

final class HosxpOrders
{
    // นับเฉพาะใบที่มีในผลค้นหาจริงและหยุดถ้าบันทึกประวัติไม่ได้
    public static function export(array $rows, array $ids, PDO $local, string $user, string $module): array
    {
        if (!$ids || !array_is_list($ids) || !array_all($ids, static fn($id) => is_string($id))) return [];
        $orders = array_column($rows, null, 'lab_order_number');
        $selected = [];
        foreach ($ids as $id) {
            if (!isset($orders[$id]) || isset($selected[$id])) return [];
            $selected[$id] = array_intersect_key($orders[$id], array_flip(['lab_order_number', 'hn', 'cid', 'ptname']));
        }
        if (!usage_log_action($local, $user, 'EXPORT_FULL', $module, null, count($selected))) return [];
        return array_values($selected);
    }

    // อ่านทีละรายการเพื่อรักษาคู่รหัส ชื่อ และผล แม้ใบเดียวมีหลายประเภท
    public static function read(PDO $his, array $codes, string $from, string $to, bool $summaryOnly = false): array
    {
        $in = implode(',', array_fill(0, count($codes), '?'));
        $details = $summaryOnly ? '' : ",
            CONCAT(pt.pname, pt.fname, ' ', pt.lname) AS ptname, pt.sex,
            CASE WHEN h.department = 'OPD' THEN v.age_y ELSE a.age_y END AS age,
            h.department AS type_opd_ipd, h.order_time, lp.lab_perform_status_name AS report_status,
            li.lab_items_name, lo.lab_order_result, (h.confirm_report = 'Y' AND lo.confirm = 'Y') AS reported";
        $joins = $summaryOnly ? '' : '
            LEFT JOIN vn_stat v ON v.vn = h.vn
            LEFT JOIN an_stat a ON a.an = h.vn
            LEFT JOIN lab_perform_status lp ON lp.lab_perform_status_id = h.lab_perform_status_id
            LEFT JOIN lab_items li ON li.lab_items_code = lo.lab_items_code';
        $stmt = $his->prepare("SELECT h.lab_order_number, h.hn, pt.cid, h.order_date, lo.lab_items_code $details
            FROM lab_head h JOIN lab_order lo ON lo.lab_order_number = h.lab_order_number
            LEFT JOIN patient pt ON pt.hn = h.hn $joins
            WHERE h.order_date BETWEEN ? AND ? AND lo.lab_items_code IN ($in)
            ORDER BY h.order_date DESC, h.order_time DESC, h.lab_order_number, lo.lab_items_code");
        $stmt->execute([$from, $to, ...$codes]);
        $stmt->setFetchMode(PDO::FETCH_ASSOC);
        return self::group($stmt);
    }

    public static function group(iterable $rows): array
    {
        $orders = [];
        foreach ($rows as $row) {
            $id = $row['lab_order_number'];
            $code = trim((string)$row['lab_items_code']);
            $name = trim((string)($row['lab_items_name'] ?? '')) ?: "รหัสแล็บ $code";
            if (array_key_exists('reported', $row)) {
                $row = LabValue::reportedOnly($row);
                $value = trim((string)$row['lab_order_result']);
                $orders[$id]['items'][] = ['code' => $code, 'name' => $name, 'value' => $value];
            }
            unset($row['lab_items_code'], $row['lab_items_name'], $row['lab_order_result']);
            $orders[$id]['fields'] ??= $row;
            $orders[$id]['codes'][$code] = true;
        }
        return array_map(static function ($order) {
            $row = $order['fields'];
            $row['matched_lab_codes'] = implode(',', array_keys($order['codes']));
            if (isset($order['items'])) $row['items'] = $order['items'];
            return $row;
        }, array_values($orders));
    }
}
