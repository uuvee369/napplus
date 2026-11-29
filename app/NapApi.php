<?php
declare(strict_types=1);

namespace NapLab;

// ทุกการเรียก NAPPLUS ผ่านคลาสนี้: POST + JSON, UserName/Password (Nap Key) ใน header, วันที่ พ.ศ. YYYYMMDD
final class NapApi
{
    public const BASE_URL = 'https://dmis.nhso.go.th/NAPPLUSLABAPI/api/';

    private const CONNECT_TIMEOUT = 10;

    public function __construct(
        private readonly string $username,
        private readonly string $password,
        private readonly int $timeout = 30,
    ) {
    }

    // บัญชีจาก NAPPLUS_USER / NAPPLUS_PASSWORD ใน .env
    public static function fromConfig(int $timeout = 30): self
    {
        return new self(
            username: napplus_config()['username'],
            password: napplus_config()['password'],
            timeout: $timeout,
        );
    }

    public function getLabRequest(array $header): array
    {
        return $this->post('get_lab_request', ['HEADER' => $header]);
    }

    public function getLabResult(array $header): array
    {
        return $this->post('get_lab_result', ['HEADER' => $header]);
    }

    // RESULT อาจเป็น "1" แม้มี LAB_RESULT_ERROR จึงตั้ง RESULT = "0" และรวมเหตุผลใน RESULT_MESSAGE
    public function setLabResult(array $header, array $labResults): array
    {
        $response = $this->post('set_lab_result', [
            'HEADER'     => $header,
            'LAB_RESULT' => $labResults,
        ]);

        $errors = $response['LAB_RESULT_ERROR'] ?? [];
        if (is_array($errors) && $errors !== []) {
            $messages = [];
            foreach ($errors as $item) {
                $messages[] = self::describeError($item);
            }
            $response['RESULT'] = '0';
            $response['RESULT_MESSAGE'] = implode(' | ', array_unique(array_filter($messages)))
                ?: 'NAP ปฏิเสธรายการ (LAB_RESULT_ERROR)';
        }

        return $response;
    }

    private function post(string $action, array $body): array
    {
        $curl = curl_init(self::BASE_URL . $action);
        curl_setopt_array($curl, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($body, JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER     => [
                'UserName: ' . $this->username,
                'Password: ' . $this->password,
                'Content-Type: application/json',
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_ENCODING       => '',
            CURLOPT_CONNECTTIMEOUT => self::CONNECT_TIMEOUT,
            CURLOPT_TIMEOUT        => $this->timeout,
            CURLOPT_SSL_VERIFYPEER => true,  // ตรวจใบรับรอง HTTPS เสมอ
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);

        $raw = curl_exec($curl);
        $httpCode = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);

        if ($raw === false) {
            throw new NapApiError('เชื่อมต่อ NAP ไม่ได้: ' . curl_error($curl), $httpCode);
        }

        // NAP ตอบ JSON กลับมาแม้เป็น error (เช่น HTTP 417 + RESULT "0") จึงอ่าน JSON ก่อนดู HTTP code
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            throw new NapApiError("NAP ตอบกลับไม่ใช่ JSON (HTTP $httpCode)", $httpCode, substr($raw, 0, 500));
        }

        return $data;
    }

    private static function describeError(mixed $item): string
    {
        if (is_string($item)) {
            return trim($item);
        }
        if (!is_array($item)) {
            return '';
        }

        $text = '';
        foreach (['ERROR_MESSAGE', 'RESULT_MESSAGE', 'MESSAGE', 'ERROR', 'REMARK'] as $key) {
            if (trim((string)($item[$key] ?? '')) !== '') {
                $text = trim((string)$item[$key]);
                break;
            }
        }
        if ($text === '') {
            $text = (string)json_encode($item, JSON_UNESCAPED_UNICODE);
        }

        $id = trim((string)($item['LAB_REQUEST_ID'] ?? ''));
        return $id !== '' ? "$id: $text" : $text;
    }
}
