<?php
declare(strict_types=1);
namespace Tingfeng;

use InvalidArgumentException;
use RuntimeException;

final class ApiError extends RuntimeException {}

final class Client
{
    public const MIN_INCOME_USD = "min_income_usd";
    public const MIN_EXPENSE_USD = "min_expense_usd";
    public const AMOUNT_USD = "amount_usd";
    public const TRANSACTION_NORMAL = 'normal';
    public const TRANSACTION_INTERNAL = 'internal';

    private string $origin;
    public function __construct(string $baseUrl, private string $keyId, private string $secret)
    {
        self::id($keyId);
        if ($secret === '' || !preg_match('~^(?:https://[A-Za-z0-9.-]+|http://127\.0\.0\.1)(?::[0-9]{1,5})?/?$~D', $baseUrl)) {
            throw new InvalidArgumentException('请检查服务地址及密钥');
        }
        $this->origin = rtrim($baseUrl, '/');
    }

    private static function id(string $id): string
    {
        if (!preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $id)) throw new InvalidArgumentException('编号无效');
        return $id;
    }

    private function request(string $method, string $path, ?array $data = null): array
    {
        $target = '/api/v1/'.$path;
        $body = $data === null ? '' : json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $ts = (string)time();
        $nonce = bin2hex(random_bytes(16));
        $text = implode("\n", ['TINGFENG-API-V1', $this->keyId, $ts, $nonce, $method, $target, hash('sha256', $body)]);
        $ch = curl_init($this->origin.$target);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 10, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json', 'X-Tingfeng-Key-Id: '.$this->keyId,
                'X-Tingfeng-Nonce: '.$nonce, 'X-Tingfeng-Timestamp: '.$ts,
                'X-Tingfeng-Signature: '.hash_hmac('sha256', $text, $this->secret)
            ],
        ]);
        if ($data !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        $raw = curl_exec($ch);
        if ($raw === false) throw new RuntimeException(curl_error($ch));
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $result = json_decode($raw, true, 512, JSON_BIGINT_AS_STRING);
        if ($status < 200 || $status >= 300 || !is_array($result['data'] ?? null)) {
            throw new ApiError($result['message'] ?? '请求失败或响应格式错误', $status);
        }
        return $result['data'];
    }

    public function app(): array { return $this->request('GET', 'app'); }
    public function events(): array { return $this->request('GET', 'events'); }
    public function addresses(int $limit = 25, string $afterId = ''): array
    {
        if ($limit < 1 || $limit > 100) throw new InvalidArgumentException('limit 应为 1–100');
        return $this->request('GET', 'addresses?limit='.$limit.($afterId === '' ? '' : '&after_id='.self::id($afterId)));
    }
    public function address(string $id): array { return $this->request('GET', 'addresses/'.self::id($id)); }
    public function batchCreateAddresses(array $items): array
    {
        return $this->batchAddresses('create', $items);
    }
    public function batchUpdateAddresses(array $items): array
    {
        return $this->batchAddresses('update', $items);
    }
    public function batchDeleteAddresses(array $items): array
    {
        return $this->batchAddresses('delete', $items);
    }
    public function batchQueryAddresses(array $items): array
    {
        return $this->batchAddresses('query', $items);
    }
    public function batchAddresses(string $action, array $items): array
    {
        return $this->request('POST', 'addresses/batch', ['action'=>$action, 'items'=>$items]);
    }
    public function createAddress(array|string $data): array
    {
        return $this->request('POST', 'addresses', is_string($data) ? ['address'=>$data] : $data);
    }
    public function updateAddress(string $id, array $data): array { return $this->request('PATCH', 'addresses/'.self::id($id), $data); }
    public function deleteAddress(string $id, array $data = []): array { return $this->request('DELETE', 'addresses/'.self::id($id), $data === [] ? null : $data); }

    /** $body 必须是 php://input 的原始内容。 */
    public static function verifyWebhook(string $keyId, string $secret, array $headers, string $body): array
    {
        $h = array_change_key_case($headers, CASE_LOWER);
        $ts = $h['x-tingfeng-timestamp'] ?? '';
        $nonce = $h['x-tingfeng-nonce'] ?? '';
        if ($secret === '' || self::id($keyId) !== ($h['x-tingfeng-key-id'] ?? null)
            || !preg_match('/^[0-9]{1,10}$/D', $ts) || abs(time() - (int)$ts) > 300
            || !preg_match('/^[0-9a-f]{32}$/D', $nonce)) throw new InvalidArgumentException('回调标识或时间无效');
        $signature = 'v1='.hash_hmac('sha256', "v1\n$ts\n$nonce\n".hash('sha256', $body), $secret);
        if (!hash_equals($signature, $h['x-tingfeng-signature'] ?? '')) throw new InvalidArgumentException('回调签名无效');
        $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        if (($data['request_id'] ?? null) !== self::id($h['x-tingfeng-request-id'] ?? '')
            || !is_array($data['notifications'] ?? null) || !array_is_list($data['notifications'])) {
            throw new InvalidArgumentException('回调批次无效');
        }
        return $data;
    }
}
