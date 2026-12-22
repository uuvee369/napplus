<?php
declare(strict_types=1);

namespace NapLab;

// จับคู่ใบส่งตรวจ Anti-HIV ของ NAP กับผลใน HOSxP ด้วย CID + วันที่สั่ง คืนทุกใบ ใบที่หาผลไม่เจอมีผลเป็น ''
// วันตรงก่อน ไม่มีจึงใช้วันที่ใกล้ที่สุดไม่เกิน NapSent::DAYS วัน (ใบ NAP อาจออกหลังวันสั่งแล็บ)
final class HivMatch
{
    public static function rows(array $hisRows, array $requests, array $napResults): array
    {
        $his = []; // [cid => [order_date => ผล]]
        foreach ($hisRows as $row) {
            $day = &$his[(string)$row['cid']][(string)$row['order_date']];
            $day ??= ['hn' => (string)$row['hn'], 'order_date' => (string)$row['order_date'],
                'report_date' => (string)($row['report_date'] ?? ''), 'texts' => [], 'number' => ''];
            $value = trim((string)($row['lab_order_result'] ?? ''));
            if ($value === '') { unset($day); continue; }
            if (is_numeric($value)) {
                $day['number'] = $value;
            } elseif (!array_any($day['texts'], fn($t) => strcasecmp($t, $value) === 0)) {
                $day['texts'][] = $value;
            }
            unset($day);
        }

        // ใบสั่งหนึ่งวันใช้กับใบ NAP ได้ใบเดียว: ส่งผลครั้งเดียวให้สองใบคือผลผิดใบหนึ่ง จับวันตรงให้ครบก่อนแล้วค่อยหาวันใกล้
        $picked = [];
        $claimed = [];
        foreach ($requests as $i => $request) {
            $cid = (string)($request['PATIENT_ID'] ?? '');
            $date = NapDate::toIso((string)($request['REQUEST_DATE'] ?? ''));
            if (isset($his[$cid][$date]) && !isset($claimed[$cid][$date])) {
                $picked[$i] = [$his[$cid][$date]];
                $claimed[$cid][$date] = true;
            }
        }
        foreach ($requests as $i => $request) {
            if (isset($picked[$i])) continue;
            $cid = (string)($request['PATIENT_ID'] ?? '');
            $want = \DateTimeImmutable::createFromFormat('!Y-m-d', NapDate::toIso((string)($request['REQUEST_DATE'] ?? '')));
            if ($want === false) continue;
            $gaps = [];
            foreach ($his[$cid] ?? [] as $date => $day) {
                $got = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
                if ($got !== false && !isset($claimed[$cid][$date]) && ($gap = $want->diff($got)->days) <= NapSent::DAYS) $gaps[$date] = $gap;
            }
            if ($gaps === []) continue;
            // ห่างเท่ากันหลายวัน: รวมผลทุกวันนั้น ผลต่างกันจะเป็น "ต้องแก้ผล" ไม่เลือกให้
            $dates = array_keys($gaps, min($gaps), true);
            sort($dates);
            $picked[$i] = array_map(fn($d) => $his[$cid][$d], $dates);
            foreach ($dates as $d) $claimed[$cid][$d] = true;
        }

        $empty = ['hn' => '', 'order_date' => '', 'report_date' => '', 'lab_order_result' => '', 'lab_order_result_text' => ''];
        $out = [];
        foreach ($requests as $i => $request) {
            $result = $empty;
            if (isset($picked[$i])) {
                // ผลข้อความต่างกัน ไม่เลือกให้ เพราะเลือกผิดคือส่งผล HIV ผิดเข้า สปสช. ให้แล็บแก้ใน HOSxP
                $texts = [];
                foreach ($picked[$i] as $day) {
                    foreach ($day['texts'] as $t) {
                        if (!array_any($texts, fn($x) => strcasecmp($x, $t) === 0)) $texts[] = $t;
                    }
                }
                $first = $picked[$i][0];
                $text = implode(' / ', $texts);
                $result = ['hn' => $first['hn'], 'order_date' => $first['order_date'], 'report_date' => $first['report_date'],
                    'lab_order_result' => $text !== '' ? $text : end($picked[$i])['number'], 'lab_order_result_text' => $text];
            }
            $nap = $napResults[(string)($request['LAB_REQUEST_ID'] ?? '')] ?? [];
            $out[] = array_merge($result, $request, [
                'REMARK_NODETECTED' => (string)($nap['REMARK_NODETECTED'] ?? ''),
                'ERROR_MESSAGE'     => (string)($nap['ERROR_MESSAGE'] ?? ''),
            ]);
        }
        return $out;
    }
}
