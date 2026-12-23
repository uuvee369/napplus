<?php
declare(strict_types=1);

namespace NapLab;

if (PHP_SAPI !== 'cli' || function_exists('curl_exec')) exit(2);

// โหลดในโปรเซสทดสอบแยกเท่านั้น ไม่มีการโหลดตัวเรียก API จริง
final class RequestSearch
{
    public static array $rows;
    public static function find(): array { return self::$rows; }
    public static function bcCodes(): array { return ['demo' => 'Hb']; }
}

final class NapApi
{
    public static array $calls = [];
    public static function fromConfig(): self { return new self(); }
    public function setLabResult(array $header, array $results): array
    {
        self::$calls[] = [$header, $results];
        return ['RESULT' => '1'];
    }
}

putenv('NAPPLUS_HCODE_LAB=DEMO');
require __DIR__ . '/fixture.php';
$case = $argv[1];
$type = str_starts_with($case, 'bc') ? LabType::BloodChemistry : LabType::AntiHiv;
$today = date('Y-m-d');
$date = NapDate::toNap($today);
$row = ['LAB_REQUEST_ID'=>'DEMO', 'REQUEST_DATE'=>$date, 'LAB_STATUS'=>'รอตรวจ', 'REQUEST_APPROVED_STATUS'=>'2'];
if ($type === LabType::AntiHiv) {
    $row += ['hn'=>'DEMO', 'lab_order_result'=>'Negative'];
} else {
    $row['HIS_LAB_ORDERS'] = [['lab_items_code'=>'demo', 'order_date'=>$today, 'lab_order_result'=>'8']];
}
if ($case === 'bc-empty') $row['HIS_LAB_ORDERS'] = [];
if ($case === 'bc-offline' || $case === 'ambiguous') $row['MATCH_ERROR'] = 'ทวนข้อมูลไม่ได้';
if ($case === 'rejected') $row['REQUEST_APPROVED_STATUS'] = '3';
if ($case === 'bc-number') $row['HIS_LAB_ORDERS'][0]['lab_order_result'] = '1,2';
$rows = RequestSearch::$rows = [$row];
SendCheck::capture($type, $rows, $today, $today);
if ($case === 'stale') RequestSearch::$rows[0]['lab_order_result'] = 'Positive';
if ($case === 'cancelled') RequestSearch::$rows[0]['LAB_STATUS'] = 'ไม่ตรวจ';
if ($case === 'withdrawn') $mock->exec('DELETE FROM settings_access');
if ($case === 'staff') $mock->exec("UPDATE settings_access SET role='staff'");
if ($case === 'sender-edit') $mock->exec("UPDATE settings_access SET role='sender'");
if ($case === 'disabled') $mock->exec("UPDATE officer SET officer_active='N'");
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['SCRIPT_FILENAME'] = __DIR__ . '/../public/api/send_result.php';
$_SESSION['_csrf_token'] = 'DEMO';
$_POST = [
    '_csrf_token' => $case === 'csrf' ? '' : 'DEMO',
    'version' => $rows[0]['SEND_VERSION'] ?? '',
    'operation' => $case === 'sender-edit' ? 'edit' : 'send',
    'LAB_TYPE' => $type->value, 'LAB_REQUEST_ID' => 'DEMO', 'REQUEST_DATE' => $date,
    'lab_order_result' => $case === 'altered' ? 'Positive' : 'Negative',
    'test_results' => $case === 'bc-ok' ? ['Hb'=>'8'] : [],
    'remark' => str_starts_with($case, 'bc-') && $case !== 'bc-ok' ? 'TEST_MARKER' : '',
];

ob_start();
register_shutdown_function(static function () use ($type, $date, $mock, $case): void {
    $response = json_decode(ob_get_clean(), true);
    $call = NapApi::$calls[0] ?? null;
    $fields = $call[1][0] ?? [];
    $expected = match ($case) {
        'bc-ok' => ['Hb' => '8'],
        'bc-empty' => '',
        default => ['result1' => 'Negative'],
    };
    $valid = $call && $fields['TEST_RESULT'] === $expected
        && $fields['IS_DETECTED'] === ($case === 'bc-empty' ? '2' : '1')
        && $call[0]['LAB_REQUEST_ID'] === 'DEMO' && $call[0]['LAB_TYPE'] === $type->value
        && $fields['RESULT_DATE'] === $date && $fields['HCODE_LAB'] === 'DEMO'
        && SendCheck::recall($type, 'DEMO') === null;
    $log = $mock->query('SELECT action_detail FROM system_usage_log')->fetchAll(\PDO::FETCH_COLUMN);
    echo json_encode([count(NapApi::$calls), $valid, (string)($response['RESULT'] ?? '0'),
        http_response_code() ?: 200, str_contains(implode(' ', $log), 'TEST_MARKER')]);
});
require $_SERVER['SCRIPT_FILENAME'];
