<?php
declare(strict_types=1);

namespace NapLab;

// จับคู่ใบส่งตรวจ Anti-HIV ของ NAP กับผลใน HOSxP ด้วย CID + วันที่สั่ง คืนทุกใบ ใบที่หาผลไม่เจอมีผลเป็น ''
// วันตรงก่อน ไม่มีจึงใช้วันที่ใกล้ที่สุดไม่เกิน NapSent::DAYS วัน (ใบ NAP อาจออกหลังวันสั่งแล็บ)
// ไม่มีวันตรงและผลแต่ละวันต่างกัน: ไม่เดาผล HIV คืนทุกวันใน CHOICES ให้เจ้าหน้าที่เลือกในหน้าส่งผล (ผู้ใช้สั่ง 23 ธ.ค. 2569)
final class HivMatch
{
    public static function rows(array $hisRows, array $requests): array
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
        $choices = [];
        foreach ($requests as $i => $request) {
            $cid = (string)($request['PATIENT_ID'] ?? '');
            $date = NapDate::toIso((string)($request['REQUEST_DATE'] ?? ''));
            if (isset($his[$cid][$date]) && !isset($claimed[$cid][$date])) {
                $picked[$i] = $his[$cid][$date];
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
            ksort($gaps);
            asort($gaps); // ใกล้สุดก่อน ห่างเท่ากันวันเก่าก่อน
            $days = array_map(fn($d) => $his[$cid][$d], array_keys($gaps));
            $results = array_map(self::result(...), $days);
            if (count(array_unique(array_map(strtolower(...), $results))) === 1) {
                $picked[$i] = $days[0];
                $claimed[$cid][$days[0]['order_date']] = true;
            } elseif (array_any($results, fn($r) => array_any(LabValue::HIV_RESULTS, fn($ok) => strcasecmp($ok, $r) === 0))) {
                // ไม่กันวันไว้ให้ใบนี้ เพราะยังไม่รู้ว่าจะเลือกวันไหน หน้าเว็บกันวันที่ใบอื่นของคนเดียวกันใช้แล้ว
                $choices[$i] = array_map(fn($day, $r) => ['hn' => $day['hn'], 'order_date' => $day['order_date'], 'lab_order_result' => $r], $days, $results);
            } else {
                // ไม่มีวันไหนส่งได้ รวมข้อความทุกวันให้ขึ้น "ต้องแก้ผล"
                $picked[$i] = ['texts' => array_values(array_unique(array_filter($results, strlen(...)))), 'number' => ''] + $days[0];
            }
        }

        $empty = ['hn' => '', 'order_date' => '', 'report_date' => '', 'lab_order_result' => '', 'lab_order_result_text' => ''];
        $out = [];
        foreach ($requests as $i => $request) {
            $result = $empty;
            if (isset($picked[$i])) {
                $day = $picked[$i];
                $result = ['hn' => $day['hn'], 'order_date' => $day['order_date'], 'report_date' => $day['report_date'],
                    'lab_order_result' => self::result($day), 'lab_order_result_text' => implode(' / ', $day['texts'])];
            } elseif (isset($choices[$i])) {
                $result = ['hn' => $choices[$i][0]['hn'], 'CHOICES' => $choices[$i]] + $empty;
            }
            $out[] = array_merge($result, $request);
        }
        return $out;
    }

    // ผลข้อความต่างกันในวันเดียวรวมเป็น "A / B" ไม่เลือกให้ เพราะเลือกผิดคือส่งผล HIV ผิดเข้า สปสช. ให้แล็บแก้ใน HOSxP
    private static function result(array $day): string
    {
        return implode(' / ', $day['texts']) ?: $day['number'];
    }
}
