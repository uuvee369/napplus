<?php
declare(strict_types=1);

namespace NapLab;

// จับคู่ใบส่งตรวจ HIV/PCR ของ NAP กับผลใน HOSxP ด้วย CID + วันที่สั่ง คืนทุกใบ ใบที่หาผลไม่เจอมีผลเป็น ''
final class HivMatch
{
    public static function rows(array $hisRows, array $requests, array $napResults): array
    {
        $his = [];
        foreach ($hisRows as $row) {
            $key = $row['cid'] . '_' . $row['order_date'];
            $his[$key] ??= ['hn' => (string)$row['hn'], 'order_date' => (string)$row['order_date'],
                'report_date' => (string)($row['report_date'] ?? ''), 'texts' => [], 'number' => ''];
            $value = trim((string)($row['lab_order_result'] ?? ''));
            if ($value === '') continue;
            if (is_numeric($value)) {
                $his[$key]['number'] = $value;
            } elseif (!array_any($his[$key]['texts'], fn($t) => strcasecmp($t, $value) === 0)) {
                $his[$key]['texts'][] = $value;
            }
        }

        $empty = ['hn' => '', 'order_date' => '', 'report_date' => '', 'lab_order_result' => '', 'lab_order_result_text' => ''];
        $out = [];
        foreach ($requests as $request) {
            $match = $his[($request['PATIENT_ID'] ?? '') . '_' . NapDate::toIso((string)($request['REQUEST_DATE'] ?? ''))] ?? null;
            $result = $empty;
            if ($match !== null) {
                // ผลข้อความต่างกันในวันเดียว ไม่เลือกให้ เพราะเลือกผิดคือส่งผล HIV ผิดเข้า สปสช. ให้แล็บแก้ใน HOSxP
                $text = implode(' / ', $match['texts']);
                $result = ['hn' => $match['hn'], 'order_date' => $match['order_date'], 'report_date' => $match['report_date'],
                    'lab_order_result' => $text !== '' ? $text : $match['number'], 'lab_order_result_text' => $text];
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
