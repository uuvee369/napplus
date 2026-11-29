<?php
declare(strict_types=1);

namespace NapLab;

// ต่อไม่ได้ หมดเวลา หรือไม่ใช่ JSON (RESULT = "0" ไม่ใช่ error นี้ ให้อ่านจากผลเอง)
final class NapApiError extends \RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $httpCode = 0,
        public readonly string $rawResponse = '',
    ) {
        parent::__construct($message);
    }
}
