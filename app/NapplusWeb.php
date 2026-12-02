<?php
declare(strict_types=1);

namespace NapLab;

use DOMDocument;
use PDO;

// อ่านคู่เลข NAP <-> HN จากหน้าใบส่งตรวจในเว็บ NAPPLUS (ใบที่ รพ. ออกมี HN ปัจจุบัน หน้าลงทะเบียนอาจเป็น HN เก่า)
// ใช้ JSESSIONID ของผู้ใช้ อ่านอย่างเดียว ห้ามเก็บค่า session
final class NapplusWeb
{
    private const VIEW_URL = 'https://dmis.nhso.go.th/NAPPLUS/labRequest/viewLabRequest.do?actionName=load&lab_request_id=';

    // ใบ CD4/VL/BC ใน $days วันล่าสุดที่เลข NAP ยังไม่มีคู่ คืน [เลข NAP => เลขใบส่งตรวจ]
    public static function pendingRequests(PDO $local, int $days): array
    {
        $hcode = config_hcode();
        $to    = new \DateTimeImmutable('today');
        $from  = $to->modify('-' . max(1, $days) . ' days');
        $api   = NapApi::fromConfig(timeout: 90);

        $requestByNap = [];
        foreach ([LabType::Cd4, LabType::ViralLoad, LabType::BloodChemistry] as $type) {
            $response = $api->getLabRequest([
                'HCODE_REQUEST'     => $hcode,
                'HCODE_LAB'         => '',
                'LAB_TYPE'          => $type->value,
                'PATIENT_ID'        => '',
                'LAB_REQUEST_ID'    => '',
                'REQUEST_DATE_FROM' => NapDate::toNap($from->format('Y-m-d')),
                'REQUEST_DATE_TO'   => NapDate::toNap($to->format('Y-m-d')),
                'LAB_STATUS'        => '',
            ]);
            foreach ($response['LAB_REQUEST'] ?? [] as $request) {
                $napId = NapHnMap::normalize((string)($request['PATIENT_ID'] ?? ''));
                $reqId = trim((string)($request['LAB_REQUEST_ID'] ?? ''));
                if ($napId !== '' && $reqId !== '') {
                    $requestByNap[$napId] ??= $reqId;
                }
            }
        }

        $known = array_flip($local->query('SELECT nap_id FROM nap_hn_map')->fetchAll(PDO::FETCH_COLUMN));
        return array_diff_key($requestByNap, $known);
    }

    // null = ได้หน้าอื่น เช่น session หมดแล้วถูกส่งไปหน้าล็อกอิน
    public static function fetchPair(string $requestId, string $sessionId): ?array
    {
        $curl = curl_init(self::VIEW_URL . rawurlencode($requestId));
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIE         => 'JSESSIONID=' . preg_replace('/[^A-Za-z0-9._-]/', '', $sessionId),
        ]);
        $html = curl_exec($curl);
        if ($html === false || (int)curl_getinfo($curl, CURLINFO_HTTP_CODE) !== 200) {
            return null;
        }

        $doc = new DOMDocument();
        @$doc->loadHTML('<?xml encoding="UTF-8">' . $html);
        $cells = [];
        foreach ($doc->getElementsByTagName('td') as $td) {
            $cells[] = trim((string)preg_replace('/\s+/u', ' ', $td->textContent));
        }
        $valueAfter = static function (string $label) use ($cells): string {
            foreach ($cells as $i => $text) {
                if (str_starts_with($text, $label) && isset($cells[$i + 1])) {
                    return $cells[$i + 1];
                }
            }
            return '';
        };

        // ต้องเป็นหน้าใบส่งตรวจของเลขนี้จริง
        if ($valueAfter('เลขที่ใบส่งตรวจทางห้องปฏิบัติการ') !== $requestId) {
            return null;
        }
        return ['nap' => NapHnMap::normalize($valueAfter('เลขทะเบียนผู้ป่วย')), 'hn' => $valueAfter('HN')];
    }
}
